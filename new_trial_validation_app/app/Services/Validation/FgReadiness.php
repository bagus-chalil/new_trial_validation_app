<?php

namespace App\Services\Validation;

use App\Models\ImMaster;
use App\Models\MdFinishedGood;
use App\Models\Trial;
use App\Models\TrialResult;
use App\Models\User;
use App\Models\ValidationAssessment;
use App\Models\ValidationCase;
use App\Models\ValidationClientDecision;
use App\Models\ValidationPlan;
use App\Support\CaseCohort;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Product readiness matrix (brief page 5): one row per FG Code with four
 * derived states, PIE / Trial / IM / IPC, plus the source documents behind
 * each cell for drill-down. Everything is derived on the fly and read-only;
 * nothing is stored, nothing in `ipc_app` is touched (IPC is read through the
 * same `ipc_system` connection as IpcBatchLookup and never throws).
 *
 * Definitions (TRIAL_VALIDATION_V2_PLAN.md 8.41):
 *  - PIE: `ready` = a Confirmed Validation Plan exists for one of the FG's
 *    Cases; `in_progress` = an Assessment or a Requested plan exists; `none` =
 *    a Case exists without either; `na` = no Case at all.
 *  - Trial: state of the latest attempt (or `pending` when only Drafts exist).
 *  - IM: best revision the viewer may see (non-QA viewers only see Effective /
 *    Superseded, like ImRevisionPolicy::view).
 *  - IPC: `active` = a batch not yet completed, `complete` = all batches
 *    completed, `not_started` = none.
 */
class FgReadiness
{
    public const PIE = ['na', 'none', 'in_progress', 'ready'];

    public const TRIAL = ['na', 'pending', 'in_review', 'revision', 'rejected', 'waiting_client', 'fail', 'pass', 'pass_client'];

    public const IM = ['not_issued', 'draft', 'in_review', 'scheduled', 'effective', 'superseded'];

    public const IPC = ['unavailable', 'not_started', 'active', 'complete'];

    private const NO_CODE = ['', 'N/A', 'NA', '-', '0'];

    private const RISK_RANK = ['Low' => 1, 'Medium' => 2, 'High' => 3];

    private const IM_RANK = ['effective' => 6, 'scheduled' => 5, 'in_review' => 4, 'draft' => 3, 'superseded' => 2, 'not_issued' => 0];

    /**
     * @param  array{q?: string, pie?: string, trial?: string, im?: string, ipc?: string, risk?: string, cohort?: string}  $filters
     * @return array{cards: array<string, int>, lowRisk: array{total: int, no_trial: int, avoided: int}, rows: list<array<string, mixed>>, ipcAvailable: bool}
     */
    public function build(User $user, array $filters = []): array
    {
        $cases = $this->casesByFg();
        $caseIds = $cases->flatten(1)->pluck('id')->all();

        $pie = $this->pieByCase($caseIds);
        $trials = $this->trialsByCase($user, $caseIds);
        $cohortByCase = $this->cohortByCase($caseIds);
        $ims = $this->imsByFg($user);
        [$ipc, $ipcAvailable] = $this->ipcByFg();
        $openLoops = FeedbackLoopWorkflow::openCountsByFg();

        // Numeric FG codes become int array keys; normalise back to strings.
        $codes = collect(array_keys($cases->all()))
            ->merge(array_keys($ims->all()))
            ->merge(array_keys($ipc))
            ->map(fn ($code) => (string) $code)
            ->unique()
            ->sort()
            ->values();

        $names = MdFinishedGood::query()->whereIn('fg_code', $codes->all())->pluck('name', 'fg_code');

        $rows = [];
        foreach ($codes as $fg) {
            $fgCases = $cases->get($fg, collect());
            $row = $this->row($fg, $fgCases, $pie, $trials, $cohortByCase, $ims->get($fg, []), $ipc[$fg] ?? null, $ipcAvailable);
            $row['loops_open'] = $openLoops[$fg] ?? 0;
            $row['name'] = (string) ($names[$fg] ?? $row['name'] ?? '');
            $rows[] = $row;
        }

        $rows = $this->filterBase($rows, $filters);
        $cards = [
            'tracked' => count($rows),
            'trial_in_review' => count(array_filter($rows, fn ($r) => in_array($r['trial']['state'], ['in_review', 'revision'], true))),
            'im_effective' => count(array_filter($rows, fn ($r) => $r['im']['state'] === 'effective')),
            'ipc_active' => count(array_filter($rows, fn ($r) => $r['ipc']['state'] === 'active')),
        ];

        $lowRisk = $this->lowRisk($rows);

        $rows = array_values(array_filter($rows, fn ($r) => $this->matchesState($r, $filters)));

        return ['cards' => $cards, 'lowRisk' => $lowRisk, 'rows' => $rows, 'ipcAvailable' => $ipcAvailable];
    }

