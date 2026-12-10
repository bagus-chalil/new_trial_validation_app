<?php

namespace App\Http\Controllers;

use App\Actions\Validation\JourneyCommentWorkflow;
use App\Models\ValidationCase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Product Journey phase 5: the cross-department comment thread.
 */
class ValidationJourneyCommentController extends Controller
{
    public function store(Request $request, int $case, JourneyCommentWorkflow $workflow): RedirectResponse
    {
        $case = ValidationCase::query()->whereNull('deleted_at')->findOrFail($case);
        Gate::authorize('view', $case);
        abort_unless(JourneyCommentWorkflow::canComment($request->user()), 403);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'stage' => ['nullable', 'integer', 'between:1,6'],
            'mentions' => ['nullable', 'array'],
            'mentions.*' => ['string', Rule::in(JourneyCommentWorkflow::DEPTS)],
        ], ['body.required' => __('journey.comments.errors.body_required')]);

        $workflow->add($case, $request->user(), $data['body'], isset($data['stage']) ? (int) $data['stage'] : null, $data['mentions'] ?? []);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('journey.comments.toast.added')]);

        return back();
    }
}
