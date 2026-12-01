<?php

namespace App\Http\Controllers;

use App\Actions\Trials\DecideTrialDelete;
use App\Models\Trial;
use App\Models\TrialDeleteRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Tahap 8b, D5: "Pending delete". The trial owner (or an edit-permission
 * holder) asks to delete a trial that already left Draft; an Admin approves
 * (soft delete, same as the Trash flow) or rejects it.
 */
class TrialDeleteRequestController extends Controller
{
    public function store(Request $request, int $trial, DecideTrialDelete $action): RedirectResponse
    {
        $trial = Trial::whereNull('deleted_at')->findOrFail($trial);
        Gate::authorize('requestDelete', $trial);

        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $action->request($trial, trim($data['reason']), $request->user());

        return $this->back(__('messages.toast.trial_delete_requested', ['code' => $trial->trial_code]));
    }

    public function approve(Request $request, int $trial, DecideTrialDelete $action): RedirectResponse
    {
        return $this->decide($request, $trial, true, $action);
    }

    public function reject(Request $request, int $trial, DecideTrialDelete $action): RedirectResponse
    {
        return $this->decide($request, $trial, false, $action);
    }

    private function decide(Request $request, int $trial, bool $approve, DecideTrialDelete $action): RedirectResponse
    {
        $trial = Trial::whereNull('deleted_at')->findOrFail($trial);
        Gate::authorize('decideDelete', $trial);

        $pending = TrialDeleteRequest::query()->where('trial_id', $trial->id)
            ->where('status', TrialDeleteRequest::PENDING)->latest('id')->firstOrFail();

        $note = $request->validate(['note' => ['nullable', 'string', 'max:500']])['note'] ?? null;
        $action->decide($trial, $pending, $approve, $note, $request->user());

        return $this->back(__($approve ? 'messages.toast.trial_delete_approved' : 'messages.toast.trial_delete_rejected', ['code' => $trial->trial_code]));
    }

    private function back(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
