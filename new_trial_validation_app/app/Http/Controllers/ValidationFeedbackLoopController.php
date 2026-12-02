<?php

namespace App\Http\Controllers;

use App\Models\ValidationCase;
use App\Models\ValidationFeedbackLoop;
use App\Services\Validation\FeedbackLoopWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
