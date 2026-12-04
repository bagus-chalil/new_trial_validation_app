<?php

namespace App\Services\Validation;

use App\Models\AiLesson;
use App\Models\Trial;
use App\Models\TrialReview;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Proactive watch (advisory only): a trial that is In Review / Ready for Approval and has waited longer
 * than the learned "slow" threshold (P90 of past cases, `step_duration` lessons, falling back to `step_duration_legacy` per stage) for the stage it is in.
 *
 * Read-only and rule-based. It never sends a notification, never changes a status and never recommends a
 * decision; it only lists what is unusually slow so a person can look. Visibility is the asking user's own
 * (`Trial::visibleTo`). With no learned baseline yet it reports nothing rather than guessing.
 *
 * `items`/`total` are the actionable group (past P90, up to {@see STALLED_RATIO}x); `stalled` is the long tail
 * (beyond that) so one pile of stale rows cannot bury what is newly late.
 *
 * @phpstan-type WatchItem array{trial_id: int, trial_code: string, stage: string, department: ?string, waited_hours: int, typical_hours: float, slow_hours: float}
 */
class ProcessWatch
{
    public const LIMIT = 8;

    public const STALLED_LIMIT = 5;

    /** A trial waiting more than this many times its slow threshold is "stalled" (usually stale data), not "just late". */
    public const STALLED_RATIO = 4.0;

    /**
     * @return array{baseline: bool, total: int, items: list<WatchItem>, stalled: array{total: int, items: list<WatchItem>}}
     */
    public function build(User $user): array
    {
        $baseline = $this->baseline();
        if ($baseline === []) {
            return $this->empty(false);
        }

        $trials = $this->activeTrials($user);
        if ($trials->isEmpty()) {
            return $this->empty(true);
        }

        $ids = array_values(array_map('intval', $trials->pluck('id')->all()));
        $submits = $this->lastSubmits($ids);
        $pending = TrialReview::query()
            ->whereIn('trial_id', $ids)
            ->where('status', 'Pending')
            ->get(['trial_id', 'department', 'review_round'])
            ->groupBy('trial_id');

        $now = Carbon::now()->getTimestamp();
        $scored = [];

        foreach ($trials as $trial) {
            $since = $submits[$trial->id] ?? null;
            if ($since === null) {
                continue; // legacy trial without a recorded submit time: nothing honest to compare
            }

            $worst = $this->worstStage($trial, $pending->get($trial->id, collect()), $baseline, ($now - $since) / 3600);
            if ($worst !== null) {
                $scored[] = ['ratio' => $worst['ratio'], 'item' => $this->toItem($trial, $worst, ($now - $since) / 3600)];
            }
        }

        usort($scored, fn (array $a, array $b) => $b['ratio'] <=> $a['ratio']);

        $stalled = array_values(array_filter($scored, fn (array $s) => $s['ratio'] > self::STALLED_RATIO));
        $recent = array_values(array_filter($scored, fn (array $s) => $s['ratio'] <= self::STALLED_RATIO));

        return [
            'baseline' => true,
            'total' => count($recent),
            'items' => array_map(fn (array $s) => $s['item'], array_slice($recent, 0, self::LIMIT)),
            'stalled' => [
                'total' => count($stalled),
                'items' => array_map(fn (array $s) => $s['item'], array_slice($stalled, 0, self::STALLED_LIMIT)),
            ],
        ];
    }

    /** @return array{baseline: bool, total: int, items: list<WatchItem>, stalled: array{total: int, items: list<WatchItem>}} */
    private function empty(bool $baseline): array
    {
        return ['baseline' => $baseline, 'total' => 0, 'items' => [], 'stalled' => ['total' => 0, 'items' => []]];
    }

    /** @return EloquentCollection<int, Trial> */
    private function activeTrials(User $user): EloquentCollection
    {
        try {
            return Trial::query()->visibleTo($user)
                ->whereIn('trials_header.progress_status', ['In Review', 'Ready for Approval'])
                ->whereNull('trials_header.deleted_at')
                ->get(['trials_header.id', 'trials_header.trial_code', 'trials_header.progress_status', 'trials_header.revision_no']);
        } catch (Throwable) {
            return new EloquentCollection;
        }
    }

