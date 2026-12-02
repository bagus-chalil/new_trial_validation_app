<?php

namespace App\Http\Controllers;

use App\Models\ImOutcome;
use App\Models\IpcBatch;
use App\Services\ImRules\ImSnapshotService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Trial Validation v2.0 Tahap 7c: QC confirmation of IM rule outcomes and the QA decision when the IM
 * changed mid-run. Approver L1 and Admin only (`approve-ipc-l1`). Everything is audited in ipc_batch_im_events.
 */
class ImRuleController extends Controller
{
    public function confirm(Request $request, IpcBatch $batch, string $rule, ImSnapshotService $snapshots): RedirectResponse
    {
        Gate::authorize('approve-ipc-l1');

        $data = $request->validate([
            'decision' => ['required', Rule::in([ImOutcome::PASS, ImOutcome::FAIL])],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $outcome = ImOutcome::query()->where('ipc_batch_id', $batch->id)->where('rule_key', $rule)->firstOrFail();
        if ($outcome->outcome === ImOutcome::PASS) {
            return back()->with('error', 'Aturan ini sudah PASS dan tidak perlu dikonfirmasi.');
        }

        $outcome->update([
            'confirmed_decision' => $data['decision'],
            'confirmed_for_outcome' => $outcome->outcome,
            'confirmed_reason' => $data['reason'],
            'confirmed_by' => $request->user()->id,
            'confirmed_at' => now(),
        ]);
        $snapshots->event($batch, 'outcome_confirmed', $request->user(), $data['reason'], [
            'rule_key' => $rule, 'computed' => $outcome->outcome, 'decision' => $data['decision'],
        ]);

        return back()->with('success', 'Konfirmasi tersimpan.');
    }

    public function disposition(Request $request, IpcBatch $batch, ImSnapshotService $snapshots): RedirectResponse
    {
        Gate::authorize('approve-ipc-l1');

        $data = $request->validate([
            'decision' => ['required', Rule::in(['keep', 'switch'])],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $snapshots->disposition($batch->load('masterProduct'), $request->user(), $data['decision'], $data['reason']);

        return back()->with('success', $data['decision'] === 'switch' ? 'Batch dipindah ke revisi IM terbaru.' : 'Batch tetap memakai IM yang disematkan.');
    }
}
