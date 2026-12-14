<?php

namespace App\Http\Controllers;

use App\Models\AiDraftFeedback;
use App\Models\ValidationCase;
use App\Models\ValidationFeedbackLoop;
use App\Services\Ai\DraftFeedbackLogger;
use App\Services\Ai\FeedbackLoopDraftAnalyzer;
use App\Services\Ai\InsightClient;
use App\Services\Validation\FeedbackLoopWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Trial Validation v2.0 Tahap 9: the conditional quality feedback loop on a
 * Case (open from an IPC FAIL / REVIEW outcome or by hand, link or skip each
 * step, close). PIE or QA only; everyone may read it on the Case page.
 */
class ValidationFeedbackLoopController extends Controller
{
    public function store(Request $request, int $case, FeedbackLoopWorkflow $workflow): RedirectResponse
    {
        $case = $this->case($case);

        $data = $request->validate([
            'trigger_type' => ['required', Rule::in(ValidationFeedbackLoop::TRIGGERS)],
            'ipc_batch_no' => ['nullable', 'string', 'max:120'],
            'trigger_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $workflow->open($case, $request->user(), $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('journey.loop.toast.opened')]);

        return back();
    }

    public function step(Request $request, int $case, int $loop, string $step, FeedbackLoopWorkflow $workflow): RedirectResponse
    {
        $case = $this->case($case);
        $loop = $this->loop($case, $loop);
        abort_unless(in_array($step, ValidationFeedbackLoop::STEPS, true), 404);

        $data = $request->validate([
            'state' => ['required', Rule::in(['done', 'skipped', 'pending'])],
            'ref_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $workflow->saveStep($case, $loop, $step, $request->user(), $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('journey.loop.toast.step_saved')]);

        return back();
    }

    public function close(Request $request, int $case, int $loop, FeedbackLoopWorkflow $workflow): RedirectResponse
    {
        $case = $this->case($case);
        $loop = $this->loop($case, $loop);

        $data = $request->validate(['close_note' => ['nullable', 'string', 'max:2000']]);

        $workflow->close($case, $loop, $request->user(), $data['close_note'] ?? null);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('journey.loop.toast.closed')]);

        return back();
    }

    /** "Draf saran AI": advice text for an open loop. Read-only; the people decide what to link. */
    public function aiDraft(Request $request, int $case, int $loop, FeedbackLoopDraftAnalyzer $analyzer): JsonResponse
    {
        abort_unless(config('ai.insights.enabled'), 404);

        $case = $this->case($case);
        $loop = $this->loop($case, $loop);
        abort_unless($loop->status === 'Open', 422);

        // The Ollama server is serial, so a long draft must not be stacked by double clicks.
        $lock = Cache::lock('feedback-loop-draft-ai', 200);
        if (! $lock->get()) {
            return response()->json(['ok' => false, 'error' => __('insight.errors.busy')], 429);
        }

        try {
            return response()->json($analyzer->analyze($case, $loop->load('steps'), app()->getLocale(), $request->user()));
        } finally {
            $lock->release();
        }
    }

    /** Thumbs up/down + short correction on a shown AI draft (feeds `ai:export-golden`). */
    public function rateAiDraft(Request $request, int $case, int $loop, int $draft, DraftFeedbackLogger $logger): JsonResponse
    {
        abort_unless(config('ai.insights.enabled'), 404);

        $case = $this->case($case);
        $loop = $this->loop($case, $loop);
        $row = AiDraftFeedback::query()
            ->where('kind', InsightClient::KIND_FEEDBACK_LOOP_DRAFT)
            ->where('subject_type', 'vd_feedback_loop')
            ->where('subject_id', $loop->id)
            ->findOrFail($draft);

        $data = $request->validate([
            'rating' => ['required', 'integer', Rule::in([1, -1])],
            'correction' => ['nullable', 'string', 'max:1000'],
        ]);
        $logger->rate($row, $request->user(), (int) $data['rating'], $data['correction'] ?? null);

        return response()->json(['ok' => true]);
    }

    private function case(int $id): ValidationCase
    {
        $case = ValidationCase::query()->whereNull('deleted_at')->findOrFail($id);
        Gate::authorize('manageFeedbackLoop', $case);
        abort_unless(FeedbackLoopWorkflow::available(), 503);

        return $case;
    }

    private function loop(ValidationCase $case, int $id): ValidationFeedbackLoop
    {
        return ValidationFeedbackLoop::query()->whereNull('deleted_at')->where('case_id', $case->id)->findOrFail($id);
    }
}
