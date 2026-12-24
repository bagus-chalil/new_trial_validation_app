<?php

namespace App\Services\Ai\Bot\Data;

use App\Services\Ai\Bot\BotMemory;
use Illuminate\Support\Facades\Cache;

/**
 * Words and shapes a data result for the chat widget: a one-line answer, a small bar list / table, and
 * clickable next questions. Clickable questions carry their plan in the server cache, so they are answered
 * at once and without the AI.
 *
 * @phpstan-import-type Plan from DataPlan
 * @phpstan-import-type DataResult from DataQueryRunner
 *
 * @phpstan-type Table array{title: string, kind: 'bars'|'list', rows: list<array{label: string, text: string, share: int|null, ask: string|null, trial_id: int|null}>, more: int}
 */
class DataAnswer
{
    private const TTL = 1800;

    public function __construct(private readonly DataCatalog $catalog, private readonly DataPlan $plans) {}

    /**
     * The plan behind a clickable question the bot offered earlier, or null for typed questions.
     *
     * @return array<string, mixed>|null
     */
    public static function offered(string $question): ?array
    {
        $plan = Cache::get(self::cacheKey($question));

        return is_array($plan) ? $plan : null;
    }

    private static function cacheKey(string $question): string
    {
        return 'bot-plan:'.sha1(BotMemory::key($question));
    }

    /** @param  Plan  $plan */
    private function offer(array $plan): string
    {
        $question = DataPlan::describe($plan);
        Cache::put(self::cacheKey($question), $plan, self::TTL);

        return $question;
    }

    /**
     * @param  DataResult  $result
     * @return array{text: string, facts: string, trials: list<array{id: int, trial_code: string}>, suggestions: list<string>, table: Table|null}
     */
    public function compose(array $result): array
    {
        $plan = $result['plan'];
        $title = DataPlan::describe($plan);

        if ($result['state'] !== 'ok') {
            return $this->plain(__('data_query.'.$result['state']));
        }

        $total = $result['total'];
        if ($plan['measure'] === 'list') {
            if ($result['rows'] === []) {
                return $this->plain(__('data_query.none', ['title' => $title]));
            }
            $text = __($result['more'] > 0 ? 'data_query.list_some' : 'data_query.list_all', [
                'total' => DataLabels::number((float) $total, 'count'),
                'shown' => count($result['rows']),
            ]);
        } elseif ($plan['group_by'] === []) {
            // An average without a single row behind it is "no data", not zero.
            if ($total === null) {
                return $this->plain(__('data_query.none', ['title' => $title]));
            }
            $text = $title.': '.DataLabels::number($total, $result['unit']).'.';
        } else {
            if ($result['rows'] === []) {
                return $this->plain(__('data_query.none', ['title' => $title]));
            }
            $text = $this->groupHeadline($result);
        }

        $table = $result['rows'] === [] ? null : [
            'title' => $title,
            'kind' => $plan['measure'] === 'list' ? 'list' : 'bars',
            'rows' => $this->rows($result),
            'more' => $result['more'],
        ];

        $facts = str_starts_with($text, $title) ? [$text] : [$title.'.', $text];
        foreach ($result['rows'] as $row) {
            $facts[] = '- '.$row['label'].($row['text'] === '' ? '' : ': '.$row['text']);
        }
        if ($result['more'] > 0) {
            $facts[] = __('data_query.more', ['n' => $result['more']]);
        }

        return ['text' => $text, 'facts' => implode("\n", $facts), 'trials' => [], 'suggestions' => [], 'table' => $table];
    }

    /** @param  DataResult  $result */
    private function groupHeadline(array $result): string
    {
        $plan = $result['plan'];
        $rows = $result['rows'];
        $byMonth = $plan['group_by'][0] === 'month';
        $extreme = $byMonth ? collect($rows)->sortByDesc('value')->first() : $rows[0];

        $key = $byMonth || $plan['sort'] === 'desc' ? 'data_query.highest' : 'data_query.lowest';
        $text = __($key, ['label' => $extreme['label'], 'value' => $extreme['text']]);

        // Only a count has a meaningful whole; averages and rates do not add up.
        return $result['unit'] === 'count' && $result['total'] !== null
            ? $text.' '.__('data_query.total', ['total' => DataLabels::number($result['total'], 'count')])
            : $text;
    }

