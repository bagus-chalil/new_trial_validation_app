<?php

namespace App\Http\Controllers;

use App\Actions\Validation\SaveAttemptReason;
use App\Actions\Validation\SaveImprovementEvaluation;
use App\Models\ActivityLog;
use App\Models\Improvement;
use App\Models\MdBulk;
use App\Models\MdFinishedGood;
use App\Models\Trial;
use App\Models\TrialResult;
use App\Models\ValidationCase;
use App\Models\ValidationCaseLink;
use App\Models\ValidationCaseStatus;
use App\Models\ValidationImprovementEvaluation;
use App\Services\MasterData\FgProductMirror;
use App\Services\Validation\CaseStatus;
use App\Services\Validation\ClientDecisions;
use App\Services\Validation\ImproveNextBatchList;
use App\Services\Validation\TrialOutcome;
use App\Services\Validation\ValidationRoles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Trial Validation v2.0 Tahap 8a: re-trial reason + 5W, manual Case status,
 * Improvement before/after evaluation and the "improve next batch" list.
 */
class ValidationFase3Controller extends Controller
{
    public function reason(Request $request, int $case, int $trial, SaveAttemptReason $action): RedirectResponse
    {
        $case = ValidationCase::query()->whereNull('deleted_at')->findOrFail($case);
        $user = $request->user();
        abort_unless(ValidationRoles::isPie($user) || ValidationRoles::isRni($user) || $user->isStaff(), 403);
        abort_unless(
            ValidationCaseLink::query()->where('case_id', $case->id)->where('kind', 'trial')->where('ref_key', (string) $trial)->exists(),
            404,
        );
        $trialModel = Trial::query()->whereNull('deleted_at')->findOrFail($trial);

        $data = $request->validate([
            'category' => ['required', Rule::in(SaveAttemptReason::CATEGORIES)],
            'detail' => ['nullable', 'string', 'max:500', 'required_if:category,other'],
            'five_w' => ['nullable', 'array'],
            'five_w.*' => ['nullable', 'string', 'max:500'],
        ]);

        // 5W is mandatory once the trial failed (internal NOT OK and client NOT OK).
        $hasNotOk = TrialResult::query()->where('trial_id', $trialModel->id)->where('decision', 'NOT OK')->exists();
        $client = ClientDecisions::forTrials([$trialModel->id])[$trialModel->id] ?? null;
        if (TrialOutcome::result($trialModel, $hasNotOk, $client) === TrialOutcome::FAIL) {
            $request->validate(
                collect(SaveAttemptReason::FIVE_W)->mapWithKeys(fn ($k) => ["five_w.$k" => ['required', 'string', 'max:500']])->all(),
            );
        }

        $action($trialModel, $data, $user);
        $this->log($request, 'VALIDATION_CASE', (string) $case->id, $case->case_no, ['trial' => $trialModel->trial_code, 'reason' => $data['category']]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('journey.toast.reason_saved')]);

