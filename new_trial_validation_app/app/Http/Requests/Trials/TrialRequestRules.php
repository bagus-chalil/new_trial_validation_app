<?php

namespace App\Http\Requests\Trials;

use App\Services\Machines\TrialMachineChoices;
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
            // Piloting #8: the trial uses no new bulk, so no Bulk date is needed.
            'bulk_ready_na' => ['nullable', 'boolean'],
        ];
    }
}
