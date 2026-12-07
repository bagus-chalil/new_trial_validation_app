<?php

namespace App\Services\Validation;

use App\Models\Trial;
use App\Models\ValidationAssessment;
use App\Models\ValidationCaseLink;
use App\Models\ValidationTrialMeta;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Piloting #8: the PM / Bulk trial received dates can be filled on the
 * Assessment or on the trial form, and the last one saved wins. Only filled
 * values travel (a date, or Bulk N/A), so an empty field on one side never
 * wipes the other. Trials that are no longer editable (submitted, approved,
 * ...) keep the dates they were submitted with.
 */
class CaseTrialDateSync
{
    /** Trial statuses whose dates still follow the Assessment. */
    private const EDITABLE = ['Draft', 'Need Revision'];

    public function fromAssessment(ValidationAssessment $assessment): void
    {
        if (! Schema::hasTable('vd_trial_meta')) {
            return;
        }

        $pm = $assessment->pm_received_date;
        $bulkNa = (bool) $assessment->bulk_na;
        $bulk = $bulkNa ? null : $assessment->bulk_received_date;

        if ($pm === null && $bulk === null && ! $bulkNa) {
            return;
        }

        $trialIds = ValidationCaseLink::query()
            ->where('case_id', $assessment->case_id)
            ->where('kind', 'trial')
            ->pluck('ref_id');

        $trials = $trialIds->isEmpty() ? collect() : Trial::query()
            ->whereIn('id', $trialIds)
            ->whereNull('deleted_at')
            ->whereIn('progress_status', self::EDITABLE)
            ->pluck('id');

        $hasNa = Schema::hasColumn('vd_trial_meta', 'bulk_ready_na');

        foreach ($trials as $trialId) {
            $meta = ValidationTrialMeta::query()->firstOrNew(['trial_id' => $trialId]);

            if ($pm !== null) {
                $meta->pm_ready_date = Carbon::parse($pm);
            }
            if ($bulk !== null || $bulkNa) {
                $meta->bulk_ready_date = $bulk === null ? null : Carbon::parse($bulk);
                if ($hasNa) {
                    $meta->bulk_ready_na = $bulkNa;
                }
            }
            $meta->dates_defaulted = false;
            $meta->save();
        }
    }

    /**
     * Copies the dates just saved on a trial back to its Case's Assessment.
     */
    public function fromTrial(Trial $trial, ?string $pm, ?string $bulk, bool $bulkNa): void
    {
        if ($pm === null && $bulk === null && ! $bulkNa) {
            return;
        }

        $caseId = ValidationCaseLink::query()
            ->where('kind', 'trial')
            ->where('ref_id', $trial->id)
            ->value('case_id');

        $assessment = $caseId === null ? null : ValidationAssessment::query()
            ->whereNull('deleted_at')
            ->where('case_id', $caseId)
            ->first();

        if ($assessment === null) {
            return;
        }

        if ($pm !== null) {
            $assessment->pm_received_date = Carbon::parse($pm);
        }
        if ($bulk !== null || $bulkNa) {
            $assessment->bulk_na = $bulkNa;
            $assessment->bulk_received_date = $bulkNa ? null : Carbon::parse($bulk);
        }

        $assessment->save();
    }
}
