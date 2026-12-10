<?php

namespace App\Actions\Validation;

use App\Models\Trial;
use App\Models\ValidationAssessment;
use App\Models\ValidationCaseLink;
use App\Models\ValidationPlan;
use Illuminate\Support\Carbon;

/**
 * Carry-over of weekly Validation Plans. A Confirmed/Requested plan of a past
 * week with no executed trial (a linked trial that left Draft) is copied into
 * the following week. The origin plan is closed as history, the copy keeps
 * `carried_from_id` and a reason (derived when possible, else PIE fills it).
 */
class CarryOverValidationPlans
{
    public const UNFILLED = 'Belum diisi';

    /** @return int number of plans created */
    public function __invoke(?Carbon $today = null, bool $dryRun = false): int
    {
        $thisWeek = ($today ?? Carbon::today())->copy()->startOfWeek();
        $created = 0;

        $plans = ValidationPlan::query()
            ->whereNull('deleted_at')
            ->whereIn('status', ['Requested', 'Confirmed'])
            ->whereDate('week_start', '<', $thisWeek->toDateString())
            ->whereNull('carried_over_at')
            ->get();

        foreach ($plans as $plan) {
            if ($this->executed($plan)) {
                continue;
            }

            $created++;
            if ($dryRun) {
                continue;
            }

            ValidationPlan::create([
                'case_id' => $plan->case_id,
                'product_id' => $plan->product_id,
                'product_name' => $plan->product_name,
                'week_start' => $thisWeek->toDateString(),
                'status' => $plan->status,
                'notes' => $plan->notes,
                'notes_scope' => $plan->notes_scope,
                'requested_by_user_id' => $plan->requested_by_user_id,
                'requested_by_name' => $plan->requested_by_name,
                'carried_from_id' => $plan->id,
                'carry_reason' => $this->reason($plan),
            ]);

            $plan->carried_over_at = Carbon::now();
            $plan->save();
        }

        return $created;
    }

    private function executed(ValidationPlan $plan): bool
    {
        $trialIds = ValidationCaseLink::query()
            ->where('case_id', $plan->case_id)
            ->where('kind', 'trial')
            ->pluck('ref_id');

        return $trialIds->isNotEmpty() && Trial::query()
            ->whereNull('deleted_at')
            ->whereIn('id', $trialIds)
            ->where('progress_status', '!=', 'Draft')
            ->exists();
    }

    private function reason(ValidationPlan $plan): string
    {
        $a = ValidationAssessment::query()->whereNull('deleted_at')->where('case_id', $plan->case_id)->first();
        $reasons = [];
        if ($a !== null) {
            if ($a->pm_received_date === null && ! $a->pm_na) {
                $reasons[] = 'PM belum diterima';
            }
            if ($a->bulk_received_date === null && ! $a->bulk_na) {
                $reasons[] = 'Bulk belum diterima';
            }
        }

        return $reasons === [] ? self::UNFILLED : implode(', ', $reasons);
    }
}
