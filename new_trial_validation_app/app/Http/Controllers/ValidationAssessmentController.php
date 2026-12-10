<?php

namespace App\Http\Controllers;

use App\Actions\Validation\LinkCaseImprovement;
use App\Actions\Validation\LinkCaseTooling;
use App\Actions\Validation\RiskAssessmentWorkflow;
use App\Actions\Validation\SaveValidationAssessment;
use App\Http\Requests\Validation\SaveValidationAssessmentRequest;
use App\Models\ActivityLog;
use App\Models\Improvement;
use App\Models\MasterOption;
use App\Models\MdFinishedGood;
use App\Models\MdPackagingMaterial;
use App\Models\Tooling;
use App\Models\ValidationAssessment;
use App\Models\ValidationCase;
use App\Models\ValidationCaseLink;
use App\Services\MasterData\CustomerCatalog;
use App\Services\MasterData\ProductPicker;
use App\Services\Validation\AssessmentSourcePrefill;
use App\Services\Validation\CaseRiskLock;
use App\Support\ValidationCaseType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Trial Validation v2.0 Tahap 2: the Validation Assessment register (ADD NEW
 * DATA). Saving a new Assessment creates the Case (see SaveValidationAssessment).
 */
class ValidationAssessmentController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', ValidationAssessment::class);

        $f = [
            'q' => trim((string) $request->query('q', '')),
            'case_type' => trim((string) $request->query('case_type', '')),
            'risk_level' => trim((string) $request->query('risk_level', '')),
            'client' => trim((string) $request->query('client', '')),
            'packaging_type' => trim((string) $request->query('packaging_type', '')),
            'sales_month' => trim((string) $request->query('sales_month', '')),
            'receive_from' => trim((string) $request->query('receive_from', '')),
            'receive_to' => trim((string) $request->query('receive_to', '')),
        ];

        $like = fn (string $v) => '%'.addcslashes($v, '%_\\').'%';

        $assessments = ValidationAssessment::query()
            ->whereNull('vd_assessments.deleted_at')
            ->with(['case:id,case_no,case_type', 'product:id,product_name,finish_good_code', 'extra', 'items'])
            ->when($f['q'] !== '', fn ($q) => $q->where(function ($q) use ($f, $like) {
                $q->where('product_name', 'like', $like($f['q']))
                    ->orWhere('client', 'like', $like($f['q']))
                    ->orWhereHas('extra', fn ($e) => $e->where('fg_code', 'like', $like($f['q']))->orWhere('sku_name', 'like', $like($f['q'])))
                    ->orWhereHas('case', fn ($c) => $c->where('case_no', 'like', $like($f['q'])))
                    ->orWhereHas('product', fn ($p) => $p->where('product_name', 'like', $like($f['q']))->orWhere('finish_good_code', 'like', $like($f['q'])));
            }))
            ->when(in_array($f['case_type'], ValidationCaseType::ALL, true), fn ($q) => $q->whereHas('case', fn ($c) => $c->where('case_type', $f['case_type'])))
            ->when(in_array($f['risk_level'], ['Low', 'Medium', 'High'], true), fn ($q) => $q->where('risk_level', $f['risk_level']))
            ->when($f['client'] !== '', fn ($q) => $q->where('client', 'like', $like($f['client'])))
            ->when($f['packaging_type'] !== '', fn ($q) => $q->where('packaging_type', $f['packaging_type']))
            ->when($f['sales_month'] !== '', fn ($q) => $q->where('sales_month', $f['sales_month']))
            ->when($f['receive_from'] !== '', fn ($q) => $q->whereDate('receive_date', '>=', $f['receive_from']))
            ->when($f['receive_to'] !== '', fn ($q) => $q->whereDate('receive_date', '<=', $f['receive_to']))
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $trialCounts = ValidationCaseLink::query()
            ->where('kind', 'trial')
            ->whereIn('case_id', $assessments->pluck('case_id'))
            ->selectRaw('case_id, count(*) as c')
            ->groupBy('case_id')
            ->pluck('c', 'case_id');

        $user = $request->user();
        $canCreate = Gate::forUser($user)->allows('create', ValidationAssessment::class);

        $fgCodes = $assessments->getCollection()->map(fn (ValidationAssessment $a) => $a->extra?->fg_code)->filter()->unique()->values()->all();
        $fgs = $fgCodes === [] ? collect() : MdFinishedGood::query()->whereIn('fg_code', $fgCodes)->get()->keyBy('fg_code');

        $rows = $assessments->getCollection()->map(fn (ValidationAssessment $a) => [
            'id' => $a->id,
            'case_id' => $a->case_id,
            'case_no' => $a->case->case_no ?? null,
            'case_type' => $a->case->case_type ?? null,
            'product_id' => $a->product_id,
            'product_name' => $a->product->product_name ?? $a->product_name,
            'finish_good_code' => $a->product?->finish_good_code,
            'receive_date' => $a->receive_date?->toDateString(),
            'client' => $a->client,
            'brand' => $a->brand,
            'sales_date' => $a->sales_date?->toDateString(),
            'sales_month' => $a->sales_month,
            'qty_po' => $a->qty_po,
            // PO quantity as typed ("5,000/sku"); older rows only have the number.
            'qty_po_text' => $a->extra->qty_po_text ?? ($a->qty_po !== null ? (string) $a->qty_po : null),
            'pm_received_date' => $a->pm_received_date?->toDateString(),
            'bulk_received_date' => $a->bulk_received_date?->toDateString(),
            'bulk_na' => (bool) $a->bulk_na,
            'packaging_type' => $a->packaging_type,
            'validation_scope' => $a->validation_scope ?? [],
            'recommended_machine' => $a->recommended_machine,
            // QCO is typed by hand for now (piloting #8); integration stays "Coming soon" (D19).
            'qco_no' => $a->qco_no,
            'qco_link' => $a->qco_link,
            'sku_name' => $a->extra?->sku_name ?: $a->product_name,
            'fg_code' => $a->extra?->fg_code,
            'fg_name' => $a->extra?->fg_code ? $fgs->get($a->extra->fg_code)?->name : null,
            'fg_verified' => $a->extra?->fg_code ? (bool) $fgs->get($a->extra->fg_code)?->is_verified : null,
            'pm_codes' => $a->items->where('kind', 'pm')->pluck('code')->values()->all(),
            'bulk_codes' => $a->items->where('kind', 'bulk')->pluck('code')->values()->all(),
            'risk_locked' => CaseRiskLock::isLocked($a->case_id),
            'risk_level' => $a->risk_level,
            'notes' => $a->notes,
            'trial_count' => (int) ($trialCounts[$a->case_id] ?? 0),
            'created_by_name' => $a->created_by_name,
        ]);

        $option = fn (string $type) => MasterOption::query()
            ->where('type', $type)->where('is_active', 1)->whereNull('deleted_at')
            ->orderBy('sort_order')->orderBy('name')->pluck('name');

        return Inertia::render('validation/assessments/index', [
            'assessments' => [
                'data' => $rows->values(),
                'current_page' => $assessments->currentPage(),
                'last_page' => $assessments->lastPage(),
                'per_page' => $assessments->perPage(),
                'total' => $assessments->total(),
                'links' => $assessments->linkCollection()->all(),
            ],
            'filters' => $f,
            'customers' => CustomerCatalog::options(),
            'products' => ProductPicker::all(),
            'masterOptions' => [
                'product_type' => $option('product_type'),
                'validation_scope' => $option('validation_scope'),
                'machine_used' => $option('machine_used'),
            ],
            'caseTypes' => ValidationCaseType::ASSESSMENT,
            'completeCase' => $this->completeCase((int) $request->query('complete', 0)),
            // "Mulai Journey Baru" from the Product Journey page opens the dialog at once.
            'startNew' => $request->boolean('new'),
            'source' => $canCreate ? $this->source($request) : null,
            'riskLevels' => ['Low', 'Medium', 'High'],
            'can' => [
                'create' => $canCreate,
                'delete' => $user->isAdmin(),
                // "FG not there yet?" opens the FG form inline (piloting feedback 2026-12, item 3).
                'manageMasterData' => Gate::allows('manage-master-data'),
            ],
            // Loaded only when that inline FG form opens (router.reload only: ['fgPmOptions']).
            'fgPmOptions' => Inertia::optional(fn () => MdPackagingMaterial::query()->where('is_active', 1)->orderBy('pm_code')
                ->get(['pm_code', 'name'])
                ->map(fn ($p) => ['value' => $p->pm_code, 'label' => $p->pm_code.' — '.$p->name])->values()),
        ]);
    }

    /**
     * "Buat Assessment dari Check Tooling / Improvement": ?from_tooling=ID or
     * ?from_improvement=ID opens the dialog pre-filled from that document.
     *
     * @return array<string, mixed>|null
     */
    private function source(Request $request): ?array
    {
        foreach (['tooling', 'improvement'] as $kind) {
            if ($request->filled('from_'.$kind)) {
                $source = app(AssessmentSourcePrefill::class)->build($kind, (int) $request->query('from_'.$kind), $request->user());

                return $source !== null && $source['existing_case_id'] === null ? $source : null;
            }
        }

        return null;
    }

    /**
     * "Lengkapi Assessment": a live Case without an Assessment (made by the
     * backfill from older trials), to open the dialog for.
     *
     * @return array{id: int, case_no: string, case_type: string, product_id: int|null, product_name: string}|null
     */
    private function completeCase(int $caseId): ?array
    {
        if ($caseId <= 0) {
            return null;
        }

        $case = ValidationCase::query()->whereNull('deleted_at')->with('product:id,product_name')->find($caseId);
        if ($case === null || ValidationAssessment::query()->whereNull('deleted_at')->where('case_id', $case->id)->exists()) {
            return null;
        }

        return [
            'id' => $case->id,
            'case_no' => $case->case_no,
            'case_type' => $case->case_type,
            'product_id' => $case->product_id,
            'product_name' => $case->product->product_name ?? $case->product_name,
        ];
    }

    public function store(SaveValidationAssessmentRequest $request, SaveValidationAssessment $action): RedirectResponse
    {
        $assessment = $action(null, $request->validated(), $request->user());
        $this->linkSource($request, $assessment->case);
        app(RiskAssessmentWorkflow::class)->start($assessment->case, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('assessment.toast.created', ['case' => $assessment->case->case_no])]);

        return to_route('journey.show', $assessment->case_id);
    }

    /** Ties the Check Tooling / Improvement the Assessment was made from to its new Case. */
    private function linkSource(SaveValidationAssessmentRequest $request, ValidationCase $case): void
    {
        $user = $request->user();

        if ($request->filled('from_tooling_id')) {
            $tooling = Tooling::query()->whereNull('deleted_at')->find((int) $request->input('from_tooling_id'));
            if ($tooling !== null) {
                app(LinkCaseTooling::class)->link($case, $tooling, $user);
            }
        }

        if ($request->filled('from_improvement_id')) {
            $improvement = Improvement::query()->whereNull('deleted_at')->find((int) $request->input('from_improvement_id'));
            if ($improvement !== null) {
                app(LinkCaseImprovement::class)->link($case, $improvement, $user);
            }
        }
    }

    public function update(SaveValidationAssessmentRequest $request, int $assessment, SaveValidationAssessment $action): RedirectResponse
    {
        $model = ValidationAssessment::query()->whereNull('deleted_at')->findOrFail($assessment);

        $action($model, $request->validated(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('assessment.toast.updated')]);

        return back();
    }

    /** Admin only; only while no trial is linked to the Case (its number stays issued). */
    public function destroy(Request $request, int $assessment): RedirectResponse
    {
        $model = ValidationAssessment::query()->whereNull('deleted_at')->findOrFail($assessment);
        Gate::authorize('delete', $model);

        $linked = ValidationCaseLink::query()->where('case_id', $model->case_id)->exists();
        if ($linked) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('assessment.toast.delete_blocked')]);

            return back();
        }

        DB::transaction(function () use ($model, $request) {
            $now = Carbon::now();
            $model->deleted_at = $now;
            $model->save();

            $case = $model->case;
            $case->deleted_at = $now;
            $case->save();

            ActivityLog::create([
                'user_id' => $request->user()->id,
                'user_name' => $request->user()->name,
                'user_role' => $request->user()->role,
                'action' => 'DELETE',
                'module' => 'VALIDATION_ASSESSMENT',
                'record_id' => (string) $model->id,
                'record_label' => $case->case_no,
                'old_data' => null,
                'new_data' => null,
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('assessment.toast.deleted')]);

        return back();
    }
}
