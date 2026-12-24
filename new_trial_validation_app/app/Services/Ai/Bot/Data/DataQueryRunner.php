<?php

namespace App\Services\Ai\Bot\Data;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Runs a validated plan, read-only, with the asking user's own access rights. SQL comes only from
 * DataCatalog; plan values are always bound parameters.
 *
 * @phpstan-import-type Plan from DataPlan
 * @phpstan-import-type Dataset from DataCatalog
 *
 * @phpstan-type Row array{label: string, value: float, text: string, raw: list<string>, trial_id?: int, trial_code?: string}
 * @phpstan-type DataResult array{state: 'ok'|'denied'|'unavailable', plan: Plan, unit: string, total: float|null, rows: list<Row>, more: int}
 */
class DataQueryRunner
{
    /** Column aliases of the (at most two) grouping dimensions. */
    private const GROUP_ALIASES = ['d0', 'd1'];

    public function __construct(private readonly DataCatalog $catalog) {}

    /**
     * @param  Plan  $plan
     * @return DataResult
     */
    public function run(User $user, array $plan): array
    {
        $ds = $this->catalog->datasets()[$plan['dataset']];
        $empty = ['state' => 'ok', 'plan' => $plan, 'unit' => $ds['measures'][$plan['measure']]['unit'] ?? 'count', 'total' => null, 'rows' => [], 'more' => 0];

        $query = $ds['query']($user);
        if ($query === null) {
            return ['state' => 'denied'] + $empty;
        }

        try {
            $this->filter($query, $plan);

            return match (true) {
                $plan['measure'] === 'list' => $this->listing($query, $plan, $ds, $empty),
                $plan['group_by'] === [] => ['total' => $this->scalar($query, $ds['measures'][$plan['measure']]['sql'] ?? 'COUNT(*)')] + $empty,
                isset($ds['dimensions'][$plan['group_by'][0]]['json']) => $this->jsonGroups($query, $plan, $ds['dimensions'][$plan['group_by'][0]]['json'], $empty),
                default => $this->groups($query, $plan, $ds, $empty),
            };
        } catch (Throwable $e) {
            // Only the IPC database is allowed to be away; anything else is a real bug.
            if ($plan['dataset'] !== 'ipc_batches') {
                throw $e;
            }

            return ['state' => 'unavailable'] + $empty;
        }
    }

    /** @param  Plan  $plan */
    private function filter(Builder $query, array $plan): void
    {
        $filters = $this->catalog->filters($plan['dataset']);
        foreach ($plan['filters'] as $key => $value) {
            $filters[$key]['apply']($query, $value);
        }

        $range = DataPeriod::range($plan['period']);
        if ($range !== null) {
            $query->whereBetween($this->dateColumn($plan), [$range[0]->toDateTimeString(), $range[1]->toDateTimeString()]);
        }
    }

    /**
     * @param  Plan  $plan
     * @return literal-string
     */
    private function dateColumn(array $plan): string
    {
        $ds = $this->catalog->datasets()[$plan['dataset']];

        return ($ds['dates'] ?? [])[$plan['filters']['date_basis'] ?? ''] ?? $ds['date'];
    }

    /** @param  literal-string  $sql */
    private function scalar(Builder $query, string $sql): ?float
    {
        $value = $query->selectRaw($sql.' as v')->value('v');

        return $value === null ? null : (float) $value;
    }

