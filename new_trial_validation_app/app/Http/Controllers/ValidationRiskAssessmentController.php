<?php

namespace App\Http\Controllers;

use App\Actions\Validation\RiskAssessmentWorkflow;
use App\Models\ValidationCase;
use App\Services\Validation\RiskAssessmentRules as Rules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Product Journey phase 2: Risk Assessment (QCO Light) card actions.
 */
class ValidationRiskAssessmentController extends Controller
{
    public function start(Request $request, int $case, RiskAssessmentWorkflow $workflow): RedirectResponse
    {
        $case = $this->caseFor($case);
        abort_unless(Rules::canConfirm($request->user()) || array_filter(Rules::DEPTS, fn ($d) => Rules::canFill($request->user(), $d)) !== [], 403);

        $workflow->start($case, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('risk.toast.started')]);

        return back();
    }

    public function save(Request $request, int $case, string $dept, RiskAssessmentWorkflow $workflow): RedirectResponse
    {
        $case = $this->caseFor($case);
        abort_unless(in_array($dept, Rules::DEPTS, true) && Rules::canFill($request->user(), $dept), 403);

        $data = $request->validate([
            'same_as_existing' => ['nullable', 'in:0,1,true,false'],
            'existing_sku' => ['nullable', 'string', 'max:190'],
            'description' => ['nullable', 'string', 'max:2000'],
            'trial_recommendation' => ['nullable', 'string', 'max:2000'],
            'risk' => ['nullable', Rule::in(Rules::LEVELS)],
            'material_source' => ['nullable', 'string', 'max:190'],
            'material_source_note' => ['nullable', 'string', 'max:1000'],
            'spec_sg' => ['nullable', 'string', 'max:100'],
            'spec_viscosity' => ['nullable', 'string', 'max:100'],
            'bulk_handling' => ['nullable', 'string', 'max:1000'],
            'ct_conclusion' => ['nullable', Rule::in(Rules::CT_CONCLUSIONS)],
            'ct_summary' => ['nullable', 'string', 'max:2000'],
            'ct_report_ref' => ['nullable', 'string', 'max:500'],
            'tooling_result' => ['nullable', Rule::in(Rules::TOOLING_RESULTS)],
            'tooling_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $close = $request->boolean('close');
        $workflow->saveDept($case, $dept, $data, $close, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __($close ? 'risk.toast.closed' : 'risk.toast.saved')]);

        return back();
    }

    public function confirm(Request $request, int $case, RiskAssessmentWorkflow $workflow): RedirectResponse
    {
        $case = $this->caseFor($case);
        abort_unless(Rules::canConfirm($request->user()), 403);

        $data = $request->validate([
            'final_risk' => ['nullable', Rule::in(Rules::LEVELS)],
            'final_trial_scope' => ['nullable', 'string', 'max:4000'],
            'final_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $workflow->confirm($case, $data['final_risk'] ?? null, $data['final_trial_scope'] ?? null, $data['final_note'] ?? null, $request->boolean('via_meeting'), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('risk.toast.confirmed')]);

        return back();
    }

    public function adjust(Request $request, int $case, string $dept, RiskAssessmentWorkflow $workflow): RedirectResponse
    {
        $case = $this->caseFor($case);
        abort_unless(in_array($dept, Rules::DEPTS, true) && Rules::canConfirm($request->user()), 403);

        $data = $request->validate(['trial_recommendation' => ['required', 'string', 'max:2000']]);
        $workflow->adjustRecommendation($case, $dept, $data['trial_recommendation'], $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('risk.toast.adjusted')]);

        return back();
    }

    public function change(Request $request, int $case, RiskAssessmentWorkflow $workflow): RedirectResponse
    {
        $case = $this->caseFor($case);
        abort_unless(Rules::canRecordAnyChange($request->user()), 403);

        $data = $request->validate([
            'change_type' => ['required', Rule::in(Rules::CHANGE_TYPES)],
            'note' => ['required', 'string', 'max:2000'],
        ], ['note.required' => __('risk.errors.change_note_required')]);
        abort_unless(Rules::canRecordChange($request->user(), $data['change_type']), 403);

        $workflow->recordChange($case, $data['change_type'], $data['note'], $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('risk.toast.change_recorded')]);

        return back();
    }

    public function reopen(Request $request, int $case, RiskAssessmentWorkflow $workflow): RedirectResponse
    {
        $case = $this->caseFor($case);
        abort_unless(Rules::canConfirm($request->user()), 403);

        $workflow->reopen($case, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('risk.toast.reopened')]);

        return back();
    }

    private function caseFor(int $id): ValidationCase
    {
        return ValidationCase::query()->whereNull('deleted_at')->findOrFail($id);
    }
}
