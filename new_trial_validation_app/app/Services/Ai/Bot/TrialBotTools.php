<?php

namespace App\Services\Ai\Bot;

use App\Models\AiLesson;
use App\Models\RiskAssessment;
use App\Models\Trial;
use App\Models\TrialResult;
use App\Models\TrialReview;
use App\Models\User;
use App\Models\ValidationCase;
use App\Services\Validation\CaseStatus;
use App\Services\Validation\FgReadiness;
use App\Services\Validation\ProcessWatch;
use App\Services\Validation\QualityOverview;
use App\Services\Validation\ValidationRoles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * Read-only question tools for the rule-based trial bot. Deliberately knows
 * nothing about wording or languages: every tool returns plain data and the
 * answer templates (or, later, an LLM) turn it into sentences. Anything that
 * touches individual trials goes through Trial::scopeVisibleTo() — the same
 * row-level scoping every list page uses — so the bot can never reveal a trial
 * the asking user could not open. Lesson-based tools return only aggregates
 * (rates over >= 5 trials), never individual trials.
 */
class TrialBotTools
{
    private const LIST_LIMIT = 5;

    private const MAX_LIMIT = 10;

    /**
     * What is waiting for this user: own drafts / revisions, plus review and
     * approval work addressed to them (same definitions as the Dashboard's
     * My Work section). With $detail also the trials behind each number,
     * longest untouched first.
     *
     * @return array{draft:int, need_revision:int, in_progress:int, pending_reviews:int, pending_approvals:int, items?:array<string, array{total:int, trials:array<int, array<string,mixed>>}>}
     */
    public function myQueue(User $user, bool $detail = false): array
    {
        $own = fn () => Trial::query()
            ->whereNull('deleted_at')
            ->whereRaw('LOWER(TRIM(created_by)) = ?', [strtolower(trim($user->email))]);

        $reviews = null;
        if ($user->isReviewer()) {
            $reviews = fn () => TrialReview::query()
                ->join('trials_header as h', 'h.id', '=', 'trials_review.trial_id')
                ->where('h.progress_status', 'In Review')
                ->whereNull('h.deleted_at')
                ->whereRaw('trials_review.review_round = h.revision_no + 1')
                ->where('trials_review.status', 'Pending')
                ->visibleToReviewer($user);
        }

        $approvals = null;
        if ($user->canApproveTrials()) {
            $approvals = fn () => Trial::query()
                ->where('progress_status', 'Ready for Approval')
                ->whereNull('deleted_at')
                ->where('approver_user_id', $user->id);
        }

        $draft = fn () => $own()->where('progress_status', 'Draft');
        $needRevision = fn () => $own()->where('progress_status', 'Need Revision');
        $inProgress = fn () => $own()->whereIn('progress_status', ['In Review', 'Ready for Approval']);

        $queue = [
            'draft' => $draft()->count(),
            'need_revision' => $needRevision()->count(),
            'in_progress' => $inProgress()->count(),
            'pending_reviews' => $reviews === null ? 0 : $reviews()->count(),
            'pending_approvals' => $approvals === null ? 0 : $approvals()->count(),
        ];
        if (! $detail) {
            return $queue;
        }

        // One trial can wait for two of the user's teams, so its reviews are listed per trial.
        $lists = [
            'draft' => $draft,
            'need_revision' => $needRevision,
            'in_progress' => $inProgress,
            'pending_reviews' => $reviews === null ? null : fn () => Trial::query()->whereIn('id', $reviews()->select('trials_review.trial_id')),
            'pending_approvals' => $approvals,
        ];
        $items = [];
        foreach ($lists as $key => $list) {
            if ($list === null || $queue[$key] === 0) {
                continue;
            }
            $items[$key] = [
                'total' => $list()->count(),
                'trials' => $list()->orderBy('updated_at')->orderBy('id')->limit(self::LIST_LIMIT)->get()
                    ->map(fn (Trial $t) => $this->trialRow($t))
                    ->all(),
            ];
        }

        return [...$queue, 'items' => $items];
    }

