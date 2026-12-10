<?php

namespace App\Http\Controllers;

use App\Actions\Validation\LinkCaseTooling;
use App\Models\Tooling;
use App\Models\ValidationCase;
use App\Models\ValidationCaseLink;
use App\Services\Validation\ValidationRoles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Trial Validation v2.0 Tahap 2: tie a Check Tooling request to a Case from
 * the Product Journey. pm_toolings is never written; `npd_no` stays as the
 * old reference.
 */
class ValidationCaseToolingController extends Controller
{
    public function store(Request $request, int $case, LinkCaseTooling $action): RedirectResponse
    {
        $case = ValidationCase::query()->whereNull('deleted_at')->findOrFail($case);
        abort_unless(ValidationRoles::isPie($request->user()), 403);

        $data = $request->validate([
            'tooling_id' => ['required', 'integer', Rule::exists('pm_toolings', 'id')->whereNull('deleted_at')],
        ]);

        $tooling = Tooling::query()->whereNull('deleted_at')->where('id', (int) $data['tooling_id'])->firstOrFail();
        Gate::forUser($request->user())->authorize('view', $tooling);

        $action->link($case, $tooling, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('assessment.toast.tooling_linked')]);

        return back();
    }

    /**
     * Quick look at a Check Tooling from the PIE card: JSON for a pop-up, so the
     * user can judge it before linking (or while reading a linked one).
     */
    public function preview(Request $request, int $case, int $tooling): JsonResponse
    {
        $case = ValidationCase::query()->whereNull('deleted_at')->findOrFail($case);
        Gate::forUser($request->user())->authorize('view', $case);

        $tooling = Tooling::query()->whereNull('deleted_at')->with(['items', 'approvals'])->findOrFail($tooling);
        Gate::forUser($request->user())->authorize('view', $tooling);

        $linkedCase = ValidationCaseLink::query()->where('kind', 'tooling')->where('ref_key', (string) $tooling->id)->value('case_id');

        return response()->json([
            'id' => $tooling->id,
            'npd_no' => $tooling->npd_no,
            'product_name' => $tooling->product_name,
            'client' => trim((string) ($tooling->client_name ?: $tooling->client_code)),
            'brand' => $tooling->brand,
            'packaging_type' => $tooling->packaging_type,
            'quantity_po' => $tooling->quantity_po,
            'recommended_machine' => $tooling->recommended_machine,
            'risk_level' => $tooling->risk_level,
            'status' => $tooling->status,
            'requested_by' => $tooling->requested_by_name,
            'request_date' => $tooling->request_date?->toDateString(),
            'due_date' => $tooling->due_date?->toDateString(),
            'is_critical' => (bool) $tooling->is_critical,
            'need_invest' => strtoupper(trim((string) $tooling->need_invest)),
            'need_invest_note' => $tooling->need_invest_note,
            'production_note' => $tooling->production_note,
            'items' => $tooling->items->map(fn ($i) => ['tool' => $i->tool, 'actual' => $i->actual, 'status' => $i->status])->values()->all(),
            'approvals' => $tooling->approvals->map(fn ($a) => [
                'role' => $a->role,
                'approved' => (bool) $a->approved,
                'signer' => $a->signer_name,
                'date' => $a->sign_date?->toDateString(),
            ])->values()->all(),
            'linked_case_id' => $linkedCase === null ? null : (int) $linkedCase,
            'linked_here' => $linkedCase !== null && (int) $linkedCase === $case->id,
            'url' => '/projects/toolings/'.$tooling->id,
        ]);
    }

    public function destroy(Request $request, int $case, int $tooling, LinkCaseTooling $action): RedirectResponse
    {
        $case = ValidationCase::query()->whereNull('deleted_at')->findOrFail($case);
        abort_unless(ValidationRoles::isPie($request->user()), 403);

        $tooling = Tooling::query()->findOrFail($tooling);
        $action->unlink($case, $tooling, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('assessment.toast.tooling_unlinked')]);

        return back();
    }
}
