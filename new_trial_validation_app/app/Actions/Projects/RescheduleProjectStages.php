<?php

namespace App\Actions\Projects;

use App\Models\Project;
use App\Models\User;
use App\Services\Projects\StageScheduler;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** "Susun Ulang Jadwal": re-date every stage from a new start, keeping lengths and the parallel flags. */
class RescheduleProjectStages
{
    public function __construct(
        private readonly StageScheduler $scheduler,
        private readonly LogProjectActivity $log,
    ) {}

    public function __invoke(Project $project, Carbon $start, User $user): int
    {
        return DB::transaction(function () use ($project, $start, $user) {
            $stages = $project->stages()->orderBy('sort_order')->orderBy('id')->get();
            $dates = $this->scheduler->reschedule($stages, $start);

            foreach ($stages as $stage) {
                [$planStart, $planEnd] = $dates[$stage->id];
                $stage->update(['plan_start' => $planStart, 'plan_end' => $planEnd]);
            }

            $this->scheduler->syncProjectDates($project);
            ($this->log)($user, 'RESCHEDULE_STAGES', $project->id, $project->name, null, [
                'start' => $start->toDateString(),
                'stages' => $stages->count(),
            ]);

            return $stages->count();
        });
    }
}
