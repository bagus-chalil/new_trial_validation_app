<?php

namespace App\Services\Validation;

use App\Models\Trial;
use App\Models\TrialLineConfigurationReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Aggregates for the v2.0 Dashboard (worksheet "DB Validation", tab TRIAL
 * VALIDATION APPS, column AC7): NPD risk, NPD vs Improvement per status,
 * NPD product type, Line Configuration, and the Mixing view. Read-only and
 * always scoped through Trial::visibleTo() so the numbers match what the
 * viewer may open.
 */
class DashboardValidationOverview
{
    /** Stored trial status => bucket key shown on the dashboard. */
    public const STATUS_BUCKETS = [
        'In Review' => 'in_review',
        'Ready for Approval' => 'awaiting_approval',
        'Approved' => 'done',
        'Need Revision' => 'revision_required',
        'Rejected' => 'rejected',
    ];

    /**
     * @param  array{from: string, to: string}|null  $period  trials created within
     * @return array<string, mixed>
     */
    public static function build(User $user, ?array $period): array
    {
        $hasCases = Schema::hasTable('vd_cases') && Schema::hasTable('vd_case_links');

        return [
            'risk' => Schema::hasTable('vd_assessments') ? self::risk($period) : null,
            'npd' => $hasCases ? self::caseTypeStatuses($user, 'NPD', $period) : null,
            'improvement' => $hasCases ? self::caseTypeStatuses($user, 'IMP', $period) : null,
            'npdProductTypes' => $hasCases ? self::npdProductTypes($user, $period) : [],
            'lineConfig' => Schema::hasTable('trial_line_configuration_reports') ? self::lineConfig($period) : null,
            'mixing' => self::mixing($user, $period),
        ];
    }

    /**
     * @param  array{from: string, to: string}|null  $period
     * @return array{high: int, medium: int, low: int}
     */
    private static function risk(?array $period): array
    {
        $rows = DB::table('vd_assessments')
            ->whereNull('deleted_at')
            ->when($period !== null, fn ($q) => $q->whereBetween('created_at', self::range($period)))
            ->selectRaw('risk_level, COUNT(*) as c')
            ->groupBy('risk_level')
            ->pluck('c', 'risk_level');

        return [
            'high' => (int) ($rows['High'] ?? 0),
            'medium' => (int) ($rows['Medium'] ?? 0),
            'low' => (int) ($rows['Low'] ?? 0),
        ];
    }

    /**
     * Trials linked to a Case of the given type, counted per status bucket.
     * Drafts are not "diTrial" yet, so they are left out of the total.
     *
     * @param  array{from: string, to: string}|null  $period
     * @return array<string, int>
     */
    private static function caseTypeStatuses(User $user, string $caseType, ?array $period): array
    {
        $counts = self::trialsOfCaseType($user, $caseType, $period)
            ->whereIn('progress_status', array_keys(self::STATUS_BUCKETS))
            ->selectRaw('progress_status, COUNT(*) as c')
            ->groupBy('progress_status')
            ->pluck('c', 'progress_status');

        $out = ['total' => 0];
        foreach (self::STATUS_BUCKETS as $status => $key) {
            $out[$key] = (int) ($counts[$status] ?? 0);
            $out['total'] += $out[$key];
        }

        return $out;
    }

    /**
     * @param  array{from: string, to: string}|null  $period
     * @return array<int, array{label: string, count: int}>
     */
    private static function npdProductTypes(User $user, ?array $period): array
    {
        return self::trialsOfCaseType($user, 'NPD', $period)
            ->where('progress_status', '!=', 'Draft')
            ->selectRaw("COALESCE(NULLIF(product_type, ''), '-') as label, COUNT(*) as c")
            ->groupBy('label')
            ->orderByDesc('c')
            ->limit(8)
            ->toBase()
            ->get()
            ->map(fn ($r) => ['label' => (string) $r->label, 'count' => (int) $r->c])
            ->all();
    }

