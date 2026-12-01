<?php

namespace App\Http\Requests\MasterData;

use App\Models\MdFinishedGood;
use App\Services\MasterData\MasterCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * Create / edit one Finished Good with its Bulk and PM links. Bulk codes arrive
 * as free text (comma, space or line separated) and are created on the fly;
 * PM codes must exist in the master.
 */
class SaveFinishedGoodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage-master-data');
    }

    protected function prepareForValidation(): void
    {
        $bulk = $this->input('bulk_codes');
        if (is_string($bulk)) {
            $bulk = preg_split('/[\s,;]+/', $bulk, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }

        $this->merge([
            'fg_code' => MasterCode::normalize((string) $this->input('fg_code')),
            'bulk_codes' => collect((array) $bulk)->map(fn ($c) => MasterCode::normalize((string) $c))->unique()->values()->all(),
            'primary_bulk_code' => MasterCode::normalize((string) $this->input('primary_bulk_code')) ?: null,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'id' => ['nullable', 'integer'],
            'fg_code' => ['required', 'string', 'max:60', 'regex:'.MasterCode::PATTERN],
            'name' => ['required', 'string', 'max:255'],
            'brand_customer' => ['nullable', 'string', 'max:120'],
            'product_type' => ['nullable', 'string', 'max:120'],
            'is_active' => ['nullable', 'boolean'],
            'bulk_codes' => ['array', 'max:60'],
            'bulk_codes.*' => ['string', 'max:60', 'regex:'.MasterCode::PATTERN],
            'primary_bulk_code' => ['nullable', 'string', 'max:60'],
            'pm_codes' => ['nullable', 'array', 'max:200'],
            'pm_codes.*' => ['string', 'exists:md_packaging_materials,pm_code'],
        ];
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $code = (string) $this->input('fg_code');
                if (MasterCode::isDummyFg($code)) {
                    $validator->errors()->add('fg_code', __('central_master.validation.dummy_fg'));

                    return;
                }

                // A new row must not silently overwrite an existing code.
                $id = $this->integer('id');
                $existing = MdFinishedGood::withTrashed()->where('fg_code', $code)->first();
                if ($id > 0 && ($existing === null || $existing->id !== $id)) {
                    $validator->errors()->add('fg_code', __('central_master.validation.code_locked'));
                } elseif ($id === 0 && $existing !== null) {
                    $validator->errors()->add('fg_code', __('central_master.validation.fg_exists'));
                }
            },
        ];
    }
}