        return back();
    }

    /** PIE / Admin sets or clears a manual Case status (HOLD, PO CANCEL, PM / Bulk not ready). */
    public function status(Request $request, int $case): RedirectResponse
    {
        $case = ValidationCase::query()->whereNull('deleted_at')->findOrFail($case);
        abort_unless(ValidationRoles::isPie($request->user()), 403);

        $data = $request->validate([
            'status' => ['nullable', Rule::in(CaseStatus::MANUAL)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        if (empty($data['status'])) {
            ValidationCaseStatus::query()->where('case_id', $case->id)->delete();
        } else {
            $row = ValidationCaseStatus::query()->firstOrNew(['case_id' => $case->id]);
            $row->status = $data['status'];
            $row->note = trim((string) ($data['note'] ?? ''));
            $row->set_by_user_id = $request->user()->id;
            $row->set_by_name = $request->user()->name;
            $row->save();
        }

        $this->log($request, 'VALIDATION_CASE', (string) $case->id, $case->case_no, ['case_status' => $data['status'] ?? null]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('journey.toast.status_saved')]);

        return back();
    }

    public function evaluation(Request $request, int $improvement, SaveImprovementEvaluation $action): RedirectResponse
    {
        $model = Improvement::query()->whereNull('deleted_at')->findOrFail($improvement);
        Gate::authorize('review', $model);

        $rules = [];
        foreach (SaveImprovementEvaluation::ASPECTS as $aspect) {
            $rules["aspects.$aspect"] = ['nullable', 'array'];
            foreach (['before_condition', 'improvement', 'after_condition'] as $f) {
                $rules["aspects.$aspect.$f"] = ['nullable', 'string', 'max:2000'];
            }
            $rules["aspects.$aspect.trial_date"] = ['nullable', 'date'];
            $rules["aspects.$aspect.trial_id"] = ['nullable', 'integer', Rule::exists('trials_header', 'id')->whereNull('deleted_at')];
        }
        $data = $request->validate($rules);

        $action($model, $data['aspects'] ?? [], $request->user());
        $this->log($request, 'IMPROVEMENT', (string) $model->id, $model->title, ['evaluation' => true]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('journey.toast.evaluation_saved')]);

        return back();
    }

    /** Typeahead over the central FG master (8.6k rows, so never sent in full). */
    public function fgSearch(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $like = '%'.addcslashes($q, '%_\\').'%';

        $bulkOnly = $request->boolean('bulk_only');

        $rows = MdFinishedGood::query()
            ->where('is_active', true)
            ->when($bulkOnly, fn ($w) => $w->whereRaw('1 = 0'))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('fg_code', 'like', $like)->orWhere('name', 'like', $like)))
            ->orderBy('name')
            ->limit(20)
            ->get(['fg_code', 'name', 'is_verified']);

        $out = $rows->map(fn (MdFinishedGood $f) => [
            'fg_code' => $f->fg_code, 'name' => $f->name, 'is_verified' => $f->is_verified, 'kind' => 'fg',
        ])->values();

        // Mixing makes a Bulk: its picker searches Bulk master codes only (bulk_only), other callers may add them (include_bulk).
        if ($bulkOnly || $request->boolean('include_bulk')) {
            $bulks = MdBulk::query()
                ->where('is_active', true)
                ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('bulk_code', 'like', $like)->orWhere('name', 'like', $like)))
                ->orderBy('name')
                ->limit(20)
                ->get(['bulk_code', 'name', 'ierp_supply_type'])
                ->map(fn (MdBulk $b) => [
                    'fg_code' => $b->bulk_code, 'name' => $b->name, 'is_verified' => $b->ierp_supply_type !== null, 'kind' => 'bulk',
                ]);
            $out = $out->concat($bulks)->sortBy(fn (array $r) => mb_strtolower($r['name']))->values()->take(30)->values();
        }

        return response()->json($out);
    }

    /**
     * Picking an FG anywhere a form still stores products.id: make sure the legacy
     * mirror row exists for that FG and hand back its id. Search never creates
     * mirrors, only an actual pick does.
     */
    public function fgResolve(Request $request): JsonResponse
    {
        abort_if($request->user()?->isViewer(), 403);

        $code = trim((string) $request->input('fg_code', ''));

        if ($request->input('kind') === 'bulk') {
            $bulk = MdBulk::query()->where('is_active', true)->where('bulk_code', $code)->firstOrFail();
            $product = FgProductMirror::ensureBulk($bulk);
            abort_if($product === null, 422);

            return response()->json(['product_id' => $product->id, 'fg_code' => $bulk->bulk_code, 'name' => $bulk->name]);
        }

        $fg = MdFinishedGood::query()->where('is_active', true)->where('fg_code', $code)->firstOrFail();
        $product = FgProductMirror::ensure($fg);
        abort_if($product === null, 422);

        return response()->json([
            'product_id' => $product->id,
            'fg_code' => $fg->fg_code,
            'name' => $fg->name,
        ]);
    }

    /** Bulks and PMs linked to one FG, to pick from on the Assessment form. */
    public function fgDetail(string $fg): JsonResponse
    {
        $model = MdFinishedGood::query()->where('fg_code', $fg)->firstOrFail();

        $bulks = $model->bulks()->get(['md_bulks.bulk_code', 'md_bulks.name']);
        $pms = $model->packagingMaterials()->get(['md_packaging_materials.pm_code', 'md_packaging_materials.name']);

        // What the master still lacks for this FG; the form nudges the user to complete it (piloting).
        $missing = array_values(array_filter([
            trim((string) $model->product_type) === '' ? 'product_type' : null,
            $bulks->isEmpty() ? 'bulk' : null,
            $pms->isEmpty() ? 'pm' : null,
        ]));

        return response()->json([
            'id' => $model->id,
            'fg_code' => $model->fg_code,
            'name' => $model->name,
            'product_type' => $model->product_type,
            'ierp_item_type' => $model->ierp_item_type ?? null,
            'is_verified' => $model->is_verified,
            'missing' => $missing,
            'bulks' => $bulks->map(fn ($b) => ['code' => $b->bulk_code, 'name' => (string) $b->name, 'primary' => (bool) data_get($b, 'pivot.is_primary')])->values(),
            'pms' => $pms->map(fn ($p) => ['code' => $p->pm_code, 'name' => (string) $p->name])->values(),
        ]);
    }

    public function improveNext(Request $request, ImproveNextBatchList $list): Response
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'from' => trim((string) $request->query('from', '')),
            'to' => trim((string) $request->query('to', '')),
            'product_type' => trim((string) $request->query('product_type', '')),
        ];

        return Inertia::render('validation/improve-next/index', [
            'rows' => $list->rows($filters),
            'filters' => $filters,
            'canCreateImprovement' => Gate::forUser($request->user())->allows('create', Improvement::class),
            'evaluations' => ValidationImprovementEvaluation::query()->count(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $new
     */
    private function log(Request $request, string $module, string $id, string $label, array $new): void
    {
        $u = $request->user();
        ActivityLog::create([
            'user_id' => $u->id, 'user_name' => $u->name, 'user_role' => $u->role,
            'action' => 'UPDATE', 'module' => $module, 'record_id' => $id, 'record_label' => $label,
            'old_data' => null, 'new_data' => json_encode($new),
        ]);
    }
}
