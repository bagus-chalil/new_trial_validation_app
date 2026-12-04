<?php

namespace App\Http\Requests\Projects;

class RescheduleStagesRequest extends ProjectChildRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['start_date' => ['required', 'date']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['start_date' => __('projects.template.start_date')];
    }
}
