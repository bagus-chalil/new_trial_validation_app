<?php

namespace App\Services\Ai\Bot\Data;

/**
 * Re-checks a query plan against the catalog, whoever made it (the AI, a remembered question, a chip).
 * Anything not on the list makes the whole plan invalid: a half-understood question must not be answered
 * as if it were a different one.
 *
 * @phpstan-type Plan array{dataset: string, measure: string, group_by: list<string>, filters: array<string, string>, period: string, sort: 'asc'|'desc', limit: int}
 */
class DataPlan
{
    public const MAX_LIMIT = 15;

    public function __construct(private readonly DataCatalog $catalog) {}

    /**
     * @param  array<string, mixed>  $raw
     * @return Plan|null
     */
    public function clean(array $raw): ?array
    {
        $dataset = $raw['dataset'] ?? null;
        $measure = $raw['measure'] ?? null;
        if (! is_string($dataset) || ! is_string($measure) || ! empty($raw['dropped'])) {
            return null;
        }

        $ds = $this->catalog->datasets()[$dataset] ?? null;
        if ($ds === null || ($measure !== 'list' && ! isset($ds['measures'][$measure]))) {
            return null;
        }

        $groupBy = array_values(array_unique(array_filter((array) ($raw['group_by'] ?? []), 'is_string')));
        if (count($groupBy) > 2 || array_diff($groupBy, array_keys($ds['dimensions'])) !== []) {
            return null;
        }
        if ($measure === 'list') {
            $groupBy = [];
        }
        // Columns holding several values (machines, scopes) are counted one by one, so only alone and only as a count.
        $json = array_filter($groupBy, fn (string $g) => isset($ds['dimensions'][$g]['json']));
        if ($json !== [] && (count($groupBy) > 1 || $measure !== 'count')) {
            return null;
        }

        $allowed = $this->catalog->filters($dataset);
        $filters = [];
        foreach ((array) ($raw['filters'] ?? []) as $key => $value) {
            if (! isset($allowed[$key]) || ! is_scalar($value) || trim((string) $value) === '') {
                return null;
            }
            $value = mb_substr(trim((string) $value), 0, 80);
            if (! empty($allowed[$key]['values'])) {
                $match = array_values(array_filter($allowed[$key]['values'], fn (string $v) => mb_strtolower($v) === mb_strtolower($value)));
                if ($match === []) {
                    return null;
                }
                $value = $match[0];
            }
            $filters[(string) $key] = $value;
        }
        ksort($filters);

        $period = $raw['period'] ?? 'all';
        if (! DataPeriod::valid($period)) {
            return null;
        }

        return [
            'dataset' => $dataset,
            'measure' => $measure,
            'group_by' => $groupBy,
            'filters' => $filters,
            'period' => $period,
            'sort' => ($raw['sort'] ?? 'desc') === 'asc' ? 'asc' : 'desc',
            'limit' => is_numeric($raw['limit'] ?? null) ? min(self::MAX_LIMIT, max(1, (int) $raw['limit'])) : 10,
        ];
    }

    /**
     * The plan in plain words ("Jumlah trial per Jenis kemasan · Status: Approved · Bulan ini"), so the
     * reader can always see how the question was understood.
     *
     * @param  Plan  $plan
     */
    public static function describe(array $plan): string
    {
        $title = $plan['measure'] === 'list'
            ? __('data_query.list_of', ['dataset' => __('data_query.datasets.'.$plan['dataset'])])
            : __('data_query.measures.'.$plan['dataset'].'.'.$plan['measure']);

        if ($plan['group_by'] !== []) {
            $title .= ' '.__('data_query.per', ['dims' => implode(' + ', array_map(fn (string $d) => __('data_query.dims.'.$d), $plan['group_by']))]);
        }

        $parts = [$title];
        foreach ($plan['filters'] as $key => $value) {
            if ($key === 'date_basis') {
                continue;
            }
            $parts[] = in_array($value, ['yes', 'no'], true)
                ? __('data_query.flags.'.$key.'_'.$value)
                : __('data_query.dims.'.$key).': '.DataLabels::value($plan['dataset'], $key, $value);
        }
        if ($plan['period'] !== 'all') {
            $basis = $plan['filters']['date_basis'] ?? null;
            $parts[] = DataPeriod::label($plan['period']).($basis === null ? '' : ' ('.__('data_query.date_basis.'.$basis).')');
        }

        return implode(' · ', $parts);
    }
}
