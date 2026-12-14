<?php

namespace App\Services\Ai;

use App\Models\AiDataFlag;
use App\Models\AiLesson;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Statistical anomaly pass for trials that are waiting RIGHT NOW. It reads the `step_duration` baselines
 * (cohort only, see StepDurationLearner) and flags an open trial whose current wait is longer than the
 * slow threshold (p90) of past cases:
 *
 *  - In Review          -> wait since the latest submit-for-review vs the slowest `review|<dept>` threshold
 *                          among the departments that still owe a review this round
 *  - Ready for Approval -> wait since the latest submit-for-review vs `approval|all`
 *
 * Stored as `step_anomaly` lessons (scope = trial id) through LessonStore, so an anomaly revokes itself
 * the moment the trial moves on. Shadow mode like the other learners: nothing is shown or acted on, and
 * no person is named. A trial with no matching baseline, or flagged as a test trial, is never flagged.
 */
class StepAnomalyLearner
{
    public function __construct(private readonly LessonStore $store) {}

    /**
     * @return array{created:int, updated:int, unchanged:int, revoked:int, insufficient:int, excluded_trials:int}
     */
    public function learn(): array
    {
        $baseline = AiLesson::query()
            ->where('kind', AiLesson::KIND_STEP_DURATION)
            ->where('status', AiLesson::STATUS_ACTIVE)
            ->get()
            ->mapWithKeys(fn (AiLesson $l) => [$l->payload['metric'].'|'.$l->payload['scope'] => $l]);

        $excluded = array_flip(
            AiDataFlag::query()->where('flag', AiDataFlag::SUSPECTED_TEST_TRIAL)->pluck('trial_id')->filter()->all()
        );

        $items = [];
        $skipped = 0;

        if ($baseline->isNotEmpty()) {
            $trials = DB::table('trials_header')
                ->whereNull('deleted_at')
                ->whereIn('progress_status', ['In Review', 'Ready for Approval'])
                ->select('id', 'trial_code', 'progress_status', 'revision_no')
                ->get();

            $latestSubmit = $this->latestSubmits(array_values($trials->pluck('id')->map(fn ($i) => (int) $i)->all()));
            $pending = $this->pendingDepartments($trials);
            $now = Carbon::now()->getTimestamp();

            foreach ($trials as $t) {
                if (isset($excluded[$t->id])) {
                    $skipped++;

                    continue;
                }
                $since = $latestSubmit[$t->id] ?? null;
                if ($since === null) {
                    continue;
                }
                $elapsed = ($now - $since) / 3600;

                $lessons = $t->progress_status === 'In Review'
                    ? array_filter(array_map(fn ($d) => $baseline->get('review|'.$d), $pending[$t->id] ?? []))
                    : array_filter([$baseline->get('approval|all')]);
                if ($lessons === []) {
                    continue;
                }

                // The slowest threshold among what the trial still waits for: it is slow only if even that is exceeded.
                $worst = collect($lessons)->sortByDesc(fn (AiLesson $l) => $l->payload['slow_hours'])->first();
                $slow = (float) $worst->payload['slow_hours'];
                if ($slow <= 0 || $elapsed <= $slow) {
                    continue;
                }

                $items[(string) $t->id] = [
                    'payload' => [
                        'trial_id' => (int) $t->id,
                        'trial_code' => $t->trial_code,
                        'stage' => $t->progress_status,
                        'waiting_for' => $t->progress_status === 'In Review' ? ($pending[$t->id] ?? []) : ['approval'],
                        'elapsed_hours' => round($elapsed, 1),
                        'slow_hours' => round($slow, 1),
                        'typical_hours' => (float) $worst->payload['typical_hours'],
                        'times_slow' => round($elapsed / $slow, 2),
                    ],
                    'sample_size' => (int) $worst->sample_size,
                    'confidence' => $worst->confidence,
                ];
            }
        }

        return $this->store->sync(AiLesson::KIND_STEP_ANOMALY, $items) + ['insufficient' => 0, 'excluded_trials' => $skipped];
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, int> trial_id => unix time of the latest submit-for-review
     */
    private function latestSubmits(array $ids): array
    {
        $out = [];
        $logs = DB::table('activity_logs')
            ->where('module', 'TRIAL')->where('action', 'SUBMIT_REVIEW')
            ->whereIn('record_id', array_map('strval', $ids))
            ->select('record_id', DB::raw('max(created_at) as at'))
            ->groupBy('record_id')
            ->get();
        foreach ($logs as $log) {
            if (is_numeric($log->record_id) && ($ts = strtotime((string) $log->at)) !== false) {
                $out[(int) $log->record_id] = $ts;
            }
        }

        return $out;
    }

    /**
     * @param  Collection<int, \stdClass>  $trials
     * @return array<int, list<string>> trial_id => departments still Pending in the current round
     */
    private function pendingDepartments(Collection $trials): array
    {
        $rounds = $trials->mapWithKeys(fn ($t) => [$t->id => (int) $t->revision_no + 1]);
        $out = [];
        $rows = DB::table('trials_review')->where('status', 'Pending')->whereIn('trial_id', $rounds->keys())->select('trial_id', 'department', 'review_round')->get();
        foreach ($rows as $r) {
            if ((int) $r->review_round === $rounds[$r->trial_id]) {
                $out[$r->trial_id][] = (string) $r->department;
            }
        }

        return $out;
    }
}
