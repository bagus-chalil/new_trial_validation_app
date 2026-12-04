<?php

namespace App\Actions\Projects;

use App\Models\Project;
use App\Models\ProjectStageTemplate;
use App\Models\User;

/** "Simpan Jadi Template": the project's current stages become a reusable template. */
class SaveProjectAsStageTemplate
{
    public function __construct(private readonly LogProjectActivity $log) {}

    public function __invoke(Project $project, string $name, User $user): ProjectStageTemplate
    {
        $stages = $project->stages()->orderBy('sort_order')->orderBy('id')->get()->map(fn ($s) => [
            'name' => $s->name,
            'pic' => $s->pic_name,
            'days' => ($s->plan_start && $s->plan_end) ? max(1, (int) $s->plan_start->diffInDays($s->plan_end) + 1) : 1,
            'par' => (bool) $s->is_parallel,
        ])->values()->all();

        $template = ProjectStageTemplate::create([
            'name' => mb_substr(trim($name), 0, 160),
            'category' => mb_substr($project->category, 0, 100),
            'owner_name' => mb_substr($user->name, 0, 100),
            'stages' => $stages,
        ]);

        ($this->log)($user, 'SAVE_STAGE_TEMPLATE', $project->id, $project->name, null, ['template' => $template->name, 'stages' => count($stages)]);

        return $template;
    }
}
