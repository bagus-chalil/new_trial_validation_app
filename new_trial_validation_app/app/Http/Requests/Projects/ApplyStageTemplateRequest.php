<?php

namespace App\Http\Requests\Projects;

use Illuminate\Validation\Rule;

class ApplyStageTemplateRequest extends ProjectChildRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'template_id' => ['required', 'integer', Rule::exists('pm_stage_templates', 'id')],
            'mode' => ['required', Rule::in(['replace', 'insert'])],
            'start_date' => ['required', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'template_id' => __('projects.template.template'),
            'start_date' => __('projects.template.start_date'),
        ];
    }
}