    /**
     * Trials visible to the user, counted (and the newest few listed) by
     * status and optional product type.
     *
     * @return array{status:?string, product_type:?string, total:int, trials:array<int, array<string,mixed>>}
     */
    public function trialsByStatus(User $user, ?string $status = null, ?string $productType = null, int $limit = self::LIST_LIMIT): array
    {
        $limit = min(self::MAX_LIMIT, max(1, $limit));
        $query = fn () => Trial::query()->visibleTo($user)
            ->when($status !== null, fn ($q) => $q->where('trials_header.progress_status', $status))
            ->when($productType !== null, fn ($q) => $q->where('trials_header.product_type', $productType));

        return [
            'status' => $status,
            'product_type' => $productType,
            'total' => $query()->count('trials_header.id'),
            'trials' => $query()
                ->orderByDesc('trials_header.created_at')->orderByDesc('trials_header.id')
                ->limit($limit)
                ->get()
                ->map(fn (Trial $t) => $this->trialRow($t))
                ->all(),
        ];
    }

    /**
     * Counts per status of everything the user can see (same numbers as the
     * Dashboard's summary cards).
     *
     * @return array<string, int>
     */
    public function summary(User $user): array
    {
        return Trial::summaryCounts($user);
    }

    /**
     * The user's own trials (created_by), optionally by status — still run
     * through visibleTo() so nothing outside their access can surface.
     *
     * @return array{status:?string, product_type:?string, total:int, trials:array<int, array<string,mixed>>}
     */
    public function myTrials(User $user, ?string $status = null, ?string $productType = null): array
    {
        $query = fn () => Trial::query()->visibleTo($user)
            ->whereRaw('LOWER(TRIM(trials_header.created_by)) = ?', [strtolower(trim($user->email))])
            ->when($status !== null, fn ($q) => $q->where('trials_header.progress_status', $status))
            ->when($productType !== null, fn ($q) => $q->where('trials_header.product_type', $productType));

        return [
            'status' => $status,
            'product_type' => $productType,
            'total' => $query()->count('trials_header.id'),
            'trials' => $query()
                ->orderByDesc('trials_header.created_at')->orderByDesc('trials_header.id')
                ->limit(self::LIST_LIMIT)
                ->get()
                ->map(fn (Trial $t) => $this->trialRow($t))
                ->all(),
        ];
    }

    /**
     * Visible trials whose code, product name or finish good code contains
     * the keyword (LIKE wildcards in the keyword are escaped).
     *
     * @return array{keyword:string, total:int, trials:array<int, array<string,mixed>>}
     */
    public function searchTrials(User $user, string $keyword): array
    {
        $keyword = trim($keyword);
        $like = '%'.addcslashes($keyword, '\%_').'%';
        $query = fn () => Trial::query()->visibleTo($user)
            ->where(fn ($q) => $q
                ->where('trials_header.trial_code', 'like', $like)
                ->orWhere('trials_header.product_name', 'like', $like)
                ->orWhere('trials_header.finish_good_code', 'like', $like));

        return [
            'keyword' => $keyword,
            'total' => $query()->count('trials_header.id'),
            'trials' => $query()
                ->orderByDesc('trials_header.created_at')->orderByDesc('trials_header.id')
                ->limit(self::LIST_LIMIT)
                ->get()
                ->map(fn (Trial $t) => $this->trialRow($t))
                ->all(),
        ];
    }

    /**
     * Where one trial is right now. Null when it does not exist OR the user
     * may not see it — the two cases are deliberately indistinguishable.
     *
     * @return array<string, mixed>|null
     */
    public function trialStatus(User $user, string $trialCode): ?array
    {
        $trial = Trial::query()->visibleTo($user)
            ->where('trials_header.trial_code', trim($trialCode))
            ->first();

        return $trial === null ? null : $this->trialRow($trial) + [
            'current_step' => $trial->current_step,
            'revision_no' => (int) $trial->revision_no,
            'final_decision' => $trial->final_decision,
        ];
    }

