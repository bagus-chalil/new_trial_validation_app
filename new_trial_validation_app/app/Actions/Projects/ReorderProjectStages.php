<?php

namespace App\Actions\Projects;

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Saves a drag-and-drop order of a project's stages (ids in the new order). */
class ReorderProjectStages
{
    public function __construct(private readonly LogProjectActivity $log) {}

    /**
     * @param  list<int>  $orderedIds
     */
    public function __invoke(Project $project, array $orderedIds, User $user): void
    {
        DB::transaction(function () use ($project, $orderedIds, $user) {
            $current = $project->stages()->orderBy('sort_order')->orderBy('id')->get();
            $known = $current->pluck('id')->all();

            // Keep any stage the client did not mention at the end, in its old order.
            $ids = array_values(array_unique(array_merge(
                array_values(array_intersect($orderedIds, $known)),
                array_values(array_diff($known, $orderedIds)),
            )));

            if ($ids === $known) {
                return;
            }

            $byId = $current->keyBy('id');

            foreach ($ids as $i => $id) {
                if ((int) $byId[$id]->sort_order !== $i + 1) {
                    $byId[$id]->update(['sort_order' => $i + 1]);
                }
            }

            ($this->log)($user, 'REORDER_STAGES', $project->id, $project->name, null, ['order' => $ids]);
        });
    }
}
