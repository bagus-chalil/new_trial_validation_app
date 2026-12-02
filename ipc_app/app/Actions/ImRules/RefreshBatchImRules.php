<?php

namespace App\Actions\ImRules;

use App\Models\IpcBatch;
use App\Models\User;
use App\Services\ImRules\ImRuleEvaluator;
use App\Services\ImRules\ImSnapshotService;

/**
 * Trial Validation v2.0 Tahap 7c: pins the effective IM to the batch (first Startup save only) and
 * recomputes the IM rule outcomes. Advisory: it must never break or delay the operator's save, so
 * every failure is reported and swallowed.
 */
class RefreshBatchImRules
{
    public function handle(IpcBatch $batch, ?User $user = null, bool $capture = false): void
    {
        try {
            $batch->unsetRelation('masterProduct');
            $batch->loadMissing('masterProduct');
            if ($capture) {
                app(ImSnapshotService::class)->capture($batch, $user);
            }
            app(ImRuleEvaluator::class)->recompute($batch);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
