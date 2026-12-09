<?php

namespace App\Services\Validation;

use App\Models\Trial;
use App\Models\TrialResult;
use App\Models\ValidationAssessment;
use App\Models\ValidationCaseLink;
use App\Models\ValidationPlan;
use App\Models\ValidationTrialDate;
use App\Models\ValidationTrialMeta;
use Illuminate\Support\Facades\Schema;

/**
 * The "Timeline" block of the Report Summary (piloting #15): Sales Date, Trial
 * Request Date, Actual Date PM / Bulk / Trial, Trial Category, Result and
 * Plan / Remarks. Read-only and derived; shared by the web page, the PDF and
 * the Excel export so the three never drift apart.
 *
 * - Sales Date: the Assessment's sales month (a full date arrives with #8).
 * - Trial Request Date: the Assessment's Receive Date (decision Q7, 2026-12-09).
 * - Actual PM / Bulk: the trial's own PM / Bulk received dates (Bulk may be N/A).
 * - Actual Trial: the dated validation runs of the trial form (#10).
 * - Result: TrialOutcome (Pass / Pass with Client Approval / Waiting Client /
 *   Fail), `Pending` until the trial is Approved.
 * - Plan / Remarks: the weekly Validation Plan week plus the run notes.
 */
class TrialTimeline
{
    /**
     * @return array{
     *     sales_date: string|null,
     *     trial_request_date: string|null,
     *     actual_pm_date: string|null,
     *     actual_pm_na: bool,
     *     actual_bulk_date: string|null,
     *     actual_bulk_na: bool,
     *     runs: list<array{seq: int, scope: string|null, trial_date: string|null, pm_date: string|null, note: string|null}>,
     *     trial_category: string|null,
     *     result: string,
     *     plan_week: string|null,
     *     remarks: string|null,
     * }
     */
    public static function for(Trial $trial): array
    {
        $assessment = self::assessmentFor($trial);

        /** @var ValidationTrialMeta|null $meta */
        $meta = Schema::hasTable('vd_trial_meta')
            ? ValidationTrialMeta::query()->where('trial_id', $trial->id)->first()
            : null;

        $runs = Schema::hasTable('vd_trial_validation_dates')
            ? ValidationTrialDate::query()->where('trial_id', $trial->id)->orderBy('seq')->get()
            : collect();

        $hasNotOk = TrialResult::query()->where('trial_id', $trial->id)->where('decision', 'NOT OK')->exists();
        $client = ClientDecisions::forTrials([$trial->id])[$trial->id] ?? null;

        $planWeek = null;
        if ($assessment?->case_id !== null && Schema::hasTable('vd_validation_plans')) {
            $plan = ValidationPlan::query()
                ->where('case_id', $assessment->case_id)
                ->whereNull('deleted_at')
                ->orderByDesc('week_start')
                ->first();
            $planWeek = $plan?->week_start?->toDateString();
        }

        $notes = $runs->filter(fn (ValidationTrialDate $r) => filled($r->note))
            ->map(fn (ValidationTrialDate $r) => 'Trial '.$r->seq.': '.$r->note)
            ->values()
            ->all();

        $bulkNa = (bool) $meta?->bulk_ready_na;

        return [
            'sales_date' => $assessment?->sales_date?->toDateString() ?? (filled($assessment?->sales_month) ? (string) $assessment->sales_month : null),
            'trial_request_date' => $assessment?->receive_date?->toDateString(),
            'actual_pm_date' => $meta?->pm_ready_date?->toDateString(),
            'actual_pm_na' => false,
            'actual_bulk_date' => $bulkNa ? null : $meta?->bulk_ready_date?->toDateString(),
            'actual_bulk_na' => $bulkNa,
            'runs' => $runs->map(fn (ValidationTrialDate $r) => [
                'seq' => (int) $r->seq,
                'scope' => $r->scope,
                'trial_date' => $r->trial_date?->toDateString(),
                'pm_date' => $r->pm_date?->toDateString(),
                'note' => $r->note,
            ])->values()->all(),
            'trial_category' => $trial->validation_category,
            'result' => TrialOutcome::result($trial, $hasNotOk, $client),
            'plan_week' => $planWeek,
            'remarks' => $notes === [] ? null : implode('; ', $notes),
        ];
    }

    private static function assessmentFor(Trial $trial): ?ValidationAssessment
    {
        if (! Schema::hasTable('vd_case_links') || ! Schema::hasTable('vd_assessments')) {
            return null;
        }

        $caseId = ValidationCaseLink::query()
            ->where('kind', 'trial')
            ->where('ref_key', (string) $trial->id)
            ->value('case_id');

        if ($caseId === null) {
            return null;
        }

        return ValidationAssessment::query()->where('case_id', $caseId)->whereNull('deleted_at')->first();
    }
}
