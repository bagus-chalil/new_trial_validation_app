<?php

namespace App\Services\Ai\Bot\Data;

use App\Services\Ai\PeopleMask;

/**
 * Words a table scan for the chat widget, and writes the lines the AI reads to answer the question
 * (Vision Service kind `table_answer`). The rows stay visible next to the AI's sentence, so it can be checked.
 *
 * @phpstan-import-type ScanResult from TableScanner
 * @phpstan-import-type Pick from TableScanner
 */
class TableAnswer
{
    private const SHOWN = 8;

    /** Room the Vision Service allows for all lines together, and for one line (insights.py). */
    private const MAX_FACTS_CHARS = 7400;

    private const MAX_LINE = 560;

    private const MAX_LINES = 28;

    public function __construct(private readonly TableCatalog $catalog) {}

    /** @param  Pick  $pick */
    public static function describe(array $pick): string
    {
        $tables = implode(', ', array_map(fn (string $t) => (string) __('table_scan.tables.'.$t), $pick['tables']));

        return $pick['keywords'] === [] ? $tables : $tables.' · '.__('table_scan.words', ['words' => implode(', ', $pick['keywords'])]);
    }

    /**
     * @param  ScanResult  $result
     * @return array{text: string, facts: string, trials: list<array{id: int, trial_code: string}>, suggestions: list<string>, table: array<string, mixed>|null}
     */
    public function compose(string $question, array $result): array
    {
        if ($result['rows'] === []) {
            $text = $result['state'] === 'denied' ? __('data_query.denied')
                : __('table_scan.none', ['what' => self::describe($result)]);

            return ['text' => $text, 'facts' => '', 'trials' => [], 'suggestions' => [], 'table' => null];
        }

        $total = array_sum($result['totals']);
        $text = __($result['partial'] ? 'table_scan.found_partial' : 'table_scan.found', ['total' => DataLabels::number((float) $total, 'count')]);
        $several = count($result['totals']) > 1;
        $rows = [];
        foreach (array_slice($result['rows'], 0, self::SHOWN) as $row) {
            $cells = array_map(fn (array $c) => ['label' => (string) __('table_scan.cols.'.$c['column']), 'value' => $c['value']], $row['cells']);
            $rows[] = [
                'label' => implode(' · ', array_column(array_slice($cells, 0, 3), 'value')),
                'text' => '', 'share' => null, 'ask' => null,
                'trial_id' => $row['trial_id'],
                'source' => $several ? (string) __('table_scan.tables.'.$row['table']) : null,
                'details' => $cells,
            ];
        }

        return [
            'text' => $text,
            'facts' => $this->facts($question, $result),
            'trials' => [],
            'suggestions' => [],
            'table' => [
                'title' => self::describe(['tables' => array_slice($result['tables'], 0, 4), 'keywords' => $result['keywords']]),
                'kind' => 'list',
                'rows' => $rows,
                'more' => $total - count($rows),
            ],
        ];
    }

    /**
     * Question, counts, then one line per row; people masked and cut to what the Vision Service accepts.
     *
     * @param  ScanResult  $result
     */
    private function facts(string $question, array $result): string
    {
        $lines = ['Pertanyaan: '.mb_substr(preg_replace('/\s+/u', ' ', $question) ?? $question, 0, 500)];
        $counts = [];
        foreach ($result['totals'] as $table => $total) {
            $counts[] = __('table_scan.tables.'.$table, [], 'id').' = '.$total;
        }
        $lines[] = mb_substr('Jumlah baris cocok: '.implode('; ', $counts).($result['partial'] ? ' (hanya sebagian kata kunci yang cocok)' : ''), 0, self::MAX_LINE);

        foreach ($result['rows'] as $row) {
            $cells = array_map(fn (array $c) => __('table_scan.cols.'.$c['column'], [], 'id').': '.$c['value'], $row['cells']);
            $lines[] = mb_substr(__('table_scan.tables.'.$row['table'], [], 'id').' | '.implode(' | ', $cells), 0, self::MAX_LINE);
        }

        $text = '';
        foreach (array_slice($lines, 0, self::MAX_LINES) as $line) {
            if (mb_strlen($text) + mb_strlen($line) > self::MAX_FACTS_CHARS) {
                break;
            }
            $text .= $line."\n";
        }

        return PeopleMask::apply(rtrim($text));
    }

    /**
     * The pages where the found rows live.
     *
     * @param  ScanResult  $result
     * @return list<array{type: 'link', label: string, href: string}>
     */
    public function followUps(array $result): array
    {
        $out = [];
        foreach (array_keys($result['totals']) as $table) {
            $route = $this->catalog->sources()[$table]['link'] ?? null;
            if ($route !== null && ! isset($out[$route]) && count($out) < 3) {
                $out[$route] = ['type' => 'link', 'label' => (string) __('data_query.open_page', ['page' => __('table_scan.tables.'.$table)]), 'href' => route($route, [], false)];
            }
        }

        return array_values($out);
    }
}