    /** @return Collection<array-key, Collection<int, array{id: int, case_no: string, product_name: string, fg: non-empty-string}>> */
    private function casesByFg(): Collection
    {
        if (! Schema::hasTable('vd_cases')) {
            return collect();
        }

        $rows = DB::table('vd_cases as c')
            ->join('products as p', 'p.id', '=', 'c.product_id')
            ->whereNull('c.deleted_at')
            ->get(['c.id', 'c.case_no', 'c.product_name as case_product', 'p.product_name', 'p.finish_good_code']);

        return $rows
            ->map(fn ($r) => [
                'id' => (int) $r->id,
                'case_no' => (string) $r->case_no,
                'product_name' => (string) ($r->product_name ?: $r->case_product),
                'fg' => $this->code($r->finish_good_code),
            ])
            ->filter(fn ($r) => $r['fg'] !== '')
            ->groupBy('fg');
    }

    /**
     * @param  array<int, int>  $caseIds
     * @return array{risk: array<int, string|null>, hasAssessment: array<int, bool>, plans: array<int, list<string>>}
     */
    private function pieByCase(array $caseIds): array
    {
        $risk = [];
        $has = [];
        $plans = [];

        if ($caseIds === []) {
            return ['risk' => $risk, 'hasAssessment' => $has, 'plans' => $plans];
        }

        if (Schema::hasTable('vd_assessments')) {
            foreach (ValidationAssessment::query()->whereNull('deleted_at')->whereIn('case_id', $caseIds)->get(['case_id', 'risk_level']) as $a) {
                $has[$a->case_id] = true;
                $risk[$a->case_id] = $a->risk_level;
            }
        }

        if (Schema::hasTable('vd_validation_plans')) {
            foreach (ValidationPlan::query()->whereNull('deleted_at')->whereIn('case_id', $caseIds)->get(['case_id', 'status']) as $p) {
                $plans[$p->case_id][] = $p->status;
            }
        }

        return ['risk' => $risk, 'hasAssessment' => $has, 'plans' => $plans];
    }

    /**
     * Visible trials per Case, newest first, each with its derived state.
     *
     * @param  array<int, int>  $caseIds
     * @return array<int, list<array<string, mixed>>>
     */
    private function trialsByCase(User $user, array $caseIds): array
    {
        if ($caseIds === [] || ! Schema::hasTable('vd_case_links')) {
            return [];
        }

        $links = DB::table('vd_case_links')->where('kind', 'trial')->whereIn('case_id', $caseIds)->get(['case_id', 'ref_id']);
        $trialIds = $links->pluck('ref_id')->filter()->unique()->all();
        if ($trialIds === []) {
            return [];
        }

        $trials = Trial::query()->visibleTo($user)->whereNull('trials_header.deleted_at')->whereIn('trials_header.id', $trialIds)->get()->keyBy('id');

        $notOk = TrialResult::query()->whereIn('trial_id', $trialIds)->where('decision', 'NOT OK')->distinct()->pluck('trial_id')->flip();
        $client = Schema::hasTable('vd_trial_client_decisions')
            ? ValidationClientDecision::query()->whereIn('trial_id', $trialIds)->pluck('decision', 'trial_id')
            : collect();

        $out = [];
        foreach ($links as $link) {
            $trial = $trials->get($link->ref_id);
            if ($trial === null) {
                continue;
            }

            $out[(int) $link->case_id][] = [
                'id' => $trial->id,
                'trial_code' => $trial->trial_code,
                'status' => $trial->progress_status,
                'state' => $this->trialState($trial, $notOk->has($trial->id), $client->get($trial->id)),
                'is_attempt' => TrialOutcome::isAttempt($trial),
                'created_at' => $trial->created_at?->toDateTimeString() ?? '',
            ];
        }

        foreach ($out as &$list) {
            usort($list, fn ($a, $b) => strcmp($b['created_at'], $a['created_at']));
        }

        return $out;
    }