    /**
     * The validation parameters of one trial that came out NOT OK, with the
     * recorded result and remark. Null when the trial is missing or hidden.
     *
     * @return array{trial:array<string,mixed>, checked:int, not_ok:array<int, array<string,mixed>>}|null
     */
    public function trialNotOk(User $user, string $trialCode): ?array
    {
        $trial = Trial::query()->visibleTo($user)
            ->where('trials_header.trial_code', trim($trialCode))
            ->first();

        if ($trial === null) {
            return null;
        }

        $results = TrialResult::query()
            ->where('trial_id', $trial->id)
            ->with('parameter:id,parameter_name')
            ->get();

        return [
            'trial' => $this->trialRow($trial),
            'checked' => $results->whereIn('decision', ['OK', 'NOT OK'])->count(),
            'not_ok' => $results->where('decision', 'NOT OK')
                ->map(fn (TrialResult $r) => [
                    'parameter_name' => $r->parameter->parameter_name ?? '-',
                    'result_value' => $r->result_value,
                    'remark' => $r->remark,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * Per-department review progress of one trial for its current round.
     * Null when the trial is missing or hidden.
     *
     * @return array{trial:array<string,mixed>, round:int, reviews:array<int, array<string,mixed>>}|null
     */
    public function trialReviews(User $user, string $trialCode): ?array
    {
        $trial = Trial::query()->visibleTo($user)
            ->where('trials_header.trial_code', trim($trialCode))
            ->first();

        if ($trial === null) {
            return null;
        }

        $reviews = [];
        foreach ($trial->reviewStatusByDepartment() as $department => $info) {
            if ($info['review'] === null) {
                continue;
            }
            $reviews[] = [
                'department' => $department,
                'status' => $info['status'],
                'reviewer' => $info['review']->reviewer->name ?? $info['review']->reviewer_name,
                'reviewed_at' => $info['review']->reviewed_at?->toDateTimeString(),
            ];
        }

        return [
            'trial' => $this->trialRow($trial),
            'round' => $trial->currentReviewRound(),
            'reviews' => $reviews,
        ];
    }

    /**
     * Learned typical / slow durations per process stage (aggregates only):
     * `prepare` per product type, `review` per department, `approval` overall.
     *
     * @return array{stage:?string, durations:array<int, array<string,mixed>>}
     */
    public function stepDuration(?string $stage = null, ?string $department = null, ?string $productType = null): array
    {
        $lessons = AiLesson::query()
            ->where('kind', AiLesson::KIND_STEP_DURATION)
            ->where('status', AiLesson::STATUS_ACTIVE)
            ->get()
            ->filter(fn (AiLesson $l) => $stage === null || ($l->payload['metric'] ?? null) === $stage)
            ->filter(fn (AiLesson $l) => $department === null
                || ($l->payload['metric'] ?? null) !== 'review'
                || strtoupper((string) ($l->payload['scope'] ?? '')) === strtoupper($department))
            ->filter(fn (AiLesson $l) => $productType === null
                || ($l->payload['metric'] ?? null) !== 'prepare'
                || mb_strtolower((string) ($l->payload['scope'] ?? '')) === mb_strtolower($productType))
            ->sortBy(fn (AiLesson $l) => ($l->payload['metric'] ?? '').'|'.($l->payload['scope'] ?? ''))
            ->take(self::MAX_LIMIT);

        return [
            'stage' => $stage,
            'durations' => $lessons->map(fn (AiLesson $l) => [
                'metric' => $l->payload['metric'] ?? null,
                'scope' => $l->payload['scope'] ?? null,
                'typical_hours' => (float) ($l->payload['typical_hours'] ?? 0),
                'slow_hours' => (float) ($l->payload['slow_hours'] ?? 0),
                'n' => (int) ($l->payload['n'] ?? 0),
                'confidence' => $l->confidence,
            ])->values()->all(),
        ];
    }

    /**
     * Visible trials that have sat in the process (In Review / Ready for
     * Approval) without any update for at least $days days, oldest first.
     *
     * @return array{days:int, total:int, trials:array<int, array<string,mixed>>}
     */
    public function stuckTrials(User $user, int $days = 14): array
    {
        $days = max(1, $days);
        $query = fn () => Trial::query()->visibleTo($user)
            ->whereIn('trials_header.progress_status', ['In Review', 'Ready for Approval'])
            ->where('trials_header.updated_at', '<', Carbon::now()->subDays($days));

        return [
            'days' => $days,
            'total' => $query()->count('trials_header.id'),
            'trials' => $query()
                ->orderBy('trials_header.updated_at')
                ->limit(self::LIST_LIMIT)
                ->get()
                ->map(fn (Trial $t) => $this->trialRow($t))
                ->all(),
        ];
    }

    /**
     * Validation parameters that most often come out NOT OK (learned
     * `hotspot` lessons only), optionally narrowed to one product type.
     *
     * @return array{product_type:?string, parameters:array<int, array<string,mixed>>}
     */
    public function notOkHotspots(?string $productType = null): array
    {
        $lessons = AiLesson::query()
            ->where('kind', AiLesson::KIND_NOT_OK_PATTERN)
            ->where('status', AiLesson::STATUS_ACTIVE)
            ->get()
            ->filter(fn (AiLesson $l) => ($l->payload['hotspot'] ?? false) === true)
            ->when($productType !== null, fn ($c) => $c->filter(
                fn (AiLesson $l) => mb_strtolower((string) ($l->payload['product_type'] ?? '')) === mb_strtolower($productType)
            ))
            ->sortByDesc(fn (AiLesson $l) => $l->payload['not_ok_rate'] ?? 0)
            ->take(self::LIST_LIMIT);

        return [
            'product_type' => $productType,
            'parameters' => $lessons->map(fn (AiLesson $l) => [
                'product_type' => $l->payload['product_type'] ?? null,
                'parameter_name' => $l->payload['parameter_name'] ?? null,
                'not_ok_trials' => $l->payload['not_ok_trials'] ?? 0,
                'n_trials' => $l->payload['n_trials'] ?? 0,
                'not_ok_rate' => $l->payload['not_ok_rate'] ?? 0,
                'confidence' => $l->confidence,
            ])->values()->all(),
        ];
    }

    /**
     * Normal spread between weighing samples of one trial (coefficient of
     * variation) for a product type + section, from the learned lessons.
     * Null when nothing reliable has been learned for that combination.
     *
     * @return array<string, mixed>|null
     */
    public function weighingNorm(string $productType, string $section): ?array
    {
        $lesson = AiLesson::query()
            ->where('kind', AiLesson::KIND_WEIGHING_CONSISTENCY)
            ->where('status', AiLesson::STATUS_ACTIVE)
            ->where('scope_key', trim($productType).'|'.trim($section))
            ->first();

        return $lesson === null ? null : [
            'product_type' => $lesson->payload['product_type'] ?? $productType,
            'section' => $lesson->payload['section'] ?? $section,
            'median_cv' => $lesson->payload['median_cv'] ?? null,
            'high_cv' => $lesson->payload['high_cv'] ?? null,
            'n_trials' => $lesson->payload['n_trials'] ?? 0,
            'confidence' => $lesson->confidence,
        ];
    }

    /** @return array<string, mixed> */
    private function trialRow(Trial $trial): array
    {
        return [
            'id' => $trial->id,
            'trial_code' => $trial->trial_code,
            'product_name' => $trial->product_name,
            'product_type' => $trial->product_type,
            'progress_status' => $trial->progress_status,
            'pending_with' => $trial->pending_with,
            'updated_at' => $trial->updated_at?->toDateTimeString(),
        ];
    }

    /**
     * Quality cycle (PIE / Trial / IM / IPC) over every FG the user may see, from the same derived
     * numbers as the Quality Overview page. `denied` = the user may not open that page. Never throws.
     *
     * @return array{denied:bool, cards?:array<string,int>, extra?:array<string,int>, health?:array{score:int}, attention?:array<int, array<string,mixed>>, ipcAvailable?:bool}
     */
    public function qualityOverview(User $user): array
    {
        if (! Gate::forUser($user)->allows('viewAny', ValidationCase::class)) {
            return ['denied' => true];
        }

        try {
            $o = app(QualityOverview::class)->build($user);
        } catch (Throwable) {
            return ['denied' => false, 'cards' => [], 'attention' => [], 'ipcAvailable' => false];
        }

        return ['denied' => false, 'cards' => $o['cards'], 'extra' => $o['extra'], 'health' => ['score' => $o['health']['score']], 'attention' => $o['attention'], 'ipcAvailable' => $o['ipcAvailable']];
    }

    /**
     * FG codes whose IPC runs are active while no IM is effective (an Overview attention rule).
     *
     * @return array{denied:bool, count:int, items:array<int, array{fg_code:string, name:string}>}
     */
    public function ipcWithoutIm(User $user): array
    {
        $o = $this->qualityOverview($user);
        if ($o['denied']) {
            return ['denied' => true, 'count' => 0, 'items' => []];
        }

        foreach ($o['attention'] ?? [] as $a) {
            if ($a['key'] === 'ipc_without_im') {
                return ['denied' => false, 'count' => (int) $a['count'], 'items' => $a['items']];
            }
        }

        return ['denied' => false, 'count' => 0, 'items' => []];
    }

    /**
     * Trials waiting longer than their learned slow threshold (advisory; the asking user's own visibility).
     * Names of people are never part of the data.
     *
     * @return array{baseline: bool, total: int, items: list<array<string, mixed>>, stalled_total: int}
     */
    public function processWatch(User $user): array
    {
        try {
            $w = app(ProcessWatch::class)->build($user);
        } catch (Throwable) {
            return ['baseline' => false, 'total' => 0, 'items' => [], 'stalled_total' => 0];
        }

        return [
            'baseline' => $w['baseline'],
            'total' => $w['total'],
            'items' => array_slice($w['items'], 0, 5),
            'stalled_total' => $w['stalled']['total'],
        ];
    }

    /**
     * The four readiness states of one FG code (Readiness matrix row), or null when the FG is unknown.
     *
     * @return array{denied:bool, row:?array<string,mixed>}
     */
    public function fgReadiness(User $user, string $fgCode): array
    {
        if (! Gate::forUser($user)->allows('viewAny', ValidationCase::class)) {
            return ['denied' => true, 'row' => null];
        }

        try {
            $rows = app(FgReadiness::class)->build($user, ['q' => $fgCode])['rows'];
        } catch (Throwable) {
            return ['denied' => false, 'row' => null];
        }

        foreach ($rows as $r) {
            if ((string) $r['fg_code'] === trim($fgCode)) {
                return ['denied' => false, 'row' => [
                    'fg_code' => (string) $r['fg_code'],
                    'name' => (string) $r['name'],
                    'pie' => $r['pie']['state'],
                    'trial' => $r['trial']['state'],
                    'im' => $r['im']['state'],
                    'ipc' => $r['ipc']['state'],
                    'ipc_fail' => (int) $r['ipc']['fail'],
                    'ipc_review' => (int) $r['ipc']['review'],
                    'loops_open' => (int) $r['loops_open'],
                    'risk' => $r['risk'] ?? null,
                    'journeys' => array_values(array_map(fn ($c) => (string) $c['case_no'], array_slice($r['pie']['cases'] ?? [], 0, 3))),
                    'attempts' => (int) ($r['trial']['attempts'] ?? 0),
                    'latest_trial' => $r['trial']['latest']['trial_code'] ?? null,
                ]];
            }
        }

        return ['denied' => false, 'row' => null];
    }

    /**
     * FG whose best IM revision the viewer can see is not Effective yet (Draft, In Review or Scheduled).
     * Unreleased IM revisions are QA-only (ImRevisionPolicy::view), so any other role gets `denied`.
     *
     * @return array{denied:bool, count:int, items:array<int, array{fg_code:string, name:string, state:string}>}
     */
    public function imNotEffective(User $user): array
    {
        if (! ValidationRoles::isQa($user) || ! Gate::forUser($user)->allows('viewAny', ValidationCase::class)) {
            return ['denied' => true, 'count' => 0, 'items' => []];
        }

        try {
            $rows = app(FgReadiness::class)->build($user)['rows'];
        } catch (Throwable) {
            return ['denied' => false, 'count' => 0, 'items' => []];
        }

        $items = [];
        foreach ($rows as $r) {
            if (in_array($r['im']['state'], ['draft', 'in_review', 'scheduled'], true)) {
                $items[] = ['fg_code' => (string) $r['fg_code'], 'name' => (string) $r['name'], 'state' => (string) $r['im']['state']];
            }
        }

        return ['denied' => false, 'count' => count($items), 'items' => array_slice($items, 0, 8)];
    }

    /**
     * Where one Product Journey stands: its case status, Risk Assessment, trial attempts and the
     * FG's IM / IPC state. Null when no Journey with that number is visible to the user.
     *
     * @return array<string, mixed>|null
     */
    public function journeyStatus(User $user, string $journeyNo): ?array
    {
        $journeyNo = strtoupper(trim($journeyNo));
        $case = ValidationCase::query()->whereNull('deleted_at')
            ->where(fn ($q) => $q->where('journey_no', $journeyNo)->orWhere('case_no', $journeyNo))
            ->first();

        if ($case === null || ! Gate::forUser($user)->allows('view', $case)) {
            return null;
        }

        $case->loadMissing('product');
        $ra = RiskAssessment::query()->where('case_id', $case->id)->first();
        $fg = strtoupper(trim((string) $case->product?->finish_good_code));
        $readiness = in_array($fg, ['', 'N/A', 'NA', '-'], true) ? null : $this->fgReadiness($user, $fg);

        return [
            'journey_no' => $case->displayNo(),
            'name' => (string) $case->product_name,
            'fg_code' => $fg !== '' && ! in_array($fg, ['N/A', 'NA', '-'], true) ? $fg : null,
            'status' => CaseStatus::forCase($case)['status'],
            'risk_state' => $ra === null ? 'none' : ($ra->isFinal() ? 'final' : 'open'),
            'final_risk' => $ra?->isFinal() ? $ra->final_risk : null,
            'row' => $readiness['row'] ?? null,
        ];
    }
}
