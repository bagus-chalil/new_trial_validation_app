<?php

namespace App\Services\Validation;

use App\Models\User;

/**
 * "Quality Overview": one screen over the whole lifecycle (PIE -> Trial -> IM -> IPC) plus the
 * feedback loop. Everything is derived from FgReadiness (so it respects the same visibility rules,
 * never throws when IPC is unreachable) and from simple counting rules. Nothing is stored and no
 * AI is involved in the numbers; the AI panel only rewrites the facts() sentences.
 */
class QualityOverview
{
    /** key => [severity, matcher]. Order = display order inside the same severity. */
    private const RULES = [
        'ipc_fail' => 'high',
        'ipc_without_im' => 'high',
        'loop_open' => 'medium',
        'trial_stuck' => 'medium',
        'ready_for_im' => 'medium',
        'ready_for_ipc' => 'low',
    ];

    private const ITEM_LIMIT = 5;

    public function __construct(private readonly FgReadiness $readiness) {}

    /**
     * @return array{
     *   cards: array<string, int>,
     *   extra: array<string, int>,
     *   lowRisk: array{total: int, no_trial: int, avoided: int},
     *   stages: array<string, list<array{state: string, count: int}>>,
     *   attention: list<array{key: string, severity: string, count: int, items: list<array{fg_code: string, name: string}>}>,
     *   health: array{score: int, flow: list<array{key: string, percent: int}>},
     *   ipcAvailable: bool,
     *   watch: array{baseline: bool, total: int, items: list<array{trial_id: int, trial_code: string, stage: string, department: ?string, waited_hours: int, typical_hours: float, slow_hours: float}>}
     * }
     */
    public function build(User $user): array
    {
        $built = $this->readiness->build($user, []);
        $rows = $built['rows'];

        $stages = [];
        foreach (['pie' => FgReadiness::PIE, 'trial' => FgReadiness::TRIAL, 'im' => FgReadiness::IM, 'ipc' => FgReadiness::IPC] as $key => $states) {
            $counts = array_fill_keys($states, 0);
            foreach ($rows as $row) {
                $counts[$row[$key]['state']] = ($counts[$row[$key]['state']] ?? 0) + 1;
            }
            $stages[$key] = array_map(
                fn (string $state, int $count) => ['state' => $state, 'count' => $count],
                array_keys($counts),
                $counts,
            );
        }

        $attention = $this->attention($rows);

        $extra = [
            'loops_open' => array_sum(array_column($rows, 'loops_open')),
            'ipc_fail' => array_sum(array_map(fn ($r) => $r['ipc']['fail'], $rows)),
            'ipc_review' => array_sum(array_map(fn ($r) => $r['ipc']['review'], $rows)),
            'needs_attention' => array_sum(array_column(array_filter($attention, fn ($a) => $a['severity'] !== 'low'), 'count')),
        ];

        return [
            'cards' => $built['cards'],
            'extra' => $extra,
            'lowRisk' => $built['lowRisk'],
            'stages' => $stages,
            'attention' => $attention,
            'health' => $this->health($rows),
            'ipcAvailable' => $built['ipcAvailable'],
            // Advisory only: trials waiting longer than the learned P90 for their stage (no notification is sent).
            'watch' => app(ProcessWatch::class)->build($user),
        ];
    }

