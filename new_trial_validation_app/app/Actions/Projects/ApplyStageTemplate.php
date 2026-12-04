<?php

namespace App\Actions\Projects;

use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\ProjectStageTemplate;
use App\Models\User;
use App\Services\Projects\StageScheduler;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * "Muat Template" (replace all stages) and "Sisipkan dari Template" (append)
 * from the old tracker. Also used when a Check Tooling becomes a project.
 */
class ApplyStageTemplate
{
    public function __construct(
        private readonly StageScheduler $scheduler,
        private readonly DeleteProjectStage $deleteStage,
        private readonly RecalculateProjectProgress $recalculate,
        private readonly LogProjectActivity $log,
    ) {}

    /**
     * @param  'replace'|'insert'  $mode
     * @return int number of stages created
     */
    public function __invoke(Project $project, ProjectStageTemplate $template, string $mode, Carbon $start, User $user): int
    {
        return DB::transaction(function () use ($project, $template, $mode, $start, $user) {
            if ($mode === 'replace') {
                $project->stages()->get()->each(fn (ProjectStage $stage) => ($this->deleteStage)($project, $stage, $user));
            }

            $order = (int) $project->stages()->max('sort_order');
            $rows = $this->scheduler->build($template->stages, $start);

            foreach ($rows as $row) {
                $project->stages()->create($row + ['sort_order' => ++$order]);
            }

            $this->scheduler->syncProjectDates($project);
            ($this->recalculate)($project);

            ($this->log)($user, 'APPLY_TEMPLATE', $project->id, $project->name, null, [
                'template' => $template->name,
                'mode' => $mode,
                'stages' => count($rows),
            ]);

            return count($rows);
        });
    }
}
