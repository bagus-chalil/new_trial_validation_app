<?php

namespace App\Http\Requests\Projects;

class SaveProjectAsTemplateRequest extends ProjectChildRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:160']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => __('projects.template.name')];
    }
}