    private function trialState(Trial $trial, bool $hasNotOk, ?string $client): string
    {
        if (! TrialOutcome::isAttempt($trial)) {
            return 'pending';
        }

        return match (TrialOutcome::reportStatus($trial)) {
            'reject' => 'rejected',
            'revision_required' => 'revision',
            'awaiting_approval', 'in_review' => 'in_review',
            'done' => match (TrialOutcome::result($trial, $hasNotOk, $client)) {
                TrialOutcome::PASS => 'pass',
                TrialOutcome::PASS_CLIENT => 'pass_client',
                TrialOutcome::FAIL => 'fail',
                default => 'waiting_client',
            },
            default => 'pending',
        };
    }

    /**
     * @param  array<int, int>  $caseIds
     * @return array<int, string>
     */
    private function cohortByCase(array $caseIds): array
    {
        if ($caseIds === []) {
            return [];
        }

        $cutoff = CaseCohort::cutoff();
        $starts = DB::table('vd_case_links as l')
            ->join('trials_header as t', 't.id', '=', 'l.ref_id')
            ->where('l.kind', 'trial')
            ->whereIn('l.case_id', $caseIds)
            ->groupBy('l.case_id')
            ->selectRaw('l.case_id, MIN(t.created_at) as started')
            ->pluck('started', 'case_id');
        $created = ValidationCase::query()->whereIn('id', $caseIds)->pluck('created_at', 'id');

        $out = [];
        foreach ($caseIds as $id) {
            $start = $starts[$id] ?? $created[$id] ?? null;
            $out[$id] = $start !== null && Carbon::parse((string) $start)->greaterThanOrEqualTo($cutoff)
                ? CaseCohort::ELIGIBLE
                : CaseCohort::HISTORICAL;
        }

        return $out;
    }

    /**
     * IM revisions per FG the viewer may see.
     *
     * @return Collection<string, non-empty-list<array{master_id: int, revision_id: int, im_number: string, revision_no: int, status: string, state: string, product_name: string}>>
     */
    private function imsByFg(User $user): Collection
    {
        if (! Schema::hasTable('vd_im_masters')) {
            return collect();
        }

        $all = ValidationRoles::isQa($user);
        $masters = ImMaster::query()->with('revisions:id,master_id,revision_no,im_number,status')->get(['id', 'fg_code', 'product_name']);

        $out = [];
        foreach ($masters as $master) {
            $fg = $this->code($master->fg_code);
            if ($fg === '') {
                continue;
            }
            foreach ($master->revisions as $rev) {
                if (! $all && ! in_array($rev->status, ['Effective', 'Superseded'], true)) {
                    continue;
                }
                $out[$fg][] = [
                    'master_id' => $master->id,
                    'revision_id' => $rev->id,
                    'im_number' => $rev->im_number,
                    'revision_no' => $rev->revision_no,
                    'status' => $rev->status,
                    'state' => $this->imState($rev->status),
                    'product_name' => $master->product_name,
                ];
            }
        }

        return collect($out);
    }

    private function imState(string $status): string
    {
        return match ($status) {
            'Effective' => 'effective',
            'Scheduled' => 'scheduled',
            'In Review', 'Ready for Approval' => 'in_review',
            'Superseded' => 'superseded',
            default => 'draft',
        };
    }