    /**
     * The stage a trial is waiting on that is furthest past its slow threshold, or null when none is.
     *
     * @param  Collection<int, TrialReview>  $pending  this trial's Pending review rows
     * @param  array<string, array{typical: float, slow: float}>  $baseline
     * @return array{stage: string, department: ?string, key: string, ratio: float, typical: float, slow: float}|null
     */
    private function worstStage(Trial $trial, Collection $pending, array $baseline, float $waited): ?array
    {
        $worst = null;
        foreach ($this->candidateStages($trial, $pending) as $c) {
            $b = $baseline[$c['key']] ?? null;
            if ($b === null || $b['slow'] <= 0 || $waited <= $b['slow']) {
                continue;
            }
            $ratio = $waited / $b['slow'];
            if ($worst === null || $ratio > $worst['ratio']) {
                $worst = $c + ['ratio' => $ratio, 'typical' => $b['typical'], 'slow' => $b['slow']];
            }
        }

        return $worst;
    }

    /**
     * @param  Collection<int, TrialReview>  $pending
     * @return list<array{stage: string, department: ?string, key: string}>
     */
    private function candidateStages(Trial $trial, Collection $pending): array
    {
        if ($trial->progress_status !== 'In Review') {
            return [['stage' => 'approval', 'department' => null, 'key' => 'approval|all']];
        }

        $round = (int) $trial->revision_no + 1;
        $out = [];
        foreach ($pending->where('review_round', $round) as $review) {
            $out[] = ['stage' => 'review', 'department' => (string) $review->department, 'key' => 'review|'.$review->department];
        }

        return $out;
    }

    /**
     * @param  array{stage: string, department: ?string, typical: float, slow: float}  $worst
     * @return WatchItem
     */
    private function toItem(Trial $trial, array $worst, float $waited): array
    {
        return [
            'trial_id' => (int) $trial->id,
            'trial_code' => (string) $trial->trial_code,
            'stage' => $worst['stage'],
            'department' => $worst['department'],
            'waited_hours' => (int) round($waited),
            'typical_hours' => $worst['typical'],
            'slow_hours' => $worst['slow'],
        ];
    }

    /**
     * Cohort baseline (`step_duration`) per metric|scope, falling back to the legacy baseline
     * (`step_duration_legacy`) for any stage the cohort has no lesson for yet.
     *
     * @return array<string, array{typical: float, slow: float}> metric|scope => hours
     */
    private function baseline(): array
    {
        try {
            // legacy first so a cohort lesson for the same key overwrites it
            $lessons = AiLesson::query()
                ->whereIn('kind', [AiLesson::KIND_STEP_DURATION_LEGACY, AiLesson::KIND_STEP_DURATION])
                ->where('status', AiLesson::STATUS_ACTIVE)
                ->get()
                ->sortBy(fn (AiLesson $l) => $l->kind === AiLesson::KIND_STEP_DURATION ? 1 : 0);
        } catch (Throwable) {
            return [];
        }

        $out = [];
        foreach ($lessons as $lesson) {
            $metric = (string) ($lesson->payload['metric'] ?? '');
            if (! in_array($metric, ['review', 'approval'], true)) {
                continue;
            }
            $out[$metric.'|'.($lesson->payload['scope'] ?? '')] = [
                'typical' => (float) ($lesson->payload['typical_hours'] ?? 0),
                'slow' => (float) ($lesson->payload['slow_hours'] ?? 0),
            ];
        }

        return $out;
    }

    /**
     * Latest submit-for-review time per trial, from the activity log (the only place resubmissions are recorded).
     *
     * @param  list<int>  $ids
     * @return array<int, int> trial id => unix timestamp
     */
    private function lastSubmits(array $ids): array
    {
        $out = [];
        $rows = DB::table('activity_logs')
            ->where('module', 'TRIAL')->where('action', 'SUBMIT_REVIEW')
            ->whereIn('record_id', array_map('strval', $ids))
            ->selectRaw('record_id, MAX(created_at) as last_at')
            ->groupBy('record_id')
            ->get();

        foreach ($rows as $row) {
            if (($ts = strtotime((string) $row->last_at)) !== false) {
                $out[(int) $row->record_id] = $ts;
            }
        }

        return $out;
    }
}
