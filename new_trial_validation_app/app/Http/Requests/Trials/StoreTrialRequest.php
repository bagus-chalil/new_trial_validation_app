<?php

namespace App\Http\Requests\Trials;

use App\Models\Trial;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreTrialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', Trial::class);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(TrialRequestRules::withHeaderDate($this));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            ...TrialRequestRules::rules(),
            // Projects module Fase 4: link the new trial to this Validation
            // stage (checked in TrialController::store()).
            'project_stage_id' => ['nullable', 'integer'],
            // Trial Validation v2.0 Tahap 2: attach the new trial to this Case.
            'case_id' => ['nullable', 'integer'],
        ];
    }
}
