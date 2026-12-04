<?php

namespace App\Http\Requests\Projects;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;

/** "Kelola Template": anyone who may create projects may manage the shared templates. */
class SaveStageTemplatesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('create', Project::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'templates' => ['present', 'array', 'max:100'],
            'templates.*.id' => ['nullable', 'integer'],
            'templates.*.name' => ['required', 'string', 'max:160'],
            'templates.*.category' => ['nullable', 'string', 'max:100'],
            'templates.*.owner_name' => ['nullable', 'string', 'max:100'],
            'templates.*.stages' => ['nullable', 'array', 'max:60'],
            'templates.*.stages.*.name' => ['required', 'string', 'max:160'],
            'templates.*.stages.*.pic' => ['nullable', 'string', 'max:100'],
            'templates.*.stages.*.days' => ['required', 'integer', 'between:1,3650'],
            'templates.*.stages.*.par' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'templates.*.name' => __('projects.template.name'),
            'templates.*.stages.*.name' => __('projects.stage.name'),
            'templates.*.stages.*.days' => __('projects.template.days'),
        ];
    }
}
