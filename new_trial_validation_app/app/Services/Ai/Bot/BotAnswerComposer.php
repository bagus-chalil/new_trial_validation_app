<?php

namespace App\Services\Ai\Bot;

use App\Services\Pdf\ExportFormat;
use App\Services\Validation\QualityOverview;
use Illuminate\Support\Arr;

/**
 * Turns the plain data returned by TrialBotTools into a sentence in the
 * current app locale, using the lang/*\/ai.php templates. Pure: no database,
 * no policies — whatever it is handed has already been scoped by the tools.
 *
 * Result: `text` (multi-line answer), `trials` (trial ids/codes mentioned, so
 * the chat widget can link each to its Report Summary page) and `suggestions`
 * (example questions, only for unknown intents).
 *
 * @phpstan-type BotAnswer array{text:string, trials:array<int, array{id:int, trial_code:string}>, suggestions:array<int, string>}
 */
class BotAnswerComposer
{
    /**
     * @param  array<string, mixed>|null  $data  the tool result for the intent (null = nothing found)
     * @param  array<string, mixed>  $params  the recognizer params (used to word "not found" answers)
     * @return BotAnswer
     */
    public function compose(string $intent, ?array $data = null, array $params = []): array
    {
        return match ($intent) {
            IntentRecognizer::INTENT_MY_QUEUE => $this->myQueue($data ?? []),
            IntentRecognizer::INTENT_TRIALS_BY_STATUS => $this->trialsByStatus($data ?? []),
            IntentRecognizer::INTENT_TRIAL_STATUS => $this->trialStatus($data, $params),
            IntentRecognizer::INTENT_STUCK_TRIALS => $this->stuckTrials($data ?? []),
            IntentRecognizer::INTENT_NOT_OK_HOTSPOTS => $this->notOkHotspots($data ?? []),
            IntentRecognizer::INTENT_WEIGHING_NORM => $this->weighingNorm($data, $params),
            IntentRecognizer::INTENT_HELP => $this->help(),
            IntentRecognizer::INTENT_SUMMARY => $this->summary($data ?? []),
            IntentRecognizer::INTENT_MY_TRIALS => $this->myTrials($data ?? []),
            IntentRecognizer::INTENT_LATEST_TRIALS => $this->latestTrials($data ?? []),
            IntentRecognizer::INTENT_SEARCH_TRIALS => $this->searchTrials($data ?? [], $params),
            IntentRecognizer::INTENT_TRIAL_NOT_OK => $this->trialNotOk($data, $params),
            IntentRecognizer::INTENT_TRIAL_REVIEWS => $this->trialReviews($data, $params),
            IntentRecognizer::INTENT_STEP_DURATION => $this->stepDuration($data ?? []),
            IntentRecognizer::INTENT_QUALITY_OVERVIEW => $this->qualityOverview($data ?? []),
            IntentRecognizer::INTENT_IPC_WITHOUT_IM => $this->ipcWithoutIm($data ?? []),
            IntentRecognizer::INTENT_FG_READINESS => $this->fgReadiness($data ?? [], $params),
            IntentRecognizer::INTENT_PROCESS_WATCH => $this->processWatch($data ?? []),
            IntentRecognizer::INTENT_IM_NOT_EFFECTIVE => $this->imNotEffective($data ?? []),
            IntentRecognizer::INTENT_JOURNEY_STATUS => $this->journeyStatus($data, $params),
            IntentRecognizer::INTENT_SMALLTALK => $this->smalltalk($params),
            default => $this->unknown($params),
        };
    }

