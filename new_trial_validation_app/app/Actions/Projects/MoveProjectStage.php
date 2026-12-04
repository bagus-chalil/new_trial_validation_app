<?php

namespace App\Actions\Projects;

use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Moves a stage one place up or down in the project's stage order (the old tracker's ▲ / ▼). */
class MoveProjectStage
{
    public function __construct(private readonly LogProjectActivity $log) {}

    /**
     * @param  'up'|'down'  $direction
     */
    public function __invoke(Project $project, ProjectStage $stage, string $direction, User $user): void
    {
        DB::transaction(function () use ($project, $stage, $direction, $user) {
            $ordered = $project->stages()->orderBy('sort_order')->orderBy('id')->get();

            // Imported stages can share a sort_order, so renumber first.
            foreach ($ordered->values() as $i => $row) {
                if ((int) $row->sort_order !== $i + 1) {
                    $row->update(['sort_order' => $i + 1]);
                }
            }

            $position = $ordered->search(fn (ProjectStage $row) => $row->id === $stage->id);
            $target = $direction === 'up' ? $position - 1 : $position + 1;

            if ($position === false || $target < 0 || $target >= $ordered->count()) {
                return;
            }

            $a = $ordered[$position];
            $b = $ordered[$target];
            [$orderA, $orderB] = [$a->sort_order, $b->sort_order];
            $a->update(['sort_order' => $orderB]);
            $b->update(['sort_order' => $orderA]);

            ($this->log)($user, 'MOVE_STAGE', $project->id, $project->name, null, ['stage' => $stage->name, 'direction' => $direction]);
        });
    }
}
