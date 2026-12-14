<?php

namespace App\Http\Controllers;

use App\Models\AiDraftFeedback;
use App\Models\ValidationCase;
use App\Services\Ai\DraftFeedbackLogger;
use App\Services\Ai\InsightClient;
use App\Services\Ai\MeetingAgendaAnalyzer;
use App\Services\Validation\RiskAssessmentAgenda;
use App\Services\Validation\RiskAssessmentRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Product Journey phase 3: "Mode Meeting" (Meeting by Exception). Lists only the
 * Journeys whose Risk Assessment needs discussion; PIE adjusts the trial
 * recommendations and confirms from the same screen.
 */
class ValidationMeetingController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', ValidationCase::class);

        $agenda = RiskAssessmentAgenda::build($request->user());

        return Inertia::render('validation/meeting/index', [
            'meeting' => $agenda['meeting'],
            'direct' => $agenda['direct'],
            'waitingCt' => $agenda['waiting_ct'],
            'incomplete' => $agenda['incomplete'],
            'canConfirm' => RiskAssessmentRules::canConfirm($request->user()),
            'levels' => RiskAssessmentRules::LEVELS,
            'aiEnabled' => (bool) config('ai.insights.enabled'),
        ]);
    }

    /** "Ringkasan agenda (AI)": reading aid for the weekly meeting. Read-only, never decides. */
    public function aiSummary(Request $request, MeetingAgendaAnalyzer $analyzer): JsonResponse
    {
        abort_unless(config('ai.insights.enabled'), 404);
        Gate::authorize('viewAny', ValidationCase::class);

        // The Ollama server is serial, so a long answer must not be stacked by double clicks.
        $lock = Cache::lock('meeting-agenda-ai', 200);
        if (! $lock->get()) {
            return response()->json(['ok' => false, 'error' => __('insight.errors.busy')], 429);
        }

        try {
            return response()->json($analyzer->analyze($request->user(), app()->getLocale()));
        } finally {
            $lock->release();
        }
    }

    /** Thumbs up/down + short correction on a shown agenda summary (feeds `ai:export-golden`). */
    public function rateAiSummary(Request $request, int $draft, DraftFeedbackLogger $logger): JsonResponse
    {
        abort_unless(config('ai.insights.enabled'), 404);
        Gate::authorize('viewAny', ValidationCase::class);

        $row = AiDraftFeedback::query()
            ->where('kind', InsightClient::KIND_MEETING_AGENDA_SUMMARY)
            ->where('subject_type', MeetingAgendaAnalyzer::SUBJECT)
            ->findOrFail($draft);

        $data = $request->validate([
            'rating' => ['required', 'integer', Rule::in([1, -1])],
            'correction' => ['nullable', 'string', 'max:1000'],
        ]);
        $logger->rate($row, $request->user(), (int) $data['rating'], $data['correction'] ?? null);

        return response()->json(['ok' => true]);
    }
}