    /**
     * Greeting / test / thanks / bye / ack: a warm one-liner (one of a few variants so it does not sound
     * canned). Greeting and test also get a few starter questions; thanks and bye stay clean.
     *
     * @param  array<string, mixed>  $params
     * @return BotAnswer
     */
    private function smalltalk(array $params): array
    {
        $kind = is_string($params['kind'] ?? null) ? $params['kind'] : 'greeting';
        $variants = trans('ai.answers.smalltalk.'.$kind);
        $text = is_array($variants) && $variants !== [] ? (string) Arr::random($variants) : (string) __('ai.answers.help.text');

        if (! in_array($kind, ['greeting', 'test'], true)) {
            return $this->result($text);
        }

        return $this->withExamples($text, array_map(
            fn (string $intent) => __('ai.examples.'.$intent),
            [IntentRecognizer::INTENT_MY_QUEUE, IntentRecognizer::INTENT_SUMMARY, IntentRecognizer::INTENT_STUCK_TRIALS, IntentRecognizer::INTENT_PROCESS_WATCH],
        ));
    }

    /**
     * @param  array<string, mixed>  $d
     * @return BotAnswer
     */
    private function qualityOverview(array $d): array
    {
        if (! empty($d['denied'])) {
            return $this->result(__('ai.answers.quality_overview.denied'));
        }
        if (empty($d['cards'])) {
            return $this->result(__('ai.answers.quality_overview.unavailable'));
        }

        // Same plain sentences the Quality Overview AI panel is fed, so the two never disagree.
        $facts = app(QualityOverview::class)->facts($d);

        return $this->result(implode("\n", [__('ai.answers.quality_overview.intro'), ...array_map(fn (string $f) => '- '.$f, $facts)]));
    }

    /**
     * @param  array<string, mixed>  $d
     * @return BotAnswer
     */
    private function ipcWithoutIm(array $d): array
    {
        if (! empty($d['denied'])) {
            return $this->result(__('ai.answers.quality_overview.denied'));
        }

        $count = (int) ($d['count'] ?? 0);
        if ($count === 0) {
            return $this->result(__('ai.answers.ipc_without_im.none'));
        }

        $lines = [__('ai.answers.ipc_without_im.found', ['count' => $count])];
        foreach ((array) ($d['items'] ?? []) as $item) {
            $lines[] = '- '.$item['fg_code'].($item['name'] !== '' ? ' ('.$item['name'].')' : '');
        }
        if ($count > count((array) ($d['items'] ?? []))) {
            $lines[] = __('ai.answers.ipc_without_im.more', ['count' => $count - count((array) $d['items'])]);
        }

        return $this->result(implode("\n", $lines));
    }

    /**
     * @param  array<string, mixed>  $d
     * @return BotAnswer
     */
    private function processWatch(array $d): array
    {
        if (empty($d['baseline'])) {
            return $this->result(__('ai.answers.process_watch.no_baseline'));
        }

        $total = (int) ($d['total'] ?? 0);
        $stalled = (int) ($d['stalled_total'] ?? 0);
        if ($total === 0 && $stalled === 0) {
            return $this->result(__('ai.answers.process_watch.none'));
        }

        $lines = [];
        if ($total > 0) {
            $items = (array) ($d['items'] ?? []);
            $lines[] = __('ai.answers.process_watch.found', ['count' => $total]);
            foreach ($items as $i) {
                $lines[] = '- '.__('ai.answers.process_watch.line', [
                    'code' => $i['trial_code'],
                    'stage' => $i['stage'] === 'review'
                        ? __('ai.answers.process_watch.review', ['department' => (string) $i['department']])
                        : __('ai.answers.process_watch.approval'),
                    'hours' => $i['waited_hours'],
                    'slow' => (int) round((float) $i['slow_hours']),
                ]);
            }
            if ($total > count($items)) {
                $lines[] = __('ai.answers.process_watch.more', ['count' => $total - count($items)]);
            }
        } else {
            $lines[] = __('ai.answers.process_watch.none_recent');
        }
        if ($stalled > 0) {
            $lines[] = __('ai.answers.process_watch.stalled', ['count' => $stalled]);
        }

        return $this->result(implode("\n", $lines));
    }

