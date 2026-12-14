<?php

namespace App\Http\Controllers;

use App\Actions\Validation\RiskAssessmentWorkflow;
use App\Models\AiDraftFeedback;
use App\Models\RiskAssessment;
use App\Models\ValidationCase;
use App\Services\Ai\DraftFeedbackLogger;
use App\Services\Ai\InsightClient;
use App\Services\Ai\RiskHistoryAnalyzer;
use App\Services\Validation\RiskAssessmentRules as Rules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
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

    /**
     * "Riwayat serupa (AI)" for one department card: older Journeys of a similar FG / Bulk / customer,
     * worded by the Vision Service. Advice only; the risk level stays the department's own input.
     */
    public function aiHistory(Request $request, int $case, string $dept, RiskHistoryAnalyzer $analyzer): JsonResponse
    {
        abort_unless(config('ai.insights.enabled'), 404);

        $case = $this->caseFor($case);
        abort_unless(in_array($dept, Rules::DEPTS, true) && Rules::canFill($request->user(), $dept), 403);

        // The Ollama server is serial, so a long answer must not be stacked by double clicks.
        $lock = Cache::lock('risk-history-ai', 200);
        if (! $lock->get()) {
            return response()->json(['ok' => false, 'error' => __('insight.errors.busy')], 429);
        }

        try {
            return response()->json($analyzer->analyze($case, $dept, app()->getLocale(), $request->user()));
        } finally {
            $lock->release();
        }
    }

    /** Thumbs up/down + short correction on a shown history suggestion (feeds `ai:export-golden`). */
    public function rateAiHistory(Request $request, int $case, int $draft, DraftFeedbackLogger $logger): JsonResponse
    {
        abort_unless(config('ai.insights.enabled'), 404);

        $case = $this->caseFor($case);
        $ra = RiskAssessment::query()->where('case_id', $case->id)->firstOrFail();
        abort_unless(collect(Rules::DEPTS)->contains(fn (string $d) => Rules::canFill($request->user(), $d)), 403);

        $row = AiDraftFeedback::query()
            ->where('kind', InsightClient::KIND_RISK_HISTORY_SUGGESTION)
            ->where('subject_type', RiskHistoryAnalyzer::SUBJECT)
            ->where('subject_id', $ra->id)
            ->findOrFail($draft);

        $data = $request->validate([
            'rating' => ['required', 'integer', Rule::in([1, -1])],
            'correction' => ['nullable', 'string', 'max:1000'],
        ]);
        $logger->rate($row, $request->user(), (int) $data['rating'], $data['correction'] ?? null);

        return response()->json(['ok' => true]);
    }

    private function caseFor(int $id): ValidationCase
    {
        return ValidationCase::query()->whereNull('deleted_at')->findOrFail($id);
    }
}
