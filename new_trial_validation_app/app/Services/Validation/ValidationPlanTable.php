<?php

namespace App\Services\Validation;

use App\Models\ValidationAssessment;
use App\Models\ValidationPlan;
use App\Services\Pdf\ExportFormat;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Rows of the weekly "Validation Filpack Plan (W50)" table (piloting #12):
 * one row per Validation Plan with what PPIC needs to schedule it, taken from
 * the Case's Assessment. The page, the Excel export and the PDF all read the
 * same rows, so the numbers cannot drift apart.
 *
 * PM / Bulk readiness is derived from the dates received on the Assessment
 * (the trial form keeps them in step, see CaseTrialDateSync):
 *   na        flagged N/A
 *   ready     a date on or before today
 *   expected  a date still in the future
 *   pending   no date yet
 * The data holds one PM date per Assessment, so there is one PM column, not
 * separate Primary / Secondary ones.
 */
class ValidationPlanTable
{
    /**
     * @param  Collection<int, ValidationPlan>  $plans
     * @return list<array<string, mixed>>
     */
    public function rows(Collection $plans): array
    {
        $assessments = $plans->isEmpty() || ! Schema::hasTable('vd_assessments')
            ? collect()
            : ValidationAssessment::query()
                ->whereNull('deleted_at')
                ->whereIn('case_id', $plans->pluck('case_id')->unique()->all())
                ->with('extra')
                ->orderBy('id')
                ->get()
                ->keyBy('case_id');

        $rows = [];
        foreach ($plans as $plan) {
            $a = $assessments->get($plan->case_id);

            $rows[] = [
                'week_label' => 'W'.$plan->week_start->isoWeek,
                'week_start' => $plan->week_start->toDateString(),
                'sales_month' => $this->salesMonth($a?->sales_month),
                'client' => $a === null ? '' : trim((string) $a->client),
                'product_name' => $plan->product_name,
                'qty' => $this->qty($a),
                'pm' => $this->readiness($a?->pm_received_date, (bool) ($a->pm_na ?? false)),
                'bulk' => $this->readiness($a?->bulk_received_date, (bool) ($a->bulk_na ?? false)),
                'status' => $plan->status,
                'remark' => $this->remark($plan),
            ];
        }

        return $rows;
    }

    /**
     * Plain text for a readiness cell in the Excel / PDF ("Ready · 5 Dec 2026").
     *
     * @param  array{state: string, date: string|null}  $readiness
     */
    public static function readinessText(array $readiness): string
    {
        $label = __('assessment.plan.state.'.$readiness['state']);

        return $readiness['date'] === null ? $label : $label.' · '.ExportFormat::date($readiness['date']);
    }

    /** @return array{state: string, date: string|null} */
    private function readiness(?CarbonInterface $date, bool $na): array
    {
        if ($na) {
            return ['state' => 'na', 'date' => null];
        }

        if ($date === null) {
            return ['state' => 'pending', 'date' => null];
        }

        return ['state' => $date->isFuture() ? 'expected' : 'ready', 'date' => $date->toDateString()];
    }

    private function qty(?ValidationAssessment $a): string
    {
        if ($a === null) {
            return '';
        }

        $text = trim((string) ($a->extra->qty_po_text ?? ''));

        return $text !== '' ? $text : ($a->qty_po === null ? '' : (string) $a->qty_po);
    }

    private function salesMonth(?string $value): string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return '';
        }

        try {
            return CarbonImmutable::createFromFormat('Y-m', $value)->translatedFormat('M Y');
        } catch (Throwable) {
            return $value;
        }
    }

    private function remark(ValidationPlan $plan): string
    {
        $parts = array_filter([
            trim((string) $plan->notes),
            trim((string) $plan->ppic_note),
            $plan->carried_from_id !== null
                ? __('assessment.plan.carried_badge').': '.(trim((string) $plan->carry_reason) ?: __('assessment.plan.carry_unfilled'))
                : '',
        ], fn (string $s) => $s !== '');

        return implode(' / ', $parts);
    }
}