    /**
     * @param  array<string, mixed>  $d
     * @param  array<string, mixed>  $params
     * @return BotAnswer
     */
    private function fgReadiness(array $d, array $params): array
    {
        if (! empty($d['denied'])) {
            return $this->result(__('ai.answers.quality_overview.denied'));
        }

        $row = $d['row'] ?? null;
        if (! is_array($row)) {
            return $this->result(__('ai.answers.fg_readiness.not_found', ['code' => (string) ($params['fg_code'] ?? '')]));
        }

        $lines = [__('ai.answers.fg_readiness.found', ['code' => $row['fg_code'], 'name' => $row['name'] !== '' ? ' ('.$row['name'].')' : ''])];
        foreach (['pie', 'trial', 'im', 'ipc'] as $stage) {
            $lines[] = '- '.__('readiness.columns.'.$stage).': '.__('readiness.state.'.$stage.'.'.$row[$stage]);
        }
        if ((int) $row['ipc_fail'] + (int) $row['ipc_review'] > 0) {
            $lines[] = __('overview.facts.ipc_outcomes', ['fail' => $row['ipc_fail'], 'review' => $row['ipc_review']]);
        }
        if ((int) $row['loops_open'] > 0) {
            $lines[] = __('overview.facts.loops', ['count' => $row['loops_open']]);
        }
        $lines = [...$lines, ...$this->journeyDetailLines($row)];

        return $this->result(implode("\n", $lines));
    }

    /**
     * The "where is it now" details of a readiness row: Journey numbers, highest risk, trial attempts.
     *
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    private function journeyDetailLines(array $row): array
    {
        $lines = [];
        if (! empty($row['journeys'])) {
            $lines[] = __('ai.answers.fg_readiness.journeys', ['list' => implode(', ', (array) $row['journeys'])]);
        }
        if (! empty($row['risk'])) {
            $lines[] = __('ai.answers.fg_readiness.risk', ['risk' => (string) $row['risk']]);
        }
        if ((int) ($row['attempts'] ?? 0) > 0) {
            $lines[] = __('ai.answers.fg_readiness.trials', ['count' => (int) $row['attempts'], 'code' => (string) ($row['latest_trial'] ?? '-')]);
        }

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $d
     * @return BotAnswer
     */
    private function imNotEffective(array $d): array
    {
        if (! empty($d['denied'])) {
            return $this->result(__('ai.answers.im_not_effective.denied'));
        }

        $count = (int) ($d['count'] ?? 0);
        if ($count === 0) {
            return $this->result(__('ai.answers.im_not_effective.none'));
        }

        $lines = [__('ai.answers.im_not_effective.found', ['count' => $count])];
        foreach ((array) ($d['items'] ?? []) as $item) {
            $lines[] = '- '.$item['fg_code'].($item['name'] !== '' ? ' ('.$item['name'].')' : '').': '.__('readiness.state.im.'.$item['state']);
        }
        if ($count > count((array) ($d['items'] ?? []))) {
            $lines[] = __('ai.answers.im_not_effective.more', ['count' => $count - count((array) $d['items'])]);
        }

        return $this->result(implode("\n", $lines));
    }

    /**
     * @param  array<string, mixed>|null  $d
     * @param  array<string, mixed>  $params
     * @return BotAnswer
     */
    private function journeyStatus(?array $d, array $params): array
    {
        if ($d === null) {
            return $this->result(__('ai.answers.journey_status.not_found', ['no' => (string) ($params['journey_no'] ?? '')]));
        }

        $lines = [__('ai.answers.journey_status.found', ['no' => $d['journey_no'], 'name' => $d['name'] !== '' ? ' ('.$d['name'].')' : ''])];
        $lines[] = '- '.__('ai.answers.journey_status.status').': '.__('journey.case_status.'.$d['status']);
        $lines[] = '- '.__('ai.answers.journey_status.risk').': '.match ($d['risk_state']) {
            'final' => __('ai.answers.journey_status.risk_final', ['risk' => (string) $d['final_risk']]),
            'open' => __('ai.answers.journey_status.risk_open'),
            default => __('ai.answers.journey_status.risk_none'),
        };

        $row = $d['row'] ?? null;
        if (is_array($row)) {
            foreach (['trial', 'im', 'ipc'] as $stage) {
                $lines[] = '- '.__('readiness.columns.'.$stage).': '.__('readiness.state.'.$stage.'.'.$row[$stage]);
            }
            $lines = [...$lines, ...$this->journeyDetailLines($row)];
        } else {
            $lines[] = __('ai.answers.journey_status.no_fg');
        }

        return $this->result(implode("\n", $lines));
    }

