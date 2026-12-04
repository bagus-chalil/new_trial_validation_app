<?php

namespace App\Services\Projects;

use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\ProjectStageTemplate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Schedule maths shared by "Muat/Sisipkan Template", "Susun Ulang Jadwal" and
 * Check Tooling -> Project (port of the old tracker's buildStages()).
 *
 * A template stage is `{name, pic, days, par}`: `days` is the planned length,
 * `par` runs it in parallel with the previous stage instead of after it.
 */
class StageScheduler
{
    /**
     * Pick the template the old tracker would pick for a category: same
     * category, else any "tooling" one, else any "machine" one, else the first.
     */
    public function templateFor(string $category): ?ProjectStageTemplate
    {
        $all = ProjectStageTemplate::query()->orderBy('id')->get();

        return $all->firstWhere('category', $category)
            ?? $all->first(fn ($t) => preg_match('/tooling/i', $t->category ?: $t->name) === 1)
            ?? $all->first(fn ($t) => preg_match('/machine/i', $t->category ?: $t->name) === 1)
            ?? $all->first();
    }

    /**
     * Clean template stage definitions (drops blank names, clamps days).
     *
     * @param  array<int, mixed>|null  $defs
     * @return array<int, array{name: string, pic: string, days: int, par: bool}>
     */
    public function normalizeDefs(?array $defs): array
    {
        $out = [];
        foreach ($defs ?? [] as $def) {
            if (! is_array($def)) {
                continue;
            }
            $name = trim((string) ($def['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $out[] = [
                'name' => mb_substr($name, 0, 160),
                'pic' => mb_substr(trim((string) ($def['pic'] ?? '')), 0, 100),
                'days' => max(1, min(3650, (int) ($def['days'] ?? 1))),
                'par' => (bool) ($def['par'] ?? false),
            ];
        }

        return $out;
    }

    /**
     * Turn template definitions into dated stage attributes starting on $base.
     * Sequential stages follow the latest end so far; a parallel one starts
     * with the stage before it.
     *
     * @param  array<int, mixed>|null  $defs
     * @return array<int, array<string, mixed>>
     */
    public function build(?array $defs, Carbon $base): array
    {
        $cursor = $base->copy()->startOfDay();
        $prevStart = $cursor->copy();
        $out = [];

        foreach ($this->normalizeDefs($defs) as $def) {
            $start = ($def['par'] && $out !== []) ? $prevStart->copy() : $cursor->copy();
            $end = $start->copy()->addDays($def['days'] - 1);

            $out[] = [
                'name' => $def['name'],
                'stage_type' => preg_match('/valid|trial/i', $def['name']) === 1 ? 'Validation' : 'General',
                'pic_name' => $def['pic'],
                'plan_start' => $start->toDateString(),
                'plan_end' => $end->toDateString(),
                'is_parallel' => $def['par'],
                'status' => 'Not Started',
                'progress' => 0,
            ];

            $prevStart = $start;
            $next = $end->copy()->addDay();
            if ($next->gt($cursor)) {
                $cursor = $next;
            }
        }

        return $out;
    }

    /**
     * Re-date existing stages from $start while keeping every stage's length
     * and parallel flag. Returns [stage id => [plan_start, plan_end]].
     *
     * @param  Collection<int, ProjectStage>  $stages  ordered by sort_order
     * @return array<int, array{0: string, 1: string}>
     */
    public function reschedule(Collection $stages, Carbon $start): array
    {
        $cursor = $start->copy()->startOfDay();
        $prevStart = $cursor->copy();
        $out = [];
        $first = true;

        foreach ($stages as $stage) {
            $days = ($stage->plan_start && $stage->plan_end)
                ? max(1, (int) $stage->plan_start->diffInDays($stage->plan_end) + 1)
                : 1;
            $s = ($stage->is_parallel && ! $first) ? $prevStart->copy() : $cursor->copy();
            $e = $s->copy()->addDays($days - 1);
            $out[$stage->id] = [$s->toDateString(), $e->toDateString()];

            $prevStart = $s;
            $next = $e->copy()->addDay();
            if ($next->gt($cursor)) {
                $cursor = $next;
            }
            $first = false;
        }

        return $out;
    }

    /**
     * Project period follows its stages (earliest start / latest end), as the
     * old tracker's applyAuto() did. No stage dates means nothing changes.
     */
    public function syncProjectDates(Project $project): void
    {
        $min = $project->stages()->min('plan_start');
        $max = $project->stages()->max('plan_end');

        if ($min) {
            $project->start_date = $min;
        }
        if ($max) {
            $project->end_date = $max;
        }
        $project->save();
    }
}
