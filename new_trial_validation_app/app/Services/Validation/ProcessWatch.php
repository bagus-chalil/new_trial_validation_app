<?php

namespace App\Services\Validation;

use App\Models\AiLesson;
use App\Models\Trial;
use App\Models\TrialReview;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Proactive watch (advisory only): a trial that is In Review / Ready for Approval and has waited longer
 * than the learned "slow" threshold (P90 of past cases, `step_duration` lessons) for the stage it is in.
 *
 * Read-only and rule-based. It never sends a notification, never changes a status and never recommends a
 * decision; it only lists what is unusually slow so a person can look. Visibility is the asking user's own
 * (`Trial::visibleTo`). With no learned baseline yet it reports nothing rather than guessing.
 *
 * @phpstan-type WatchItem array{trial_id: int, trial_code: string, stage: string, department: ?string, waited_hours: int, typical_hours: float, slow_hours: float}
 */
class ProcessWatch
{
    public const LIMIT = 8;

    /**
     * @return array{baseline: bool, total: int, items: list<WatchItem>}
     */
    public function build(User $user): array
    {
        $baseline = $this->baseline();
        if ($baseline === []) {
            return ['baseline' => false, 'total' => 0, 'items' => []];
        }

        try {
            $trials = Trial::query()->visibleTo($user)
                ->whereIn('trials_header.progress_status', ['In Review', 'Ready for Approval'])
                ->whereNull('trials_header.deleted_at')
                ->get(['trials_header.id', 'trials_header.trial_code', 'trials_header.progress_status', 'trials_header.revision_no']);
        } catch (Throwable) {
            return ['baseline' => true, 'total' => 0, 'items' => []];
        }

        if ($trials->isEmpty()) {
            return ['baseline' => true, 'total' => 0, 'items' => []];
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

            $waited = ($now - $since) / 3600;
            $candidates = [];

            if ($trial->progress_status === 'In Review') {
                $round = (int) $trial->revision_no + 1;
                foreach ($pending->get($trial->id, collect())->where('review_round', $round) as $review) {
                    $candidates[] = ['stage' => 'review', 'department' => (string) $review->department, 'key' => 'review|'.$review->department];
                }
            } else {
                $candidates[] = ['stage' => 'approval', 'department' => null, 'key' => 'approval|all'];
            }

            $worst = null;
            foreach ($candidates as $c) {
                $b = $baseline[$c['key']] ?? null;
                if ($b === null || $b['slow'] <= 0 || $waited <= $b['slow']) {
                    continue;
                }
                $ratio = $waited / $b['slow'];
                if ($worst === null || $ratio > $worst['ratio']) {
                    $worst = $c + ['ratio' => $ratio, 'typical' => $b['typical'], 'slow' => $b['slow']];
                }
            }

            if ($worst !== null) {
                $scored[] = [
                    'ratio' => $worst['ratio'],
                    'item' => [
                        'trial_id' => (int) $trial->id,
                        'trial_code' => (string) $trial->trial_code,
                        'stage' => $worst['stage'],
                        'department' => $worst['department'],
                        'waited_hours' => (int) round($waited),
                        'typical_hours' => $worst['typical'],
                        'slow_hours' => $worst['slow'],
                    ],
                ];
            }
        }

        usort($scored, fn (array $a, array $b) => $b['ratio'] <=> $a['ratio']);

        return [
            'baseline' => true,
            'total' => count($scored),
            'items' => array_map(fn (array $s) => $s['item'], array_slice($scored, 0, self::LIMIT)),
        ];
    }

    /** @return array<string, array{typical: float, slow: float}> metric|scope => hours */
    private function baseline(): array
    {
        try {
            $lessons = AiLesson::query()
                ->where('kind', AiLesson::KIND_STEP_DURATION)
                ->where('status', AiLesson::STATUS_ACTIVE)
                ->get();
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