    /**
     * @param  array<string, mixed>  $d
     * @return BotAnswer
     */
    private function myQueue(array $d): array
    {
        $lines = [];
        $trials = [];
        foreach (['draft', 'need_revision', 'in_progress', 'pending_reviews', 'pending_approvals'] as $key) {
            $count = (int) ($d[$key] ?? 0);
            if ($count === 0) {
                continue;
            }
            $group = $d['items'][$key] ?? null;
            if ($group === null) {
                $lines[] = '- '.__('ai.answers.my_queue.'.$key, ['count' => $count]);

                continue;
            }

            $shown = count($group['trials']);
            $lines[] = __('ai.answers.my_queue.'.$key, ['count' => $count])
                .($shown < $group['total'] ? ' '.__('ai.answers.my_queue.oldest', ['shown' => $shown]) : '');
            foreach ($group['trials'] as $t) {
                $lines[] = '- '.__('ai.answers.my_queue.item', [
                    'code' => $t['trial_code'],
                    'product' => $t['product_name'],
                    'date' => ExportFormat::date($t['updated_at']),
                ]).($key === 'in_progress' && ! empty($t['pending_with'])
                    ? ' '.__('ai.answers.trial_status.pending_with', ['who' => $t['pending_with']])
                    : '');
                $trials[$t['id']] = $t;
            }
        }

        if ($lines === []) {
            return $this->result(__('ai.answers.my_queue.empty'));
        }

        return $this->result(implode("\n", [__('ai.answers.my_queue.intro'), ...$lines]), array_values($trials));
    }

    /**
     * @param  array<string, mixed>  $d
     * @return BotAnswer
     */
    private function trialsByStatus(array $d): array
    {
        $filter = '';
        if (! empty($d['status'])) {
            $filter .= __('ai.answers.trials_by_status.filter_status', ['status' => ExportFormat::trialStatus($d['status'])]);
        }
        if (! empty($d['product_type'])) {
            $filter .= __('ai.answers.trials_by_status.filter_type', ['type' => $d['product_type']]);
        }

        $total = (int) ($d['total'] ?? 0);
        if ($total === 0) {
            return $this->result(__('ai.answers.trials_by_status.none', ['filter' => $filter]));
        }

        $trials = (array) ($d['trials'] ?? []);
        $lines = [__('ai.answers.trials_by_status.total', ['total' => $total, 'filter' => $filter])];

        if ($trials !== []) {
            $lines[] = __('ai.answers.trials_by_status.latest').(count($trials) < $total
                ? ' '.__('ai.answers.trials_by_status.more', ['shown' => count($trials)])
                : '');
            foreach ($trials as $t) {
                $lines[] = '- '.$t['trial_code'].' ('.$t['product_name'].') - '.ExportFormat::trialStatus($t['progress_status']);
            }
        }

        return $this->result(implode("\n", $lines), $trials);
    }

    /**
     * @param  array<string, mixed>|null  $d
     * @param  array<string, mixed>  $params
     * @return BotAnswer
     */
    private function trialStatus(?array $d, array $params): array
    {
        if ($d === null) {
            return $this->result(__('ai.answers.trial_status.not_found', ['code' => (string) ($params['trial_code'] ?? '')]));
        }

        $lines = [__('ai.answers.trial_status.found', [
            'code' => $d['trial_code'],
            'product' => $d['product_name'],
            'status' => ExportFormat::trialStatus($d['progress_status']),
            'step' => $d['current_step'] ?? '-',
        ])];

        if (! empty($d['pending_with'])) {
            $lines[] = __('ai.answers.trial_status.pending_with', ['who' => $d['pending_with']]);
        }
        if ((int) ($d['revision_no'] ?? 0) > 0) {
            $lines[] = __('ai.answers.trial_status.revision', ['no' => (int) $d['revision_no']]);
        }

        return $this->result(implode("\n", $lines), [$d]);
    }

