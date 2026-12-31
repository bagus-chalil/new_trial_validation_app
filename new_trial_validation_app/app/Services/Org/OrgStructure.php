<?php

namespace App\Services\Org;

use App\Models\OrgUnit;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * The company structure in memory (one small table, read once per request) and
 * the one place that answers "which team's work does this unit do?". Because
 * the answer is inherited, RNI set on the division covers Skin Care, Make Up
 * and every part below them; splitting a team never takes rights away.
 */
class OrgStructure
{
    /** The teams this app has work for. Everything else is "just where someone sits". */
    public const WORK_TEAMS = ['PRNI', 'RNI', 'PIE', 'PROD', 'QAC', 'PPIC'];

    /** `work_team` value that stops the inheritance: no team rights from here down. */
    public const NO_TEAM = 'NONE';

    /** Older spellings of a work team in users.department / users.review_unit. */
    private const ALIASES = ['PI' => 'PIE', 'PRD' => 'PROD', 'PRODUCTION' => 'PROD', 'QA' => 'QAC'];

    /** @var Collection<int, OrgUnit>|null */
    private ?Collection $units = null;

    /**
     * Empty while a deploy has copied the code but not yet run the migration.
     *
     * @return Collection<int, OrgUnit> keyed by id, in display order
     */
    public function units(): Collection
    {
        return $this->units ??= $this->load();
    }

    /** @return Collection<int, OrgUnit> */
    private function load(): Collection
    {
        try {
            return OrgUnit::query()
                ->whereNull('deleted_at')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get()
                ->keyBy('id');
        } catch (QueryException $e) {
            if (Schema::hasTable('org_units')) {
                throw $e;
            }

            return new Collection;
        }
    }

    public function flush(): void
    {
        $this->units = null;
    }

    /** The work team a typed code stands for (PRD -> PROD), or null when it is not one. */
    public static function teamFromCode(?string $code): ?string
    {
        $code = User::normalizeDepartment($code);
        $code = self::ALIASES[$code] ?? $code;

        return in_array($code, self::WORK_TEAMS, true) ? $code : null;
    }

    /** @return list<string> every spelling that means this work team */
    public static function codesFor(string $team): array
    {
        return [$team, ...array_keys(self::ALIASES, $team, true)];
    }

    /** @return list<OrgUnit> from the division down to the unit itself */
    public function path(?int $unitId): array
    {
        $path = [];
        $unit = $unitId === null ? null : $this->units()->get($unitId);
        while ($unit !== null && count($path) < count(OrgUnit::LEVELS)) {
            array_unshift($path, $unit);
            $unit = $unit->parent_id === null ? null : $this->units()->get($unit->parent_id);
        }

        return $path;
    }

    public function label(?int $unitId): string
    {
        return implode(' › ', array_map(fn (OrgUnit $u) => $u->name, $this->path($unitId)));
    }

    /** What users.department holds for this unit: the team, or the division when nothing deeper is set. */
    public function departmentName(?int $unitId): ?string
    {
        $path = $this->path($unitId);

        return ($path[1] ?? $path[0] ?? null)?->name;
    }

    /** The work team of a unit: its own, else the nearest parent's. */
    public function workTeam(?int $unitId): ?string
    {
        foreach (array_reverse($this->path($unitId)) as $unit) {
            if ($unit->work_team !== null) {
                return $unit->work_team === self::NO_TEAM ? null : $unit->work_team;
            }
        }

        return null;
    }

    /** @param list<string> $names division, team, part (empty ones are skipped) */
    public function idByNames(array $names): ?int
    {
        $id = null;
        foreach (array_filter($names, fn (string $n) => $n !== '') as $name) {
            $id = $this->units()->first(fn (OrgUnit $u) => $u->parent_id === $id && $u->name === $name)?->id;
            if ($id === null) {
                return null;
            }
        }

        return $id;
    }

    /**
     * The one team with this name, else the division. Null for a name that is
     * neither, or that more than one team has. Parts are never guessed: Skin
     * Care exists in RNI and in Production.
     */
    public function idByDepartment(?string $department): ?int
    {
        $name = User::normalizeDepartment($department);
        if ($name === '') {
            return null;
        }
        foreach (['team', 'division'] as $level) {
            $hits = $this->units()->filter(fn (OrgUnit $u) => $u->level === $level && User::normalizeDepartment($u->name) === $name);
            if ($hits->isNotEmpty()) {
                return $hits->count() === 1 ? $hits->first()->id : null;
            }
        }

        return null;
    }

    /** @return list<int> */
    public function unitIdsForTeam(string $team): array
    {
        return array_values($this->units()->keys()->filter(fn (int $id) => $this->workTeam($id) === $team)->all());
    }

    /** @return list<int> the unit and everything below it */
    public function subtreeIds(int $unitId): array
    {
        return array_values($this->units()->keys()
            ->filter(fn (int $id) => in_array($unitId, array_map(fn (OrgUnit $u) => $u->id, $this->path($id)), true))
            ->all());
    }

    /**
     * Depth-first list for pickers and the structure screen.
     *
     * @return list<array{id: int, parent_id: int|null, level: string, name: string, label: string, work_team: string|null, effective_team: string|null, sort_order: int}>
     */
    public function tree(): array
    {
        $children = $this->units()->groupBy(fn (OrgUnit $u) => $u->parent_id ?? 0);
        $rows = [];
        $walk = function (int $parentId) use (&$walk, &$rows, $children): void {
            foreach ($children->get($parentId, collect()) as $unit) {
                $rows[] = [
                    'id' => $unit->id,
                    'parent_id' => $unit->parent_id,
                    'level' => $unit->level,
                    'name' => $unit->name,
                    'label' => $this->label($unit->id),
                    'work_team' => $unit->work_team,
                    'effective_team' => $this->workTeam($unit->id),
                    'sort_order' => $unit->sort_order,
                ];
                $walk($unit->id);
            }
        };
        $walk(0);

        return $rows;
    }

    /** @return list<string> distinct team names: the list behind every "Department" field */
    public function teamNames(): array
    {
        return array_values($this->units()->where('level', 'team')->pluck('name')->unique()->sort()->all());
    }
}