    /**
     * @param  array{from: string, to: string}|null  $period
     * @return Builder<Trial>
     */
    public static function trialsOfCaseType(User $user, string $caseType, ?array $period): Builder
    {
        // visibleTo() can add a join + "select distinct trials_header.*" (reviewer scope), which breaks
        // GROUP BY under only_full_group_by. Scope the ids in a subquery so callers get a clean builder.
        $visibleIds = Trial::query()
            ->visibleTo($user)
            ->createdWithin($period)
            ->whereIn('trials_header.id', DB::table('vd_case_links as l')
                ->join('vd_cases as c', 'c.id', '=', 'l.case_id')
                ->where('l.kind', 'trial')
                ->where('c.case_type', $caseType)
                ->whereNull('c.deleted_at')
                ->select('l.ref_id'))
            ->select('trials_header.id');

        return Trial::query()->whereIn('trials_header.id', $visibleIds);
    }

    /**
     * Line Configuration reports per stage of the PROD acknowledge -> PIE
     * Leader approve chain. "Bottleneck" is the side that currently holds
     * the most reports.
     *
     * @param  array{from: string, to: string}|null  $period
     * @return array<string, mixed>
     */
    private static function lineConfig(?array $period): array
    {
        $reports = TrialLineConfigurationReport::query()
            ->where(fn ($q) => $q->where('is_locked', 0)->orWhereNull('is_locked'))
            ->whereNotNull('submitted_at')
            ->when($period !== null, fn ($q) => $q->whereBetween('created_at', self::range($period)))
            ->get(['checked_prod', 'approved_pie', 'return_prod', 'submitted_at']);

        $in = ['in_review' => 0, 'awaiting_approval' => 0, 'done' => 0, 'revision_required' => 0];
        foreach ($reports as $r) {
            if ($r->return_prod) {
                $in['revision_required']++;
            } elseif ($r->checked_prod && $r->approved_pie) {
                $in['done']++;
            } elseif ($r->checked_prod) {
                $in['awaiting_approval']++;
            } else {
                $in['in_review']++;
            }
        }

        $draft = TrialLineConfigurationReport::query()
            ->where(fn ($q) => $q->where('is_locked', 0)->orWhereNull('is_locked'))
            ->whereNull('submitted_at')
            ->when($period !== null, fn ($q) => $q->whereBetween('created_at', self::range($period)))
            ->count();

        $bottleneck = null;
        if ($in['in_review'] > 0 || $in['awaiting_approval'] > 0) {
            $bottleneck = $in['in_review'] >= $in['awaiting_approval']
                ? ['department' => 'PROD', 'count' => $in['in_review']]
                : ['department' => 'PIE', 'count' => $in['awaiting_approval']];
        }

        return $in + [
            'qty' => $reports->count(),
            'draft' => $draft,
            'bottleneck' => $bottleneck,
        ];
    }