    /**
     * @param  array<string, mixed>  $d
     * @return BotAnswer
     */
    private function stuckTrials(array $d): array
    {
        $days = (int) ($d['days'] ?? 14);
        $total = (int) ($d['total'] ?? 0);

        if ($total === 0) {
            return $this->result(__('ai.answers.stuck_trials.none', ['days' => $days]));
        }

        $trials = (array) ($d['trials'] ?? []);
        $lines = [__('ai.answers.stuck_trials.total', ['total' => $total, 'days' => $days])];
        foreach ($trials as $t) {
            $lines[] = '- '.__('ai.answers.stuck_trials.item', [
                'code' => $t['trial_code'],
                'product' => $t['product_name'],
                'status' => ExportFormat::trialStatus($t['progress_status']),
                'who' => $t['pending_with'] ?: __('ai.answers.stuck_trials.nobody'),
                'date' => ExportFormat::date($t['updated_at']),
            ]);
        }

        return $this->result(implode("\n", $lines), $trials);
    }

    /**
     * @param  array<string, mixed>  $d
     * @return BotAnswer
     */
    private function notOkHotspots(array $d): array
    {
        $parameters = (array) ($d['parameters'] ?? []);

        if ($parameters === []) {
            return $this->result(__('ai.answers.not_ok_hotspots.none'));
        }

        $lines = [__('ai.answers.not_ok_hotspots.intro')];
        foreach ($parameters as $p) {
            $lines[] = '- '.__('ai.answers.not_ok_hotspots.item', [
                'type' => $p['product_type'],
                'parameter' => $p['parameter_name'],
                'count' => $p['not_ok_trials'],
                'total' => $p['n_trials'],
                'rate' => round(((float) $p['not_ok_rate']) * 100),
            ]);
        }
        $lines[] = __('ai.answers.not_ok_hotspots.scope');

        return $this->result(implode("\n", $lines));
    }

    /**
     * @param  array<string, mixed>|null  $d
     * @param  array<string, mixed>  $params
     * @return BotAnswer
     */
    private function weighingNorm(?array $d, array $params): array
    {
        if ($d === null) {
            $type = $params['product_type'] ?? null;
            $section = $params['section'] ?? null;

            return $type && $section
                ? $this->result(__('ai.answers.weighing_norm.none', ['type' => $type, 'section' => $section]))
                : $this->result(__('ai.answers.weighing_norm.need_type'));
        }

        return $this->result(__('ai.answers.weighing_norm.found', [
            'type' => $d['product_type'],
            'section' => $d['section'],
            'median' => round(((float) $d['median_cv']) * 100, 2),
            'high' => round(((float) $d['high_cv']) * 100, 2),
            'n' => $d['n_trials'],
            'confidence' => __('ai.confidence.'.($d['confidence'] ?? 'rendah')),
        ]));
    }

    /**
     * @param  array<string, mixed>  $d
     * @return BotAnswer
     */
    private function summary(array $d): array
    {
        $total = (int) ($d['total'] ?? 0);
        if ($total === 0) {
            return $this->result(__('ai.answers.summary.none'));
        }

        $lines = [__('ai.answers.summary.intro', [
            'total' => $total,
            'filling' => (int) ($d['total_filling'] ?? 0),
            'mixing' => (int) ($d['total_mixing'] ?? 0),
        ])];
        foreach (['draft' => 'Draft', 'in_review' => 'In Review', 'ready' => 'Ready for Approval', 'approved' => 'Approved', 'need_revision' => 'Need Revision', 'rejected' => 'Rejected'] as $key => $status) {
            if ((int) ($d[$key] ?? 0) > 0) {
                $lines[] = '- '.ExportFormat::trialStatus($status).': '.(int) $d[$key];
            }
        }

        return $this->result(implode("\n", $lines));
    }

