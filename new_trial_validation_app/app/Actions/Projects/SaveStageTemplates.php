<?php

namespace App\Actions\Projects;

use App\Models\ProjectStageTemplate;
use App\Services\Projects\StageScheduler;
use Illuminate\Support\Facades\DB;

/**
 * "Kelola Template": the manage dialog edits every template at once and saves
 * the whole list. Rows with an id are updated, rows without one are created,
 * templates missing from the list are deleted.
 */
class SaveStageTemplates
{
    public function __construct(private readonly StageScheduler $scheduler) {}

    /**
     * @param  array<int, array<string, mixed>>  $templates
     */
    public function __invoke(array $templates): void
    {
        DB::transaction(function () use ($templates) {
            $keep = [];

            foreach ($templates as $row) {
                $attrs = [
                    'name' => mb_substr(trim((string) $row['name']), 0, 160),
                    'category' => mb_substr(trim((string) ($row['category'] ?? '')), 0, 100),
                    'owner_name' => mb_substr(trim((string) ($row['owner_name'] ?? '')), 0, 100),
                    'stages' => $this->scheduler->normalizeDefs($row['stages'] ?? []),
                ];

                $model = ! empty($row['id']) ? ProjectStageTemplate::find((int) $row['id']) : null;
                $model ??= new ProjectStageTemplate;
                $model->fill($attrs)->save();
                $keep[] = $model->id;
            }

            ProjectStageTemplate::query()->whereNotIn('id', $keep)->delete();
        });
    }
}