    /**
     * @param  Plan  $plan
     * @param  Dataset  $ds
     * @param  DataResult  $empty
     * @return DataResult
     */
    private function groups(Builder $query, array $plan, array $ds, array $empty): array
    {
        $measure = $ds['measures'][$plan['measure']];
        $measureSql = $measure['sql'] ?? 'COUNT(*)';
        $total = $this->scalar(clone $query, $measureSql);

        $byMonth = $plan['group_by'][0] === 'month';
        foreach (array_slice(self::GROUP_ALIASES, 0, count($plan['group_by'])) as $i => $alias) {
            $dimension = $plan['group_by'][$i];
            $sql = $dimension === 'month' ? DataCatalog::monthSql($this->dateColumn($plan)) : ($ds['dimensions'][$dimension]['sql'] ?? 'NULL');
            $query->selectRaw($sql.' as '.$alias)->groupBy(DB::raw($sql));
        }
        $query->selectRaw($measureSql.' as v');
        if (isset($measure['having'])) {
            $query->havingRaw($measure['having']);
        }

        $rows = $query->get()->filter(fn (object $r) => $r->v !== null);
        // A trend reads left to right in time; everything else is a ranking.
        $rows = match (true) {
            $byMonth => $rows->sortBy(fn (object $r) => (string) $r->d0)->values(),
            $plan['sort'] === 'asc' => $rows->sortBy(fn (object $r) => (float) $r->v)->values(),
            default => $rows->sortByDesc(fn (object $r) => (float) $r->v)->values(),
        };
        $shown = $byMonth ? $rows->take(-DataPlan::MAX_LIMIT)->values() : $rows->take($plan['limit']);

        return [
            'total' => $total,
            'rows' => array_values($shown->map(function (object $r) use ($plan, $measure) {
                $raw = [];
                foreach (array_keys($plan['group_by']) as $i) {
                    $raw[] = trim((string) $r->{'d'.$i});
                }

                return [
                    'label' => implode(' / ', array_map(fn (string $v, string $dim) => DataLabels::value($plan['dataset'], $dim, $v), $raw, $plan['group_by'])),
                    'value' => round((float) $r->v, 2),
                    'text' => DataLabels::number((float) $r->v, $measure['unit']),
                    'raw' => $raw,
                ];
            })->all()),
            'more' => $rows->count() - $shown->count(),
        ] + $empty;
    }

    /**
     * Count per value of a JSON array column (one trial may use several machines, so the parts can add up to
     * more than the total).
     *
     * @param  Plan  $plan
     * @param  DataResult  $empty
     * @return DataResult
     */
    private function jsonGroups(Builder $query, array $plan, string $column, array $empty): array
    {
        $counts = [];
        $total = 0;
        foreach ($query->pluck($column) as $json) {
            $total++;
            $values = json_decode((string) $json, true);
            foreach (array_unique(array_filter((array) (is_array($values) ? $values : []), 'is_string')) as $value) {
                $counts[$value] = ($counts[$value] ?? 0) + 1;
            }
        }
        $plan['sort'] === 'asc' ? asort($counts) : arsort($counts);

        $rows = [];
        foreach (array_slice($counts, 0, $plan['limit'], true) as $value => $count) {
            $rows[] = ['label' => (string) $value, 'value' => (float) $count, 'text' => DataLabels::number($count, 'count'), 'raw' => [(string) $value]];
        }

        return ['total' => (float) $total, 'rows' => $rows, 'more' => count($counts) - count($rows)] + $empty;
    }

    /**
     * @param  Plan  $plan
     * @param  Dataset  $ds
     * @param  DataResult  $empty
     * @return DataResult
     */
    private function listing(Builder $query, array $plan, array $ds, array $empty): array
    {
        $total = (clone $query)->count();
        foreach ($ds['list'] as $alias => $column) {
            $query->selectRaw($column.' as c_'.$alias);
        }

        $rows = $query->orderByDesc($this->dateColumn($plan))->limit($plan['limit'])->get()->map(function (object $r) use ($plan) {
            $parts = [];
            foreach (['code', 'product', 'customer', 'parameter', 'department', 'risk'] as $key) {
                $value = trim((string) ($r->{'c_'.$key} ?? ''));
                if ($value !== '') {
                    $parts[] = $value;
                }
            }
            $remark = trim((string) ($r->c_remark ?? ''));
            $status = $plan['dataset'] === 'reviews' ? 'review_status' : 'status';

            return [
                'label' => implode(' · ', $parts).($remark === '' ? '' : ' ('.mb_substr($remark, 0, 80).')'),
                'value' => 0.0,
                'text' => isset($r->c_status) ? DataLabels::value($plan['dataset'], $status, $r->c_status) : '',
                'raw' => [],
            ] + (isset($r->c_id) ? ['trial_id' => (int) $r->c_id, 'trial_code' => (string) $r->c_code] : []);
        })->all();

        return ['total' => (float) $total, 'rows' => array_values($rows), 'more' => max(0, $total - count($rows))] + $empty;
    }
}