    /**
     * One grouped IPC query (never one per FG). Returns [byFg, available].
     *
     * @return array{0: array<string, array<string, mixed>>, 1: bool}
     */
    private function ipcByFg(): array
    {
        try {
            $conn = DB::connection(IpcBatchLookup::CONNECTION);

            $groups = $conn->table('ipc_batches as b')
                ->join('master_products as p', 'p.id', '=', 'b.master_product_id')
                ->whereNull('b.deleted_at')
                ->groupByRaw('UPPER(TRIM(p.fg_code))')
                ->selectRaw("UPPER(TRIM(p.fg_code)) as fg, COUNT(*) as total, SUM(CASE WHEN b.current_stage <> 'completed' AND b.archived_at IS NULL THEN 1 ELSE 0 END) as active, MAX(b.id) as last_id")
                ->get();

            $lastIds = $groups->pluck('last_id')->all();
            $last = $lastIds === [] ? collect() : $conn->table('ipc_batches')->whereIn('id', $lastIds)->get(['id', 'no_batch', 'run_id', 'current_stage'])->keyBy('id');

            $outcomes = [];
            try {
                $rows = $conn->table('ipc_batch_im_outcomes as o')
                    ->join('ipc_batches as b', 'b.id', '=', 'o.ipc_batch_id')
                    ->join('master_products as p', 'p.id', '=', 'b.master_product_id')
                    ->whereNull('b.deleted_at')
                    ->whereIn(DB::raw('UPPER(o.outcome)'), ['FAIL', 'REVIEW'])
                    ->selectRaw('UPPER(TRIM(p.fg_code)) as fg, UPPER(o.outcome) as outcome, COUNT(*) as c')
                    ->groupBy('fg', 'outcome')
                    ->get();
                foreach ($rows as $r) {
                    $outcomes[$r->fg][strtolower((string) $r->outcome)] = (int) $r->c;
                }
            } catch (Throwable) {
                // Snapshot tables not migrated yet (7c): readiness still works.
            }

            $out = [];
            foreach ($groups as $g) {
                $fg = $this->code($g->fg);
                if ($fg === '') {
                    continue;
                }
                $l = $last->get($g->last_id);
                $out[$fg] = [
                    'total' => (int) $g->total,
                    'active' => (int) $g->active,
                    'last_batch_no' => $l?->no_batch,
                    'last_run_id' => $l?->run_id,
                    'last_stage' => $l?->current_stage,
                    'fail' => $outcomes[$fg]['fail'] ?? 0,
                    'review' => $outcomes[$fg]['review'] ?? 0,
                ];
            }

            return [$out, true];
        } catch (Throwable $e) {
            Log::info('IPC readiness unavailable: '.$e->getMessage());

            return [[], false];
        }
    }

    /**
     * @param  Collection<int, array{id: int, case_no: string, product_name: string, fg: non-empty-string}>  $fgCases
     * @param  array{risk: array<int, string|null>, hasAssessment: array<int, bool>, plans: array<int, list<string>>}  $pie
     * @param  array<int, list<array<string, mixed>>>  $trials
     * @param  array<int, string>  $cohortByCase
     * @param  list<array<string, mixed>>  $ims
     * @param  array<string, mixed>|null  $ipc
     * @return array<string, mixed>
     */
    private function row(string $fg, Collection $fgCases, array $pie, array $trials, array $cohortByCase, array $ims, ?array $ipc, bool $ipcAvailable): array
    {
        $caseIds = $fgCases->pluck('id')->all();

        // PIE
        $state = 'na';
        if ($caseIds !== []) {
            $state = 'none';
            $planStatuses = collect($caseIds)->flatMap(fn ($id) => $pie['plans'][$id] ?? [])->all();
            if (in_array('Confirmed', $planStatuses, true)) {
                $state = 'ready';
            } elseif ($planStatuses !== [] || collect($caseIds)->contains(fn ($id) => isset($pie['hasAssessment'][$id]))) {
                $state = 'in_progress';
            }
        }

        $risk = null;
        foreach ($caseIds as $id) {
            $r = $pie['risk'][$id] ?? null;
            if ($r !== null && (self::RISK_RANK[$r] ?? 0) > (self::RISK_RANK[$risk] ?? 0)) {
                $risk = $r;
            }
        }

        $cohort = null;
        if ($caseIds !== []) {
            $cohort = collect($caseIds)->contains(fn ($id) => ($cohortByCase[$id] ?? '') === CaseCohort::ELIGIBLE)
                ? CaseCohort::ELIGIBLE
                : CaseCohort::HISTORICAL;
        }

        // Trial: latest attempt wins, drafts only when nothing was submitted.
        $trialList = collect($caseIds)->flatMap(fn ($id) => $trials[$id] ?? [])->sortByDesc('created_at')->values();
        $latest = $trialList->firstWhere('is_attempt', true) ?? $trialList->first();
        $trialState = $caseIds === [] ? 'na' : ($latest['state'] ?? 'pending');

        // IM: best visible revision.
        $imList = collect($ims);
        $bestIm = $imList->sortByDesc(fn ($i) => self::IM_RANK[$i['state']] ?? 0)->first();
        $imState = $bestIm['state'] ?? 'not_issued';

        // IPC
        $ipcState = ! $ipcAvailable ? 'unavailable' : ($ipc === null ? 'not_started' : ($ipc['active'] > 0 ? 'active' : 'complete'));

        $first = $fgCases->first();

        return [
            'fg_code' => $fg,
            'name' => (string) ($first['product_name'] ?? $bestIm['product_name'] ?? ''),
            'risk' => $risk,
            'cohort' => $cohort,
            'pie' => [
                'state' => $state,
                'cases' => $fgCases->map(fn ($c) => ['id' => $c['id'], 'case_no' => $c['case_no']])->values()->take(5)->all(),
            ],
            'trial' => [
                'state' => $trialState,
                'attempts' => $trialList->where('is_attempt', true)->count(),
                'latest' => $latest === null ? null : ['id' => $latest['id'], 'trial_code' => $latest['trial_code'], 'status' => $latest['status']],
                'items' => $trialList->take(5)->map(fn ($t) => ['id' => $t['id'], 'trial_code' => $t['trial_code'], 'status' => $t['status'], 'state' => $t['state']])->values()->all(),
            ],
            'im' => [
                'state' => $imState,
                'best' => $bestIm === null ? null : ['master_id' => $bestIm['master_id'], 'revision_id' => $bestIm['revision_id'], 'im_number' => $bestIm['im_number'], 'revision_no' => $bestIm['revision_no']],
                'items' => $imList->sortByDesc('revision_no')->take(5)->values()->all(),
            ],
            'ipc' => [
                'state' => $ipcState,
                'total' => $ipc['total'] ?? 0,
                'active' => $ipc['active'] ?? 0,
                'last_batch_no' => $ipc['last_batch_no'] ?? null,
                'last_run_id' => $ipc['last_run_id'] ?? null,
                'last_stage' => $ipc['last_stage'] ?? null,
                'fail' => $ipc['fail'] ?? 0,
                'review' => $ipc['review'] ?? 0,
            ],
        ];
    }

