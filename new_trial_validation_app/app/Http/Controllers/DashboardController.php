<?php

namespace App\Http\Controllers;

use App\Models\Improvement;
use App\Models\MasterOption;
use App\Models\Project;
use App\Models\Tooling;
use App\Models\Trial;
use App\Models\TrialReview;
use App\Models\User;
use App\Models\ValidationAssessment;
use App\Services\Projects\ProjectDashboard;
use App\Services\Projects\ToolingWorkflow;
use App\Services\Validation\CaseJourney;
use App\Services\Validation\CaseToolingCodes;
use App\Services\Validation\DashboardDrilldown;
use App\Services\Validation\DashboardValidationOverview;
use App\Services\Validation\RiskAssessmentAgenda;
use App\Services\Validation\TrialDeleteState;
use App\Services\Work\PendingActions;
use App\Support\MixingQueue;
use App\Support\ToolingOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Port of the /dashboard block in the legacy app's public/index.php
 * (lines 205-219): the current user's scoped trial list (Trial::scopeVisibleTo(),
 * Fase 0) plus summary counts (Trial::summaryCounts()) and the same search
 * filters used by the trials-list pages (Trial::scopeSearch()).
 *
 * Fase 3 adds the "New Trial" button back (legacy's, and per-row Action
 * column now that trials.create/edit exist) — see TrialController.
 */
class DashboardController extends Controller
{
    public function index(Request $request, ProjectDashboard $projectDashboard): Response
    {
        $user = $request->user();

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'product_type' => trim((string) $request->query('product_type', '')),
            'validation_scope' => trim((string) $request->query('validation_scope', '')),
            'date_from' => trim((string) $request->query('date_from', '')),
            'date_to' => trim((string) $request->query('date_to', '')),
            'status' => trim((string) $request->query('status', '')),
        ];

        $trials = Trial::query()
            ->visibleTo($user)
            ->search($filters)
            ->withCount('attachments')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        $trials->getCollection()->each(function (Trial $trial) use ($user) {
            $trial->setAttribute('can_edit', Gate::forUser($user)->allows('update', $trial));
            $trial->setAttribute('can_delete', Gate::forUser($user)->allows('delete', $trial));
            $trial->setAttribute('can_archive', Gate::forUser($user)->allows('archive', $trial));
        });
        TrialDeleteState::decorate($trials->getCollection(), $user);

        $period = $this->overviewPeriod($request);

        $summary = Trial::summaryCounts($user, $period);

        $option = fn (string $type) => MasterOption::query()
            ->where('type', $type)
            ->where('is_active', 1)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->pluck('name');

        $productTypes = $option('product_type');
        $validationScopes = $option('validation_scope');

        $overview = [
            'headline' => Trial::approvalHealth($user, $summary, $period),
            'trend' => Trial::trendByMonth($user, period: $period),
            'skuTrend' => Trial::createdBySku($user, 3, $period),
            'statusBreakdown' => [
                ['status' => 'Draft', 'count' => $summary['draft']],
                ['status' => 'In Review', 'count' => $summary['in_review']],
                ['status' => 'Ready for Approval', 'count' => $summary['ready']],
                ['status' => 'Need Revision', 'count' => $summary['need_revision']],
                ['status' => 'Approved', 'count' => $summary['approved']],
                ['status' => 'Rejected', 'count' => $summary['rejected']],
            ],
            'productTypeBreakdown' => Trial::productTypeBreakdown($user, period: $period),
            'productTypePie' => Trial::productTypeBreakdown($user, 3, $period),
            'departmentPending' => Trial::pendingReviewsByDepartment($user, $period),
        ];

        $leadTime = Schema::hasTable('vd_case_links') && Schema::hasTable('vd_trial_meta')
            ? CaseJourney::realizedLeadTimeKpi($period)
            : null;

