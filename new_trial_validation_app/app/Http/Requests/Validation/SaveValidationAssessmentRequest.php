<?php

namespace App\Http\Requests\Validation;

use App\Models\MdFinishedGood;
use App\Models\ValidationAssessment;
use App\Services\Validation\CaseRiskLock;
use App\Support\ValidationCaseType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveValidationAssessmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $assessment = $this->route('assessment');

        return $assessment === null
            ? Gate::allows('create', ValidationAssessment::class)
            : Gate::allows('update', ValidationAssessment::query()->findOrFail((int) $assessment));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $masterOption = fn (string $type) => Rule::exists('master_options', 'name')
            ->where('type', $type)
            ->where('is_active', 1);

        return [
            // The Case type is fixed by the number, so it is only set on create
            // (and not at all when completing an existing Case: `case_id`).
            'case_type' => [$this->route('assessment') === null ? 'required_without:case_id' : 'nullable', 'nullable', Rule::in(ValidationCaseType::ASSESSMENT)],
            // "Lengkapi Assessment": attach the Assessment to a Case that has none yet.
            'case_id' => [
                'nullable',
                'integer',
                Rule::exists('vd_cases', 'id')->whereNull('deleted_at'),
                Rule::unique('vd_assessments', 'case_id')->whereNull('deleted_at'),
            ],
            // Source document the Assessment is made from (linked to the new Case on create).
            'from_tooling_id' => ['nullable', 'integer', Rule::exists('pm_toolings', 'id')->whereNull('deleted_at'), Rule::unique('vd_case_links', 'ref_key')->where('kind', 'tooling')],
            'from_improvement_id' => ['nullable', 'integer', Rule::exists('pm_improvements', 'id')->whereNull('deleted_at'), Rule::unique('vd_case_links', 'ref_key')->where('kind', 'improvement')],
            'product_id' => ['nullable', 'integer', Rule::exists('products', 'id')->where('is_active', 1)->whereNull('deleted_at')],
            // SKU name as agreed in the validation meeting; an existing product keeps its own name.
            'sku_name' => ['nullable', 'string', 'max:255'],
            'product_name' => ['nullable', 'string', 'max:255'],
            // Central master (Tahap M). Required for Medium / High risk, optional for Low.
            'fg_code' => [
                'nullable',
                'string',
                'max:60',
                'required_if:risk_level,Medium,High',
                Rule::exists('md_finished_goods', 'fg_code')->where('is_active', 1)->whereNull('deleted_at'),
            ],
            'pm_codes' => ['nullable', 'array'],
            'pm_codes.*' => ['string', 'max:60', Rule::exists('md_packaging_materials', 'pm_code')->where('is_active', 1)->whereNull('deleted_at')],
            'bulk_codes' => ['nullable', 'array'],
            'bulk_codes.*' => ['string', 'max:60'],
            'receive_date' => ['required', 'date'],
            'validation_meeting_date' => ['nullable', 'date'],
            // Customer and Brand are optional (piloting): they are filled in the master data instead.
            'client' => ['nullable', 'string', 'max:150'],
            'brand' => ['nullable', 'string', 'max:150'],
            // Piloting #8: QCO number / link typed by hand until QCO is integrated.
            'qco_no' => ['nullable', 'string', 'max:80'],
            'qco_link' => ['nullable', 'string', 'max:500'],
            // Piloting #8: full Sales Date; sales_month is derived from it.
            'sales_date' => ['nullable', 'date'],
            'sales_month' => ['nullable', 'date_format:Y-m'],
            'qty_po' => ['nullable', 'integer', 'min:0'],
            // Piloting #5: PO quantity as free text ("5,000/sku"); wins over qty_po.
            'qty_po_text' => ['nullable', 'string', 'max:60'],
            // Piloting #8: PM / Bulk trial received dates. Optional here (they can
            // also be filled on the trial form), but required before Submit for Review.
            'pm_received_date' => ['nullable', 'date'],
            'bulk_received_date' => ['nullable', 'date'],
            'bulk_na' => ['nullable', 'boolean'],
            'packaging_type' => ['required', 'string', $masterOption('product_type')],
            'validation_scope' => ['required', 'array', 'min:1'],
            'validation_scope.*' => ['string', $masterOption('validation_scope')],
            'recommended_machine' => ['nullable', 'string', 'max:255'],
            // QCO is "Coming soon" (D19), so it is not accepted here.
            'risk_level' => ['required', Rule::in(['Low', 'Medium', 'High'])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            if (! $this->filled('product_id') && ! $this->filled('sku_name') && ! $this->filled('product_name') && ! $this->filled('fg_code')) {
                $v->errors()->add('sku_name', __('assessment.validation.sku_required'));
            }

            // Bulk codes must be linked to the chosen FG in the central master.
            $fg = (string) $this->input('fg_code', '');
            $bulks = array_values(array_filter((array) $this->input('bulk_codes', [])));
            if ($bulks !== []) {
                $allowed = $fg === '' ? [] : MdFinishedGood::query()->where('fg_code', $fg)->first()?->bulks()->pluck('md_bulks.bulk_code')->all();
                foreach ($bulks as $code) {
                    if (! in_array($code, $allowed ?? [], true)) {
                        $v->errors()->add('bulk_codes', __('assessment.validation.bulk_not_linked', ['code' => $code]));
                        break;
                    }
                }
            }

            // Risk is locked once the first trial of the Case was submitted.
            $id = $this->route('assessment');
            if ($id !== null) {
                $assessment = ValidationAssessment::query()->find((int) $id);
                if ($assessment !== null && $assessment->risk_level !== $this->input('risk_level') && CaseRiskLock::isLocked($assessment->case_id)) {
                    $v->errors()->add('risk_level', __('assessment.validation.risk_locked'));
                }
            }
        });
    }
}
