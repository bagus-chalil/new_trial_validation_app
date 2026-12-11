<?php

namespace App\Http\Requests\MasterData;

use App\Models\MdPackagingMaterial;
use App\Services\MasterData\MasterCode;
use App\Support\IerpSupplyType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SavePackagingMaterialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage-master-data');
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['pm_code' => MasterCode::normalize((string) $this->input('pm_code'))]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'id' => ['nullable', 'integer'],
            'pm_code' => ['required', 'string', 'max:60', 'regex:'.MasterCode::PATTERN],
            'name' => ['required', 'string', 'max:255'],
            'pm_type' => ['nullable', Rule::in(MdPackagingMaterial::TYPES)],
            'supplier' => ['nullable', 'string', 'max:160'],
            'uom' => ['nullable', 'string', 'max:30'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $id = $this->integer('id');
                $existing = MdPackagingMaterial::withTrashed()->where('pm_code', (string) $this->input('pm_code'))->first();
                if ($id > 0 && ($existing === null || $existing->id !== $id)) {
                    $validator->errors()->add('pm_code', __('central_master.validation.code_locked'));
                } elseif ($id === 0 && $existing !== null) {
                    $validator->errors()->add('pm_code', __('central_master.validation.pm_exists'));
                } elseif ($id === 0 && ($other = IerpSupplyType::conflict((string) $this->input('pm_code'), IerpSupplyType::PACKAGING_MATERIAL)) !== null) {
                    $validator->errors()->add('pm_code', __('central_master.validation.ierp_other_type', ['type' => __('central_master.ierp.types.'.$other)]));
                }
            },
        ];
    }
}
