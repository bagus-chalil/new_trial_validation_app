<?php

namespace App\Actions\Batches;

use App\Models\FgBatch;
use App\Models\IpcBatch;
use Illuminate\Support\Facades\DB;

/**
 * Trial Validation v2.0 Tahap 7b: every NEW IPC batch gets an internal Run ID
 * (RUN-YYYY-NNNNN, one batch = one run) and, when iERP's FG Batch Number for the
 * same FG code + batch number was imported, a link to that FG batch. Old
 * batches are left NULL on purpose. Call inside the batch-creation transaction.
 */
class AssignBatchRunReferences
{
    public function handle(IpcBatch $batch): IpcBatch
    {
        $batch->run_id = $this->nextRunId();

        $fgCode = (string) $batch->masterProduct?->fg_code;
        if ($fgCode !== '') {
            $batch->fg_batch_id = FgBatch::query()
                ->where('fg_code', $fgCode)
                ->where('fg_batch_no', $batch->no_batch)
                ->value('id');
        }

        $batch->save();

        return $batch;
    }

    public function nextRunId(?int $year = null): string
    {
        $year ??= (int) now()->format('Y');
        $prefix = "RUN-{$year}-";

        return DB::transaction(function () use ($prefix) {
            // Lock the newest row of the year so two simultaneous creations cannot take the same number.
            $last = IpcBatch::withTrashed()
                ->where('run_id', 'like', $prefix.'%')
                ->orderByDesc('run_id')
                ->lockForUpdate()
                ->value('run_id');

            $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

            return $prefix.str_pad((string) $next, 5, '0', STR_PAD_LEFT);
        });
    }
}
