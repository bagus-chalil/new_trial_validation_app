<?php

namespace App\Actions\Validation;

use App\Models\Trial;
use App\Models\ValidationTrialDate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Replaces the dated validation runs of a trial (piloting #10) with the rows
 * submitted on the trial form, in order. Rows without a date are dropped.
 * trials_header.validation_date is set by the form request to the first row.
 */
class SaveTrialValidationDates
{
    /** @param array<int, array<string, mixed>> $rows */
    public function __invoke(Trial $trial, array $rows): void
    {
        if (! Schema::hasTable('vd_trial_validation_dates')) {
            return;
        }

        $clean = collect($rows)
            ->filter(fn ($r) => is_array($r) && filled($r['trial_date'] ?? null))
            ->values();

        DB::transaction(function () use ($trial, $clean) {
            ValidationTrialDate::query()->where('trial_id', $trial->id)->delete();

            foreach ($clean as $i => $r) {
                ValidationTrialDate::query()->create([
                    'trial_id' => $trial->id,
                    'seq' => $i + 1,
                    'scope' => filled($r['scope'] ?? null) ? trim((string) $r['scope']) : null,
                    'trial_date' => $r['trial_date'],
                    'pm_date' => filled($r['pm_date'] ?? null) ? $r['pm_date'] : null,
                    'note' => filled($r['note'] ?? null) ? trim((string) $r['note']) : null,
                ]);
            }
        });
    }
}
