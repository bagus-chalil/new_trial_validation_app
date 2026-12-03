<?php

namespace App\Services\ImRules;

use App\Models\ImEvent;
use App\Models\ImSnapshot;
use App\Models\IpcBatch;
use App\Models\User;
use App\Services\CentralMaster\ImDirectory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Trial Validation v2.0 Tahap 7c: pins the Effective IM of a batch's FG to the batch (once, at Startup
 * save) and tracks the QA disposition when a newer IM becomes Effective during the run.
 * Only reads the QA master; the snapshot is stored in ipc_system.
 */
class ImSnapshotService
{
    public function capture(IpcBatch $batch, ?User $user = null): ?ImSnapshot
    {
        $existing = ImSnapshot::query()->where('ipc_batch_id', $batch->id)->first();
        if ($existing) {
            return $existing;
        }

        $revision = ImDirectory::effectiveRevision($batch->masterProduct?->fg_code);
        if (! $revision) {
            return null;
        }

        return DB::transaction(function () use ($batch, $user, $revision) {
            $snapshot = ImSnapshot::create($this->attributes($batch, $revision) + ['captured_by' => $user?->id, 'captured_at' => now()]);
            $this->event($batch, 'snapshot_taken', $user, null, ['im_number' => $snapshot->im_number, 'revision_no' => $snapshot->revision_no]);

            return $snapshot;
        });
    }

    /**
     * @return array{snapshot: ?ImSnapshot, current: ?array{im_number: string, revision_no: int, effective_from: ?string}, change_pending: bool}
     */
    public function state(IpcBatch $batch): array
    {
        $snapshot = ImSnapshot::query()->where('ipc_batch_id', $batch->id)->first();
        $current = $snapshot ? ImDirectory::effectiveRevision($batch->masterProduct?->fg_code) : null;

        $changed = $snapshot && $current && ((int) $current['revision_no'] !== (int) $snapshot->revision_no
            || ImDirectory::normalize($current['im_number']) !== ImDirectory::normalize($snapshot->im_number));

        $pending = false;
        if ($changed) {
            $kept = ImEvent::query()->where('ipc_batch_id', $batch->id)->where('event', 'disposition_keep')->get()
                ->contains(fn (ImEvent $e) => (int) ($e->data['detected_revision_no'] ?? 0) === (int) $current['revision_no']);
            $pending = ! $kept;
        }

        return [
            'snapshot' => $snapshot,
            'current' => $current ? ['im_number' => $current['im_number'], 'revision_no' => $current['revision_no'], 'effective_from' => $current['effective_from']] : null,
            'change_pending' => (bool) $pending,
        ];
    }

    /** QA decides what happens when the IM changed mid-run: keep the pinned snapshot or switch to the new revision. */
    public function disposition(IpcBatch $batch, User $user, string $decision, string $reason): void
    {
        $state = $this->state($batch);
        if (! $state['change_pending']) {
            throw ValidationException::withMessages(['decision' => 'Tidak ada perubahan IM yang menunggu keputusan.']);
        }

        DB::transaction(function () use ($batch, $user, $decision, $reason, $state) {
            $before = ['im_number' => $state['snapshot']->im_number, 'revision_no' => $state['snapshot']->revision_no];
            $detected = ['im_number' => $state['current']['im_number'], 'revision_no' => $state['current']['revision_no']];

            if ($decision === 'switch') {
                $revision = ImDirectory::effectiveRevision($batch->masterProduct?->fg_code);
                if (! $revision) {
                    throw ValidationException::withMessages(['decision' => 'IM efektif tidak dapat dibaca saat ini.']);
                }
                $state['snapshot']->update($this->attributes($batch, $revision) + ['captured_by' => $user->id, 'captured_at' => now()]);
                $this->event($batch, 'disposition_switch', $user, $reason, ['from' => $before, 'to' => $detected, 'detected_revision_no' => $detected['revision_no']]);
                app(ImRuleEvaluator::class)->recompute($batch->fresh());

                return;
            }

            $this->event($batch, 'disposition_keep', $user, $reason, ['kept' => $before, 'detected' => $detected, 'detected_revision_no' => $detected['revision_no']]);
        });
    }

    /** @param array<string, mixed> $data */
    public function event(IpcBatch $batch, string $event, ?User $user, ?string $reason, array $data = []): ImEvent
    {
        return ImEvent::create(['ipc_batch_id' => $batch->id, 'event' => $event, 'user_id' => $user?->id, 'reason' => $reason, 'data' => $data ?: null]);
    }

    /**
     * @param  array<string, mixed>  $revision
     * @return array<string, mixed>
     */
    private function attributes(IpcBatch $batch, array $revision): array
    {
        return [
            'ipc_batch_id' => $batch->id,
            'im_revision_id' => $revision['revision_id'],
            'fg_code' => (string) $batch->masterProduct?->fg_code,
            'im_number' => $revision['im_number'],
            'revision_no' => $revision['revision_no'],
            'effective_from' => $revision['effective_from'],
            'payload' => ['description' => $revision['description'], 'parameters' => $revision['parameters']],
        ];
    }
}
