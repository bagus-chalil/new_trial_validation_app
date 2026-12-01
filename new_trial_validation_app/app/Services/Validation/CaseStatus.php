<?php

namespace App\Services\Validation;

use App\Models\Trial;
use App\Models\TrialResult;
use App\Models\ValidationCase;
use App\Models\ValidationCaseLink;
use App\Models\ValidationCaseStatus;
use Illuminate\Support\Facades\Schema;

/**
 * Case status from the Excel. HOLD, PO CANCEL, PM not ready and Bulk not
 * ready are set by hand (vd_case_statuses); every other status is derived
 * from the trials and never stored.
 */
final class CaseStatus
{
    public const MANUAL = ['hold', 'po_cancel', 'pm_not_ready', 'bulk_not_ready'];

    public const NEW = 'new';

    public const ON_PROGRESS_TRIAL = 'on_progress_trial';

    public const ON_PROGRESS_RETRIAL = 'on_progress_retrial';

    public const WAITING_CLIENT = 'waiting_client';

    public const ALL_TRIAL_DONE = 'all_trial_done';

    /** @return array{status: string, manual: bool, note: string} */
    public static function forCase(ValidationCase $case): array
    {
        if (Schema::hasTable('vd_case_statuses')) {
            $manual = ValidationCaseStatus::query()->where('case_id', $case->id)->first();
            if ($manual !== null && in_array($manual->status, self::MANUAL, true)) {
                return ['status' => $manual->status, 'manual' => true, 'note' => $manual->note];
            }
        }

        $ids = ValidationCaseLink::query()->where('case_id', $case->id)->where('kind', 'trial')->pluck('ref_id')->filter()->all();
        $trials = Trial::query()->whereNull('deleted_at')->whereIn('id', $ids)->orderBy('created_at')->orderBy('id')->get()
            ->filter(fn (Trial $t) => TrialOutcome::isAttempt($t))->values();

        if ($trials->isEmpty()) {
            return ['status' => self::NEW, 'manual' => false, 'note' => ''];
        }

        $last = $trials->last();
        $notOk = TrialResult::query()->where('trial_id', $last->id)->where('decision', 'NOT OK')->exists();
        $client = ClientDecisions::forTrials([$last->id])[$last->id] ?? null;
        $result = TrialOutcome::result($last, $notOk, $client);

        $status = match (true) {
            TrialOutcome::countsAsPass($result) => self::ALL_TRIAL_DONE,
            $result === TrialOutcome::WAITING_CLIENT => self::WAITING_CLIENT,
            $trials->count() > 1 || $result === TrialOutcome::FAIL || TrialOutcome::reportStatus($last) === 'reject'
                || TrialOutcome::reportStatus($last) === 'revision_required' => self::ON_PROGRESS_RETRIAL,
            default => self::ON_PROGRESS_TRIAL,
        };

        return ['status' => $status, 'manual' => false, 'note' => ''];
    }
}