    /**
     * Excel note (Korean team): Low Risk is managed separately and counted by
     * how many validations it saved. Derived, never stored:
     *  - total: FG with a Low Risk Assessment;
     *  - no_trial: of those, no submitted trial attempt;
     *  - avoided: of those, already in use (Effective IM or an IPC batch), i.e.
     *    went to production without a full trial.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{total: int, no_trial: int, avoided: int}
     */
    private function lowRisk(array $rows): array
    {
        $low = array_filter($rows, fn ($r) => $r['risk'] === 'Low');
        $noTrial = array_filter($low, fn ($r) => $r['trial']['attempts'] === 0);
        $avoided = array_filter($noTrial, fn ($r) => $r['im']['state'] === 'effective' || $r['ipc']['total'] > 0);

        return ['total' => count($low), 'no_trial' => count($noTrial), 'avoided' => count($avoided)];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, string>  $filters
     * @return list<array<string, mixed>>
     */
    private function filterBase(array $rows, array $filters): array
    {
        $q = strtoupper(trim($filters['q'] ?? ''));
        $risk = $filters['risk'] ?? '';
        $cohort = $filters['cohort'] ?? '';

        return array_values(array_filter($rows, function ($r) use ($q, $risk, $cohort) {
            if ($q !== '' && ! str_contains(strtoupper($r['fg_code'].' '.$r['name']), $q)) {
                return false;
            }
            if ($risk !== '' && $r['risk'] !== $risk) {
                return false;
            }
            if ($cohort !== '' && $r['cohort'] !== $cohort) {
                return false;
            }

            return true;
        }));
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, string>  $filters
     */
    private function matchesState(array $row, array $filters): bool
    {
        foreach (['pie', 'trial', 'im', 'ipc'] as $key) {
            $want = $filters[$key] ?? '';
            if ($want !== '' && $row[$key]['state'] !== $want) {
                return false;
            }
        }

        return true;
    }

    private function code(mixed $value): string
    {
        $code = strtoupper(trim((string) $value));

        return in_array($code, self::NO_CODE, true) ? '' : $code;
    }
}