    /**
     * @param  array<string, mixed>  $d
     * @return BotAnswer
     */
    private function myTrials(array $d): array
    {
        $filter = $this->filterText($d);
        $total = (int) ($d['total'] ?? 0);
        if ($total === 0) {
            return $this->result(__('ai.answers.my_trials.none', ['filter' => $filter]));
        }

        return $this->listResult(__('ai.answers.my_trials.total', ['total' => $total, 'filter' => $filter]), (array) ($d['trials'] ?? []), $total);
    }

    /**
     * @param  array<string, mixed>  $d
     * @return BotAnswer
     */
    private function latestTrials(array $d): array
    {
        $filter = $this->filterText($d);
        $trials = (array) ($d['trials'] ?? []);
        if ($trials === []) {
            return $this->result(__('ai.answers.latest_trials.none', ['filter' => $filter]));
        }

        return $this->listResult(__('ai.answers.latest_trials.intro', ['count' => count($trials), 'filter' => $filter]), $trials, count($trials));
    }

    /**
     * @param  array<string, mixed>  $d
     * @param  array<string, mixed>  $params
     * @return BotAnswer
     */
    private function searchTrials(array $d, array $params): array
    {
        $keyword = (string) ($d['keyword'] ?? $params['keyword'] ?? '');
        $total = (int) ($d['total'] ?? 0);
        if ($total === 0) {
            return $this->result(__('ai.answers.search_trials.none', ['keyword' => $keyword]));
        }

        return $this->listResult(__('ai.answers.search_trials.total', ['total' => $total, 'keyword' => $keyword]), (array) ($d['trials'] ?? []), $total);
    }

    /**
     * @param  array<string, mixed>|null  $d
     * @param  array<string, mixed>  $params
     * @return BotAnswer
     */
    private function trialNotOk(?array $d, array $params): array
    {
        if ($d === null) {
            return $this->result(__('ai.answers.trial_status.not_found', ['code' => (string) ($params['trial_code'] ?? '')]));
        }

        $trial = (array) $d['trial'];
        $notOk = (array) ($d['not_ok'] ?? []);
        if ($notOk === []) {
            $key = (int) ($d['checked'] ?? 0) > 0 ? 'none' : 'not_validated';

            return $this->result(__('ai.answers.trial_not_ok.'.$key, ['code' => $trial['trial_code']]), [$trial]);
        }

        $lines = [__('ai.answers.trial_not_ok.intro', ['code' => $trial['trial_code'], 'count' => count($notOk), 'total' => (int) ($d['checked'] ?? 0)])];
        foreach ($notOk as $p) {
            $lines[] = '- '.__('ai.answers.trial_not_ok.item', [
                'parameter' => $p['parameter_name'],
                'result' => $this->orDash($p['result_value'] ?? null),
                'remark' => $this->orDash($p['remark'] ?? null),
            ]);
        }

        return $this->result(implode("\n", $lines), [$trial]);
    }

    /**
     * @param  array<string, mixed>|null  $d
     * @param  array<string, mixed>  $params
     * @return BotAnswer
     */
    private function trialReviews(?array $d, array $params): array
    {
        if ($d === null) {
            return $this->result(__('ai.answers.trial_status.not_found', ['code' => (string) ($params['trial_code'] ?? '')]));
        }

        $trial = (array) $d['trial'];
        $reviews = (array) ($d['reviews'] ?? []);
        if ($reviews === []) {
            return $this->result(__('ai.answers.trial_reviews.none', ['code' => $trial['trial_code']]), [$trial]);
        }

        $lines = [__('ai.answers.trial_reviews.intro', ['code' => $trial['trial_code'], 'round' => (int) ($d['round'] ?? 1)])];
        foreach ($reviews as $r) {
            $lines[] = '- '.($r['status'] === 'Reviewed'
                ? __('ai.answers.trial_reviews.done', [
                    'dept' => $r['department'],
                    'who' => $this->orDash($r['reviewer'] ?? null),
                    'date' => ExportFormat::date($r['reviewed_at']),
                ])
                : __('ai.answers.trial_reviews.pending', [
                    'dept' => $r['department'],
                    'who' => $this->orDash($r['reviewer'] ?? null),
                ]));
        }

        return $this->result(implode("\n", $lines), [$trial]);
    }

