<?php

namespace App\Http\Requests\Bot;

use App\Services\Ai\Bot\Forms\BotFormEngine;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BotFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(['start', 'answer', 'skip', 'edit', 'save', 'cancel'])],
            'form' => ['required_if:action,start', 'string', Rule::in(app(BotFormEngine::class)->keys())],
            'token' => ['required_unless:action,start', 'string', 'alpha_num', 'size:32'],
            'field' => ['required_if:action,edit', 'nullable', 'string', 'max:40'],
            'value' => ['required_if:action,answer', 'nullable', 'string', 'max:5000'],
        ];
    }
}
