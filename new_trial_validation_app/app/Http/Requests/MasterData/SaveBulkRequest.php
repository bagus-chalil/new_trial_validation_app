<?php

namespace App\Http\Requests\MasterData;

use App\Models\MdBulk;
use App\Services\MasterData\MasterCode;
use App\Support\IerpSupplyType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class SaveBulkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage-master-data');
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['bulk_code' => MasterCode::normalize((string) $this->input('bulk_code'))]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'id' => ['nullable', 'integer'],
            'bulk_code' => ['required', 'string', 'max:60', 'regex:'.MasterCode::PATTERN],
            'name' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $id = $this->integer('id');
                $existing = MdBulk::withTrashed()->where('bulk_code', (string) $this->input('bulk_code'))->first();
                if ($id > 0 && ($existing === null || $existing->id !== $id)) {
                    $validator->errors()->add('bulk_code', __('central_master.validation.code_locked'));
                } elseif ($id === 0 && $existing !== null) {
                    $validator->errors()->add('bulk_code', __('central_master.validation.bulk_exists'));
                } elseif ($id === 0 && ($other = IerpSupplyType::conflict((string) $this->input('bulk_code'), IerpSupplyType::BULK)) !== null) {
                    $validator->errors()->add('bulk_code', __('central_master.validation.ierp_other_type', ['type' => __('central_master.ierp.types.'.$other)]));
                }
            },
        ];
    }
}