    /**
     * @param  array<string, mixed>  $d
     * @return BotAnswer
     */
    private function stepDuration(array $d): array
    {
        $durations = (array) ($d['durations'] ?? []);
        if ($durations === []) {
            return $this->result(__('ai.answers.step_duration.none'));
        }

        $lines = [__('ai.answers.step_duration.intro')];
        foreach ($durations as $x) {
            $lines[] = '- '.__('ai.answers.step_duration.item', [
                'stage' => __('ai.answers.step_duration.stages.'.$x['metric']),
                'scope' => $x['metric'] === 'approval' ? '' : ' '.$x['scope'],
                'typical' => $this->duration((float) $x['typical_hours']),
                'slow' => $this->duration((float) $x['slow_hours']),
                'n' => (int) $x['n'],
            ]);
        }
        $lines[] = __('ai.answers.step_duration.scope');

        return $this->result(implode("\n", $lines));
    }

    private function duration(float $hours): string
    {
        return $hours < 48
            ? __('ai.answers.step_duration.hours', ['n' => round($hours, 1)])
            : __('ai.answers.step_duration.days', ['n' => round($hours / 24, 1)]);
    }

    private function orDash(mixed $value): string
    {
        $text = trim((string) $value);

        return $text === '' ? '-' : $text;
    }

    /**
     * @param  array<string, mixed>  $d
     */
    private function filterText(array $d): string
    {
        $filter = '';
        if (! empty($d['status'])) {
            $filter .= __('ai.answers.trials_by_status.filter_status', ['status' => ExportFormat::trialStatus($d['status'])]);
        }
        if (! empty($d['product_type'])) {
            $filter .= __('ai.answers.trials_by_status.filter_type', ['type' => $d['product_type']]);
        }

        return $filter;
    }

    /**
     * @param  array<int, array<string, mixed>>  $trials
     * @return BotAnswer
     */
    private function listResult(string $header, array $trials, int $total): array
    {
        $lines = [$header];
        if (count($trials) < $total) {
            $lines[] = __('ai.answers.trials_by_status.more', ['shown' => count($trials)]);
        }
        foreach ($trials as $t) {
            $lines[] = '- '.$t['trial_code'].' ('.$t['product_name'].') - '.ExportFormat::trialStatus($t['progress_status']);
        }

        return $this->result(implode("\n", $lines), $trials);
    }

    /**
     * With near-miss intents ("did you mean"), offer just those examples; otherwise the full example list.
     *
     * @param  array<string, mixed>  $params
     * @return BotAnswer
     */
    private function unknown(array $params): array
    {
        $nearest = array_values(array_filter(
            (array) ($params['did_you_mean'] ?? []),
            fn ($intent) => is_string($intent) && trans()->has('ai.examples.'.$intent),
        ));

        if ($nearest === []) {
            return $this->withExamples(__('ai.answers.unknown.text'));
        }

        return $this->withExamples(
            __('ai.answers.unknown_did_you_mean.text'),
            array_map(fn (string $intent) => __('ai.examples.'.$intent), $nearest),
        );
    }

    /** @return BotAnswer */
    private function help(): array
    {
        return $this->withExamples(__('ai.answers.help.text'));
    }

    /**
     * @param  array<int, string>|null  $suggestions  defaults to one example per suggestable intent
     * @return BotAnswer
     */
    private function withExamples(string $text, ?array $suggestions = null): array
    {
        $suggestions ??= array_map(
            fn (string $intent) => __('ai.examples.'.$intent),
            (new IntentRecognizer)->suggestableIntents(),
        );

        return [
            'text' => $text,
            'trials' => [],
            'suggestions' => $suggestions,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $trials
     * @return BotAnswer
     */
    private function result(string $text, array $trials = []): array
    {
        return [
            'text' => $text,
            'trials' => array_map(fn (array $t) => ['id' => (int) $t['id'], 'trial_code' => (string) $t['trial_code']], $trials),
            'suggestions' => [],
        ];
    }
}