    /**
     * Plain-language sentences for the AI panel. One statement each, no names of people.
     *
     * @param  array<string, mixed>  $overview  result of build()
     * @return list<string>
     */
    public function facts(array $overview): array
    {
        $c = $overview['cards'];
        $x = $overview['extra'];
        $facts = [
            __('overview.facts.tracked', ['count' => $c['tracked']]),
            __('overview.facts.stages', [
                'trial' => $c['trial_in_review'],
                'im' => $c['im_effective'],
                'ipc' => $c['ipc_active'],
            ]),
            __('overview.facts.health', ['score' => $overview['health']['score']]),
        ];

        if (! $overview['ipcAvailable']) {
            $facts[] = __('overview.facts.ipc_unavailable');
        }
        if ($x['loops_open'] > 0) {
            $facts[] = __('overview.facts.loops', ['count' => $x['loops_open']]);
        }
        if ($x['ipc_fail'] + $x['ipc_review'] > 0) {
            $facts[] = __('overview.facts.ipc_outcomes', ['fail' => $x['ipc_fail'], 'review' => $x['ipc_review']]);
        }

        foreach ($overview['attention'] as $a) {
            $codes = implode(', ', array_column($a['items'], 'fg_code'));
            $facts[] = __('overview.facts.attention', [
                'label' => __('overview.attention.'.$a['key'].'.title'),
                'count' => $a['count'],
                'codes' => $codes,
            ]);
        }

        if ($overview['attention'] === []) {
            $facts[] = __('overview.facts.no_attention');
        }

        $watch = $overview['watch'] ?? null;
        if (is_array($watch) && ($watch['total'] ?? 0) > 0) {
            $facts[] = __('overview.facts.watch', [
                'count' => $watch['total'],
                'codes' => implode(', ', array_column(array_slice($watch['items'], 0, 5), 'trial_code')),
            ]);
        }

        return $facts;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{key: string, severity: string, count: int, items: list<array{fg_code: string, name: string}>}>
     */
    private function attention(array $rows): array
    {
        $buckets = array_fill_keys(array_keys(self::RULES), []);

        foreach ($rows as $r) {
            $trial = $r['trial']['state'];
            $im = $r['im']['state'];
            $ipc = $r['ipc'];

            if ($ipc['fail'] > 0) {
                $buckets['ipc_fail'][] = $r;
            }
            // Running in IPC while no IM is effective: the run has nothing official to pin.
            if ($ipc['state'] === 'active' && $im !== 'effective') {
                $buckets['ipc_without_im'][] = $r;
            }
            if ($r['loops_open'] > 0) {
                $buckets['loop_open'][] = $r;
            }
            if (in_array($trial, ['revision', 'rejected', 'fail'], true)) {
                $buckets['trial_stuck'][] = $r;
            }
            if (in_array($trial, ['pass', 'pass_client'], true) && in_array($im, ['not_issued', 'draft'], true)) {
                $buckets['ready_for_im'][] = $r;
            }
            if ($im === 'effective' && $ipc['state'] === 'not_started') {
                $buckets['ready_for_ipc'][] = $r;
            }
        }

        $out = [];
        foreach (self::RULES as $key => $severity) {
            if ($buckets[$key] === []) {
                continue;
            }
            $out[] = [
                'key' => $key,
                'severity' => $severity,
                'count' => count($buckets[$key]),
                'items' => array_map(
                    fn ($r) => ['fg_code' => (string) $r['fg_code'], 'name' => (string) $r['name']],
                    array_slice($buckets[$key], 0, self::ITEM_LIMIT),
                ),
            ];
        }

        return $out;
    }

    /**
     * Simple, explainable "flow health": share of tracked FG that reached each gate, and the
     * average of those shares. It is a reading aid, not a KPI of record.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{score: int, flow: list<array{key: string, percent: int}>}
     */
    private function health(array $rows): array
    {
        $total = count($rows);
        if ($total === 0) {
            return ['score' => 0, 'flow' => []];
        }

        $share = fn (callable $test): int => (int) round(100 * count(array_filter($rows, $test)) / $total);

        $flow = [
            ['key' => 'pie', 'percent' => $share(fn ($r) => $r['pie']['state'] === 'ready')],
            ['key' => 'trial', 'percent' => $share(fn ($r) => in_array($r['trial']['state'], ['pass', 'pass_client'], true))],
            ['key' => 'im', 'percent' => $share(fn ($r) => $r['im']['state'] === 'effective')],
            ['key' => 'ipc', 'percent' => $share(fn ($r) => in_array($r['ipc']['state'], ['active', 'complete'], true))],
        ];

        return ['score' => (int) round(array_sum(array_column($flow, 'percent')) / count($flow)), 'flow' => $flow];
    }
}