        return Inertia::render('dashboard', [
            'validationOverview' => DashboardValidationOverview::build($user, $period),
            // Risk drill-down lists Assessments (piloting feedback #2).
            'canDrillAssessments' => Gate::forUser($user)->allows('viewAny', ValidationAssessment::class),
            // Last dashboard tab: ?tab= first, then the dashboard_tab cookie (set by the page), else Fillpack.
            'initialTab' => collect([$request->query('tab'), $request->cookie('dashboard_tab')])
                ->first(fn ($t) => in_array($t, ['project', 'fillpack', 'mixing'], true), 'fillpack'),
            'leadTime' => $leadTime,
            'trials' => $trials,
            'filters' => $filters,
            'productTypes' => $productTypes,
            'validationScopes' => $validationScopes,
            'summary' => $summary,
            'overview' => $overview,
            'projectOverview' => Gate::forUser($user)->allows('viewAny', Project::class) ? $projectDashboard->overview($user) : null,
            'period' => [
                'from' => $period['from'] ?? '',
                'to' => $period['to'] ?? '',
            ],
        ]);
    }

    /**
     * Piloting feedback #2: the SKUs behind one category of a dashboard chart,
     * scoped like the chart itself (visibleTo + the active overview period).
     */
    public function drilldown(Request $request): JsonResponse
    {
        $chart = (string) $request->query('chart', '');
        $value = trim((string) $request->query('value', ''));

        abort_unless(in_array($chart, DashboardDrilldown::CHARTS, true) && $value !== '', 404);

        $result = DashboardDrilldown::build($request->user(), $chart, $value, $this->overviewPeriod($request));
        abort_if($result === null, 404);

        return response()->json($result);
    }

    /**
     * The overview period (KPIs, summary cards, charts) — trials *created*
     * between `period_from` and `period_to` (Y-m-d, inclusive). Deliberately
     * separate from the trial list's own date_from/date_to filters, which
     * filter on validation_date. Returns null ("all time") unless both ends
     * are valid dates; a reversed range is swapped rather than rejected.
     *
     * @return array{from: string, to: string}|null
     */
    private function overviewPeriod(Request $request): ?array
    {
        $from = trim((string) $request->query('period_from', ''));
        $to = trim((string) $request->query('period_to', ''));

        $valid = fn (string $d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1 && strtotime($d) !== false;
        if (! $valid($from) || ! $valid($to)) {
            return null;
        }

        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return ['from' => $from, 'to' => $to];
    }

    public function myWork(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('my-work', [
            'canCreateTrial' => Gate::forUser($user)->allows('create', Trial::class),
            'myWork' => $this->myWorkData($user),
            // Single source of truth for the "Pekerjaan Saya" inbox page.
            'pending' => PendingActions::for($user),
        ]);
    }

    /**
     * "My Work" — a personalized, additive slice of the dashboard: trials
     * this user owns, reviews/approvals specifically waiting on them, and a
     * short recent-activity trail. Deliberately narrower than the shared
     * queue-visibility scopes (Trial::scopeAwaitingApprovalFor(),
     * ReviewController::index()'s department scope) used elsewhere — this
     * only surfaces what's really this user's to act on, not everything
     * they're merely allowed to see.
     *
     * 2026-09-11 (direct user request): own trials used to be one flat
     * "Trial Saya" bucket (any non-finished status), which didn't say
     * whether the user actually had to do anything. Split into three so
     * every trial answers "what's my action here?": draftTrials (still
     * being written — the owner needs to continue the wizard),
     * needsRevisionTrials (bounced back by the approver — the owner needs
     * to fix and resubmit), and inProgressTrials (In Review / Ready for
     * Approval — genuinely nothing for the owner to do but wait, kept
     * separate and clearly informational rather than mixed in as if it
     * needed action too).
     *
     * @return array<string, mixed>
     */
    private function myWorkData(User $user): array
    {
        $ownTrials = fn () => Trial::query()
            ->whereNull('deleted_at')
            ->whereRaw('LOWER(TRIM(created_by)) = ?', [strtolower(trim($user->email))]);

        $draftQuery = $ownTrials()->where('progress_status', 'Draft');
        $draftTrials = (clone $draftQuery)->withCount('attachments')->orderByDesc('updated_at')->limit(5)->get();
        $draftTrialsTotal = (clone $draftQuery)->count();

        $needsRevisionQuery = $ownTrials()->where('progress_status', 'Need Revision');
        $needsRevisionTrials = (clone $needsRevisionQuery)->orderByDesc('updated_at')->limit(5)->get();
        $needsRevisionTrialsTotal = (clone $needsRevisionQuery)->count();

        $inProgressQuery = $ownTrials()->whereIn('progress_status', ['In Review', 'Ready for Approval']);
        $inProgressTrials = (clone $inProgressQuery)->orderByDesc('updated_at')->limit(5)->get();
        $inProgressTrialsTotal = (clone $inProgressQuery)->count();

        $pendingReviews = collect();
        $pendingReviewsTotal = 0;
        $recentlyReviewed = collect();
        if ($user->isReviewer()) {
            $reviewQuery = TrialReview::query()
                ->join('trials_header as h', 'h.id', '=', 'trials_review.trial_id')
                ->where('h.progress_status', 'In Review')
                ->whereNull('h.deleted_at')
                ->whereRaw('trials_review.review_round = h.revision_no + 1')
                ->where('trials_review.status', 'Pending')
                ->visibleToReviewer($user);

            $pendingReviewsTotal = (clone $reviewQuery)->count();
            $pendingReviews = (clone $reviewQuery)
                ->orderByDesc('trials_review.id')
                ->limit(5)
                ->get(['trials_review.id', 'trials_review.trial_id', 'trials_review.department', 'h.trial_code', 'h.product_name', 'h.product_type']);

            $recentlyReviewed = TrialReview::query()
                ->where('reviewer_email', $user->email)
                ->where('status', 'Reviewed')
                ->whereNotNull('reviewed_at')
                ->with('trial:id,trial_code,product_name')
                ->orderByDesc('reviewed_at')
                ->limit(3)
                ->get();
        }

        // Mixing items waiting on this user (policy-scoped, same rule as the queues).
        $mixingReviews = MixingQueue::forReview($user);
        $mixingApprovals = MixingQueue::forApproval($user);

        $pendingApprovals = collect();
        $pendingApprovalsTotal = 0;
        $recentlyDecided = collect();
        if ($user->canApproveTrials()) {
            $approvalQuery = Trial::query()
                ->where('progress_status', 'Ready for Approval')
                ->whereNull('deleted_at')
                ->where('approver_user_id', $user->id);

            $pendingApprovalsTotal = (clone $approvalQuery)->count();
            $pendingApprovals = (clone $approvalQuery)
                ->orderByDesc('updated_at')
                ->limit(5)
                ->get(['id', 'trial_code', 'product_name', 'product_type', 'updated_at']);

            $recentlyDecided = Trial::query()
                ->where('approver_user_id', $user->id)
                ->whereNotNull('final_decision')
                ->whereNull('deleted_at')
                ->orderByDesc('updated_at')
                ->limit(3)
                ->get(['id', 'trial_code', 'product_name', 'final_decision', 'updated_at']);
        }

        // Projects module: own active projects and own/pending improvements.
        $ownProjectQuery = Project::query()
            ->whereNull('deleted_at')
            // Only the PIE unit works with projects; everybody else gets an empty list.
            ->when(! Gate::forUser($user)->allows('viewAny', Project::class), fn ($q) => $q->whereRaw('1 = 0'))
            ->where('status', '!=', 'Completed')
            ->where(fn ($q) => $q->where('pic_user_id', $user->id)->orWhere('created_by_user_id', $user->id));
        $myProjectsTotal = (clone $ownProjectQuery)->count();
        $myProjects = (clone $ownProjectQuery)->orderBy('end_date')->orderBy('id')->limit(5)
            ->get(['id', 'name', 'code', 'status', 'progress', 'end_date']);

        $ownImprovementQuery = Improvement::query()
            ->whereNull('deleted_at')
            ->where('submitted_by_user_id', $user->id)
            ->whereIn('status', ['Baru', 'Review PI', 'Menunggu Data']);
        $myImprovementsTotal = (clone $ownImprovementQuery)->count();
        $myImprovements = (clone $ownImprovementQuery)->orderByDesc('id')->limit(5)
            ->get(['id', 'title', 'status']);

        $piReviewQuery = Improvement::query()
            ->whereNull('deleted_at')
            ->whereIn('status', ['Baru', 'Review PI']);
        $canReviewImprovements = Gate::forUser($user)->allows('review', new Improvement);
        $improvementsToReviewTotal = $canReviewImprovements ? (clone $piReviewQuery)->count() : 0;

        // Check Tooling: open requests waiting on a step this user's role can take.
        $myToolingRows = Tooling::query()
            ->visibleTo($user)
            ->whereNull('deleted_at')
            ->whereNotIn('status', ToolingOptions::FINAL_STATUSES)
            ->with('approvals')
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->map(fn (Tooling $t) => ['tooling' => $t, 'action' => ToolingWorkflow::pendingActionFor($t, $user)])
            ->filter(fn (array $row) => $row['action'] !== null)
            ->values();

        // Check Tooling forms per trial (through its Case), one query batch for every card.
        $toolingsByTrial = CaseToolingCodes::linksForTrials(array_values(array_unique(array_map('intval', [
            ...$draftTrials->pluck('id')->all(),
            ...$needsRevisionTrials->pluck('id')->all(),
            ...$inProgressTrials->pluck('id')->all(),
            ...$pendingReviews->pluck('trial_id')->all(),
            ...$pendingApprovals->pluck('id')->all(),
        ]))));

        $trialSummary = fn (Trial $t) => [
            'id' => $t->id,
            'trial_code' => $t->trial_code,
            'product_name' => $t->product_name,
            'product_type' => $t->product_type,
            'toolings' => $toolingsByTrial[$t->id] ?? [],
            'progress_status' => $t->progress_status,
            'current_step' => $t->current_step,
            'pending_with' => $t->pending_with,
        ];

        $draftTrialSummary = fn (Trial $t) => [
            ...$trialSummary($t),
            'can_delete' => Gate::forUser($user)->allows('delete', $t),
        ];

        return [
            'myProjects' => $myProjects->map(fn (Project $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'code' => $p->code,
                'status' => $p->status,
                'progress' => $p->progress,
                'end_date' => $p->end_date?->format('Y-m-d'),
            ])->values(),
            'myProjectsTotal' => $myProjectsTotal,
            'myImprovements' => $myImprovements->map(fn (Improvement $i) => [
                'id' => $i->id,
                'title' => $i->title,
                'status' => $i->status,
            ])->values(),
            'myImprovementsTotal' => $myImprovementsTotal,
            'myToolings' => $myToolingRows->take(5)->map(fn (array $row) => [
                'id' => $row['tooling']->id,
                'npd_no' => $row['tooling']->npd_no,
                'product_name' => $row['tooling']->product_name,
                'status' => $row['tooling']->status,
                'action' => $row['action'],
                'due_date' => $row['tooling']->due_date?->toDateString(),
            ])->values(),
            'myToolingsTotal' => $myToolingRows->count(),
            'riskWaiting' => array_slice(RiskAssessmentAgenda::waitingFor($user), 0, 50),
            'canReviewImprovements' => $canReviewImprovements,
            'improvementsToReviewTotal' => $improvementsToReviewTotal,
            'draftTrials' => $draftTrials->map($draftTrialSummary)->values(),
            'draftTrialsTotal' => $draftTrialsTotal,
            'needsRevisionTrials' => $needsRevisionTrials->map($trialSummary)->values(),
            'needsRevisionTrialsTotal' => $needsRevisionTrialsTotal,
            'inProgressTrials' => $inProgressTrials->map($trialSummary)->values(),
            'inProgressTrialsTotal' => $inProgressTrialsTotal,
            'pendingReviews' => $pendingReviews->map(fn (TrialReview $r) => [
                'id' => $r->id,
                'trial_id' => $r->trial_id,
                'trial_code' => $r->getAttribute('trial_code'),
                'product_name' => $r->getAttribute('product_name'),
                'product_type' => $r->getAttribute('product_type'),
                'toolings' => $toolingsByTrial[$r->trial_id] ?? [],
                'department' => $r->department,
            ])->values(),
            'pendingReviewsTotal' => $pendingReviewsTotal,
            'mixingReviews' => array_slice($mixingReviews, 0, 5),
            'mixingReviewsTotal' => count($mixingReviews),
            'mixingApprovals' => array_slice($mixingApprovals, 0, 5),
            'mixingApprovalsTotal' => count($mixingApprovals),
            'recentlyReviewed' => $recentlyReviewed->map(fn (TrialReview $r) => [
                'id' => $r->id,
                'trial_id' => $r->trial_id,
                'trial_code' => $r->trial?->trial_code,
                'product_name' => $r->trial?->product_name,
                'reviewed_at' => $r->reviewed_at?->toDateTimeString(),
            ])->values(),
            'pendingApprovals' => $pendingApprovals->map(fn (Trial $t) => [
                'id' => $t->id,
                'trial_code' => $t->trial_code,
                'product_name' => $t->product_name,
                'product_type' => $t->product_type,
                'toolings' => $toolingsByTrial[$t->id] ?? [],
            ])->values(),
            'pendingApprovalsTotal' => $pendingApprovalsTotal,
            'recentlyDecided' => $recentlyDecided->map(fn (Trial $t) => [
                'id' => $t->id,
                'trial_code' => $t->trial_code,
                'product_name' => $t->product_name,
                'final_decision' => $t->final_decision,
            ])->values(),
        ];
    }
}
