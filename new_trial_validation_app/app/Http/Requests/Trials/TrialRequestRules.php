<?php

namespace App\Http\Requests\Trials;

use App\Services\Machines\TrialMachineChoices;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Shared validation rules for the trial header create/edit form, used by
 * both StoreTrialRequest and UpdateTrialRequest since legacy enforces the
 * same battery of checks in both /trials/store and /trials/{id}/update
 * (public/index.php:351-390 and 415-461). Replaces legacy's manual
 * option_exists()/options_exist() master-option checks with Rule::exists().
 */
class TrialRequestRules
{
    /**
     * @param  list<string>  $currentMachines  machine_used already saved on the trial being edited: legacy free text stays valid while unchanged
     * @return array<string, array<int, mixed>>
     */
    public static function rules(array $currentMachines = []): array
    {
        // Machines come from the Machine Master (Mixing excluded), never typed by hand.
        $machines = array_values(array_unique([...TrialMachineChoices::values(), ...$currentMachines]));

        $masterOption = fn (string $type) => Rule::exists('master_options', 'name')
            ->where('type', $type)
            ->where('is_active', 1);

        return [
            'product_id' => [
                'required',
                'integer',
                Rule::exists('products', 'id')->where('is_active', 1)->whereNull('deleted_at'),
            ],
            'product_type' => ['required', 'string', $masterOption('product_type')],
            'validation_date' => ['required', 'date'],
            // Piloting #10: dated validation runs (Trial 1 Filling, Trial 2 Sealing, ...).
            'validation_dates' => ['nullable', 'array', 'max:10'],
            'validation_dates.*.scope' => ['nullable', 'string', 'max:100'],
            'validation_dates.*.trial_date' => ['required', 'date'],
            'validation_dates.*.pm_date' => ['nullable', 'date'],
            'validation_dates.*.note' => ['nullable', 'string', 'max:255'],
            'validation_category' => ['required', 'string', $masterOption('validation_category')],
            'risk_level' => ['required', Rule::in(['Low', 'Medium', 'High'])],
            'validation_scope' => ['required', 'array', 'min:1'],
            'validation_scope.*' => ['string', $masterOption('validation_scope')],
            'machine_used' => ['required', 'array', 'min:1'],
            'machine_used.*' => ['string', Rule::in($machines)],
            'estimate_qty' => ['required', 'numeric', 'min:0'],
            'batch_number' => ['required', 'string', 'max:200'],
            'bulk_code' => ['required', 'string', 'max:200'],
            'support_team' => ['required', 'string', 'max:200'],
            'initiated_person_team' => ['required', 'string', 'max:200'],
            'reason' => ['required', 'string'],
            'bom' => ['required', 'string'],
            // Trial Validation v2.0 side-table fields (vd_trial_meta).
            'pm_ready_date' => ['nullable', 'date'],
            'bulk_ready_date' => ['nullable', 'date'],
            // Piloting #6: Recommendation Line (a Machine Master line name).
            'recommendation_line' => ['nullable', 'string', 'max:255'],
            // Piloting #8: the trial uses no new bulk, so no Bulk date is needed.
            'bulk_ready_na' => ['nullable', 'boolean'],
        ];
    }

    /**
     * The header date follows the first dated run, so the old single date
     * (legacy app, KPI lead time) stays filled. Posts without runs are untouched.
     *
     * @return array<string, mixed>
     */
    public static function withHeaderDate(Request $request): array
    {
        $rows = array_values(array_filter((array) $request->input('validation_dates', []), 'is_array'));
        $first = $rows[0]['trial_date'] ?? null;

        return filled($first) ? ['validation_date' => $first] : [];
    }
}
