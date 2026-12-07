<?php

namespace App\Services\ImRules;

use App\Models\ImEvent;
use App\Models\ImOutcome;
use App\Models\IpcApproval;
use App\Models\IpcBatch;
use App\Models\IpcReportDocument;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * One source for the "Aturan IM batch ini" data: the pinned IM snapshot, the PASS / FAIL / REVIEW
 * outcomes with their QC confirmation, and a pending IM change. Used by Detail Batch, the Approval
 * pages (same card, so L1 can confirm without leaving the page) and the report PDFs.
 */
class ImRulesPanel
{
    public function __construct(private readonly ImSnapshotService $snapshots) {}

    /**
     * Data for the `ImRulesCard` component.
     *
     * @return array<string, mixed>
     */
    public function forPage(IpcBatch $batch): array
    {
        $state = $this->snapshots->state($batch);

        return [
            'snapshot' => $state['snapshot'] ? $state['snapshot']->only(['im_number', 'revision_no', 'effective_from', 'captured_at']) : null,
            'current' => $state['current'],
            'change_pending' => $state['change_pending'],
            'can_decide' => Gate::allows('approve-ipc-l1'),
            'outcomes' => $this->outcomes($batch)->map(fn (ImOutcome $o) => [
                'rule_key' => $o->rule_key, 'label' => $o->label, 'outcome' => $o->outcome, 'expected' => $o->expected, 'actual' => $o->actual,
                'detail' => $o->detail, 'confirmed' => $o->isConfirmed(), 'confirmed_decision' => $o->isConfirmed() ? $o->confirmed_decision : null,
                'confirmed_reason' => $o->isConfirmed() ? $o->confirmed_reason : null, 'confirmed_by' => $o->isConfirmed() ? $o->confirmer?->name : null,
            ])->values(),
            'events' => ImEvent::query()->where('ipc_batch_id', $batch->id)->with('user:id,name')->latest('id')->limit(10)->get()->map(fn (ImEvent $e) => [
                'event' => $e->event, 'user' => $e->user?->name, 'reason' => $e->reason, 'at' => $e->created_at?->toIso8601String(),
            ])->values(),
        ];
    }

    /**
     * Which report PDFs carry the "Hasil Aturan IM" box (user decision 2026-12-07): the Startup
     * report (the IM is pinned at Startup) and every report that holds the Filling section (the
     * weight rule). Packing-only and Finished reports stay as their paper forms.
     */
    public static function pdfShowsBox(IpcBatch $batch, string $stage): bool
    {
        return match ($stage) {
            IpcApproval::STAGE_STARTUP, IpcApproval::STAGE_FILLING => true,
            IpcReportDocument::KEY_FILLING_PACKING_FG => $batch->flow_type === IpcBatch::FLOW_FULL,
            default => false,
        };
    }

    /**
     * Plain data for `pdf._im-outcomes`, or null when the batch has no pinned IM (older batches,
     * or no Effective IM at Startup): those reports stay exactly as before.
     *
     * @return array{im_number: string, revision_no: int, effective_from: ?string, change_pending: bool, current_revision_no: ?int, outcomes: list<array<string, ?string>>}|null
     */
    public function forPdf(IpcBatch $batch): ?array
    {
        $state = $this->snapshots->state($batch);
        $snapshot = $state['snapshot'];
        if ($snapshot === null) {
            return null;
        }

        return [
            'im_number' => (string) $snapshot->im_number,
            'revision_no' => (int) $snapshot->revision_no,
            'effective_from' => $snapshot->effective_from?->format('d/m/Y'),
            'change_pending' => (bool) $state['change_pending'],
            'current_revision_no' => $state['current'] ? (int) $state['current']['revision_no'] : null,
            'outcomes' => $this->outcomes($batch)->map(fn (ImOutcome $o) => [
                'label' => $o->label,
                'outcome' => strtoupper($o->outcome),
                'expected' => $o->expected,
                'actual' => $o->actual,
                'detail' => $o->detail,
                'confirmation' => $o->isConfirmed()
                    ? 'Dikonfirmasi '.strtoupper((string) $o->confirmed_decision).' oleh '.($o->confirmer?->name ?? '-')
                        .($o->confirmed_at ? ' ('.$o->confirmed_at->format('d/m/Y H:i').')' : '').': '.$o->confirmed_reason
                    : null,
            ])->values()->all(),
        ];
    }

    /** @return Collection<int, ImOutcome> */
    private function outcomes(IpcBatch $batch)
    {
        return ImOutcome::query()->where('ipc_batch_id', $batch->id)->with('confirmer:id,name')->orderBy('id')->get();
    }
}
