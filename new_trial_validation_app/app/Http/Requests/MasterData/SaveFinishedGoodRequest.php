<?php

namespace App\Http\Requests\MasterData;

use App\Models\MdFinishedGood;
use App\Services\MasterData\MasterCode;
use App\Support\BomText;
use App\Support\IerpSupplyType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * Create / edit one Finished Good with its Bulk and PM links. Bulk codes arrive
 * as free text (comma, space or line separated) and are created on the fly;
 * PM codes must exist in the master.
 *
 * Piloting feedback #4: the BOM may instead arrive as `bom_text`, the BOM
 * pasted from iERP. It is read with App\Support\BomText into bulk_codes,
 * pm_codes and bom_items; then PM codes need not exist yet, because
 * SaveFinishedGood creates the missing Bulk / PM rows from bom_items.
 */
class SaveFinishedGoodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage-master-data');
    }

    protected function prepareForValidation(): void
    {
        if ($this->isBomPaste()) {
            $items = BomText::parse((string) $this->input('bom_text'))['items'];
            $codes = fn (string $kind) => collect($items)->where('kind', $kind)->pluck('code')->unique()->values()->all();

            $this->merge([
                'bulk_codes' => $codes('bulk'),
                'pm_codes' => $codes('pm'),
                'primary_bulk_code' => null,
                'bom_items' => $items,
            ]);
        }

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
            'product_type' => ['nullable', 'string', 'max:120'],
            'is_active' => ['nullable', 'boolean'],
            'bulk_codes' => ['array', 'max:60'],
            'bulk_codes.*' => ['string', 'max:60', 'regex:'.MasterCode::PATTERN],
            'primary_bulk_code' => ['nullable', 'string', 'max:60'],
            'pm_codes' => ['nullable', 'array', 'max:200'],
            'pm_codes.*' => $this->isBomPaste()
                ? ['string', 'max:60', 'regex:'.MasterCode::PATTERN]
                : ['string', 'exists:md_packaging_materials,pm_code'],
            'bom_text' => ['nullable', 'string', 'max:20000'],
            'bom_items' => ['nullable', 'array', 'max:260'],
            'bom_items.*.code' => ['required', 'string', 'max:60'],
            'bom_items.*.kind' => ['required', 'in:bulk,pm'],
            'bom_items.*.name' => ['nullable', 'string'],
            'bom_items.*.component' => ['nullable', 'string'],
        ];
    }

    private function isBomPaste(): bool
    {
        return trim((string) $this->input('bom_text')) !== '';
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
                } elseif ($id === 0 && ($other = IerpSupplyType::conflict((string) $this->input('fg_code'), IerpSupplyType::FG)) !== null) {
                    $validator->errors()->add('fg_code', __('central_master.validation.ierp_other_type', ['type' => __('central_master.ierp.types.'.$other)]));
                }
            },
        ];
    }
}