    /**
     * @param  DataResult  $result
     * @return list<array{label: string, text: string, share: int|null, ask: string|null, trial_id: int|null}>
     */
    private function rows(array $result): array
    {
        $max = max([0.0, ...array_column($result['rows'], 'value')]);

        return array_map(fn (array $row) => [
            'label' => $row['label'],
            'text' => $row['text'],
            'share' => $result['plan']['measure'] === 'list' ? null : ($max > 0 ? (int) round(100 * $row['value'] / $max) : 0),
            'ask' => $this->drillDown($result['plan'], $row['raw']),
            'trial_id' => $row['trial_id'] ?? null,
        ], $result['rows']);
    }

    /**
     * "Show me these": the list behind one bar, when every grouped value can also be filtered on.
     *
     * @param  Plan  $plan
     * @param  list<string>  $raw
     */
    private function drillDown(array $plan, array $raw): ?string
    {
        if ($plan['measure'] === 'list' || $raw === []) {
            return null;
        }

        $filters = $this->catalog->filters($plan['dataset']);
        $next = ['measure' => 'list', 'group_by' => [], 'limit' => 10, 'sort' => 'desc'] + $plan;
        if (str_starts_with($plan['measure'], 'not_ok')) {
            $next['filters']['decision'] = 'NOT OK';
        }
        foreach ($plan['group_by'] as $i => $dimension) {
            $value = $raw[$i] ?? '';
            if ($dimension === 'month' && $value !== '') {
                $next['period'] = 'month:'.$value;
            } elseif ($value !== '' && isset($filters[$dimension])) {
                $next['filters'][$dimension] = $value;
            } else {
                return null;
            }
        }

        $clean = $this->plans->clean($next);

        return $clean === null ? null : $this->offer($clean);
    }

    /**
     * Next questions that keep the subject and change one thing: another period, a breakdown, a trend.
     *
     * @param  Plan  $plan
     * @return list<array{type: 'ask', label: string, question: string}|array{type: 'link', label: string, href: string}>
     */
    public function followUps(array $plan): array
    {
        $ds = $this->catalog->datasets()[$plan['dataset']];
        $out = [];

        foreach (['this_month', 'last_month', 'this_year'] as $period) {
            if ($plan['period'] !== $period && count($out) < 2) {
                $out[] = $this->chip(DataPeriod::label($period), ['period' => $period] + $plan);
            }
        }

        $countPlan = ['measure' => $plan['measure'] === 'list' ? array_key_first($ds['measures']) : $plan['measure'], 'sort' => 'desc', 'limit' => 10] + $plan;
        $breakdown = collect(array_keys($ds['dimensions']))->first(fn (string $d) => $d !== 'month' && ! in_array($d, $plan['group_by'], true) && ! isset($plan['filters'][$d]));
        if ($breakdown !== null) {
            $out[] = $this->chip(__('data_query.per', ['dims' => __('data_query.dims.'.$breakdown)]), ['group_by' => [$breakdown]] + $countPlan);
        }
        if (! in_array('month', $plan['group_by'], true)) {
            $out[] = $this->chip(__('data_query.trend'), ['group_by' => ['month'], 'period' => 'all'] + $countPlan);
        }
        if ($ds['link'] !== null) {
            $out[] = ['type' => 'link', 'label' => __('data_query.open_page', ['page' => __('data_query.datasets.'.$plan['dataset'])]), 'href' => route($ds['link'], [], false)];
        }

        return array_values(array_filter($out));
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{type: 'ask', label: string, question: string}|null
     */
    private function chip(string $label, array $raw): ?array
    {
        $plan = $this->plans->clean($raw);

        return $plan === null ? null : ['type' => 'ask', 'label' => mb_strtoupper(mb_substr($label, 0, 1)).mb_substr($label, 1), 'question' => $this->offer($plan)];
    }

    /** @return array{text: string, facts: string, trials: list<array{id: int, trial_code: string}>, suggestions: list<string>, table: null} */
    private function plain(string $text): array
    {
        return ['text' => $text, 'facts' => $text, 'trials' => [], 'suggestions' => [], 'table' => null];
    }
}
