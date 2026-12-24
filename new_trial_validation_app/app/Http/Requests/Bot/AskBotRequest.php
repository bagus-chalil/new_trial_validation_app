<?php

namespace App\Http\Requests\Bot;

use Illuminate\Foundation\Http\FormRequest;

class AskBotRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'max:500'],
            'from' => ['nullable', 'integer', 'min:1'],
            'context' => ['nullable', 'array'],
            'context.trial_code' => ['nullable', 'string', 'max:60'],
            'context.fg_code' => ['nullable', 'string', 'max:20'],
            'context.data_question' => ['nullable', 'string', 'max:500'],
            'context.guide' => ['nullable', 'string', 'max:60'],
            'context.guide_question' => ['nullable', 'string', 'max:500'],
            'context.list' => ['nullable', 'string', 'max:60'],
        ];
    }
}
