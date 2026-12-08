<?php

namespace App\Http\Requests\Trials;

use App\Models\Trial;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateTrialRequest extends FormRequest
{
    public function authorize(): bool
    {
        $trial = Trial::whereNull('deleted_at')->findOrFail($this->route('trial'));

        return Gate::allows('update', $trial);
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
        $trial = Trial::whereNull('deleted_at')->find($this->route('trial'));

        return TrialRequestRules::rules(array_values(array_filter((array) ($trial?->machine_used ?? []), 'is_string')));
    }
}
