<?php

namespace App\Http\Controllers;

use App\Models\MasterOption;
use App\Models\Project;
use App\Models\Trial;
use App\Models\User;
use App\Models\ValidationAssessment;
use App\Services\Projects\ProjectDashboard;
use App\Services\Validation\CaseJourney;
use App\Services\Validation\DashboardDrilldown;
use App\Services\Validation\DashboardValidationOverview;
use App\Services\Validation\TrialDeleteState;
use App\Services\Work\PendingActions;
use App\Services\Work\ProjectWork;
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
        $pending = PendingActions::for($user);

        return Inertia::render('my-work', [
            'canCreateTrial' => Gate::forUser($user)->allows('create', Trial::class),
            // Single source of truth for the "Pekerjaan Saya" inbox page.
            'pending' => $pending,
            'projectWork' => ProjectWork::for($user, $pending['todo']),
        ]);
    }
}
