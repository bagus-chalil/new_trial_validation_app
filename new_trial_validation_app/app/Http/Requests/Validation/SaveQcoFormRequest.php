<?php

namespace App\Http\Requests\Validation;

use App\Services\Validation\ValidationRoles;
use App\Support\QcoFormTemplate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveQcoFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ValidationRoles::isQaEditor($this->user());
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $text = fn (int $max = 150) => ['nullable', 'string', 'max:'.$max];

        return [
            'type_of_order' => ['required', Rule::in(QcoFormTemplate::ORDER_TYPES)],
            'issue_date' => ['required', 'date'],
            'mkt_staff_name' => $text(),
            'mkt_staff_email' => ['nullable', 'email', 'max:150'],
            'team_leader_name' => $text(),
            'team_leader_email' => ['nullable', 'email', 'max:150'],

            'client_name' => ['required', 'string', 'max:150'],
            'client_code' => $text(40),
            'pic_name' => $text(),
            'client_phone' => $text(60),
            'client_email' => ['nullable', 'email', 'max:150'],
            'business_type' => ['nullable', 'string', Rule::in(QcoFormTemplate::BUSINESS_TYPES)],

            'brand' => $text(),
            'product_name' => ['required', 'string', 'max:255'],
            // Central FG master; empty when the FG does not exist there yet.
            'fg_code' => ['nullable', 'string', 'max:60', Rule::exists('md_finished_goods', 'fg_code')->where('is_active', 1)->whereNull('deleted_at')],
            'product_type' => $text(60),
            'packaging_type' => $text(120),
            'netto_weight' => $text(60),
            'order_qty' => $text(60),
            'yearly_forecast' => $text(60),
            'target_launching' => ['nullable', 'date'],
            'destination' => $text(120),
            'monthly_closing' => ['nullable', 'date'],

            'pm_items' => ['nullable', 'array'],
            'pm_items.*' => ['array'],
            'pm_items.*.*.name' => $text(),
            'pm_items.*.*.source' => ['nullable', Rule::in(array_merge([''], QcoFormTemplate::SOURCES))],
            'pm_items.*.*.risk' => ['nullable', Rule::in(array_merge([''], QcoFormTemplate::RISKS))],
            'pm_items.*.*.note' => $text(255),

            'category' => ['nullable', 'array'],
            'category.*' => $text(120),
            // Every nested key needs a rule: Laravel drops unvalidated keys of an array that has nested rules.
            'certifications' => ['nullable', 'array'],
            'certifications.*.key' => ['required', 'string', 'max:40'],
            'certifications.*.checked' => ['nullable', 'boolean'],
            'certifications.*.due_date' => ['nullable', 'date'],
            'certifications.*.note' => $text(255),
            'validation_stage' => ['nullable', 'array'],
            'validation_stage.*.key' => ['required', 'string', 'max:40'],
            'validation_stage.*.checked' => ['nullable', 'boolean'],
            'validation_stage.*.done' => ['nullable', 'boolean'],
            'validation_stage.*.note' => $text(255),
            'validation_stage.*.link' => $text(500),
            'manufacturing_stage' => ['nullable', 'array'],
            'manufacturing_stage.*.key' => ['required', 'string', 'max:40'],
            'manufacturing_stage.*.checked' => ['nullable', 'boolean'],
            'manufacturing_stage.*.need_risk' => ['nullable', Rule::in(['', 'YES', 'NO'])],
            'manufacturing_stage.*.note' => $text(255),
            'approvals' => ['nullable', 'array'],
            'final_status' => ['nullable', 'array'],
            'approvals.*.key' => ['required', 'string', 'max:40'],
            'approvals.*.status' => ['nullable', Rule::in(array_merge([''], QcoFormTemplate::APPROVAL_STATUSES))],
            'approvals.*.postpone_until' => ['nullable', 'date'],
            'approvals.*.comment' => $text(500),
            'approvals.*.signed_by' => $text(),
            'approvals.*.signed_at' => ['nullable', 'date'],
            'final_status.*.key' => ['required', 'string', 'max:40'],
            'final_status.*.status' => ['nullable', Rule::in(array_merge([''], QcoFormTemplate::APPROVAL_STATUSES))],
            'final_status.*.postpone_until' => ['nullable', 'date'],
            'final_status.*.comment' => $text(500),
            'final_status.*.signed_by' => $text(),
            'final_status.*.signed_at' => ['nullable', 'date'],
            'notes' => $text(2000),
        ];
    }
}