    /**
     * Mixing view: 1st-batch mixing trials (product type "Mixing") per status
     * and the machines used, plus risk and mixing type of Mixing v2 records.
     * RNI lead time has no data source yet.
     *
     * @param  array{from: string, to: string}|null  $period
     * @return array<string, mixed>
     */
    private static function mixing(User $user, ?array $period): array
    {
        // Scope the ids in a subquery: visibleTo() may add "select distinct trials_header.*" (reviewer scope),
        // which breaks GROUP BY under only_full_group_by.
        $base = fn () => self::legacyMixingTrials($user, $period);

        $counts = $base()
            ->whereIn('progress_status', array_keys(self::STATUS_BUCKETS))
            ->selectRaw('progress_status, COUNT(*) as c')
            ->groupBy('progress_status')
            ->pluck('c', 'progress_status');

        // Mixing v2 (vd_mixings, Tahap 4) counts next to the older Mixing-type trials.
        $v2 = self::mixingV2($user, $period);
        $v2Counts = $v2 === null ? collect() : (clone $v2)
            ->whereIn('progress_status', array_keys(self::STATUS_BUCKETS))
            ->selectRaw('progress_status, COUNT(*) as c')
            ->groupBy('progress_status')
            ->pluck('c', 'progress_status');

        $out = ['total' => 0];
        foreach (self::STATUS_BUCKETS as $status => $key) {
            $out[$key] = (int) ($counts[$status] ?? 0) + (int) ($v2Counts[$status] ?? 0);
            $out['total'] += $out[$key];
        }

        $machines = [];
        if ($v2 !== null) {
            foreach ((clone $v2)->where('progress_status', '!=', 'Draft')->where('mixing_machine', '!=', '')->pluck('mixing_machine') as $name) {
                $name = trim((string) $name);
                $machines[$name] = ($machines[$name] ?? 0) + 1;
            }
        }
        foreach ($base()->where('progress_status', '!=', 'Draft')->pluck('machine_used') as $used) {
            foreach ((array) $used as $name) {
                $name = trim((string) $name);
                if ($name !== '') {
                    $machines[$name] = ($machines[$name] ?? 0) + 1;
                }
            }
        }
        arsort($machines);

        // Risk and mixing type exist only on Mixing v2 records (shared ones, so Drafts do not count);
        // records made before the columns existed stay in "unrecorded".
        $risk = ['High' => 0, 'Medium' => 0, 'Low' => 0];
        $types = ['first_batch' => 0, 'pilot' => 0, 'rework' => 0];
        $unrecorded = 0;
        if ($v2 !== null && Schema::hasColumn('vd_mixings', 'risk_level')) {
            $rows = (clone $v2)->where('progress_status', '!=', 'Draft')
                ->selectRaw('risk_level, mixing_type, COUNT(*) as c')
                ->groupBy('risk_level', 'mixing_type')
                ->get();
            foreach ($rows as $row) {
                $count = (int) $row->c;
                if (isset($risk[(string) $row->risk_level])) {
                    $risk[(string) $row->risk_level] += $count;
                } else {
                    $unrecorded += $count;
                }
                if (isset($types[(string) $row->mixing_type])) {
                    $types[(string) $row->mixing_type] += $count;
                }
            }
        }
        $out['risk'] = collect($risk)->map(fn ($count, $label) => ['label' => (string) $label, 'count' => $count])->values()->all();
        $out['types'] = collect($types)->map(fn ($count, $label) => ['label' => (string) $label, 'count' => $count])->values()->all();
        $out['unrecorded'] = $unrecorded;

        $out['machines'] = collect($machines)
            ->take(8)
            ->map(fn ($count, $label) => ['label' => (string) $label, 'count' => $count])
            ->values()
            ->all();

        return $out;
    }

    /**
     * Older Mixing trials (trials_header.product_type = "Mixing") the user may see, created in the period.
     * Ids are scoped in a subquery: visibleTo() may add "select distinct trials_header.*" (reviewer scope),
     * which breaks GROUP BY under only_full_group_by.
     *
     * @param  array{from: string, to: string}|null  $period
     * @return Builder<Trial>
     */
    public static function legacyMixingTrials(User $user, ?array $period): Builder
    {
        return Trial::query()->whereIn(
            'trials_header.id',
            Trial::query()->visibleTo($user)->createdWithin($period)->where('product_type', 'Mixing')->select('trials_header.id'),
        );
    }

    /**
     * Mixing v2 records (vd_mixings) the user may see on the dashboard, created in the period;
     * null when the table does not exist.
     *
     * @param  array{from: string, to: string}|null  $period
     */
    public static function mixingV2(User $user, ?array $period): ?QueryBuilder
    {
        if (! Schema::hasTable('vd_mixings')) {
            return null;
        }

        return DB::table('vd_mixings')
            ->whereNull('deleted_at')
            ->where(fn ($w) => $w->where('progress_status', '!=', 'Draft')
                ->orWhere('created_by', $user->email)
                ->when($user->isAdmin(), fn ($x) => $x->orWhereRaw('1 = 1')))
            ->when($period !== null, fn ($q) => $q->whereBetween('created_at', self::range($period)));
    }

    /**
     * @param  array{from: string, to: string}  $period
     * @return array{0: string, 1: string}
     */
    public static function range(array $period): array
    {
        return [$period['from'].' 00:00:00', $period['to'].' 23:59:59'];
    }
}
