<?php

namespace App\Services\Validation;

use App\Models\Trial;
use App\Models\User;
use App\Models\ValidationAssessment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

/**
 * Piloting feedback #2: clicking a category in a dashboard chart lists the SKUs
 * behind that number. Every chart's list is built from the same scoped query as
 * its count (Trial::visibleTo + the dashboard period), so the list and the chart
 * can never disagree. Read-only.
 *
 * Records (trials, Mixing v2 records, Assessments) are grouped per SKU: the FG
 * code when known, else the product name.
 */
class DashboardDrilldown
{
    /** Chart keys the dashboard may ask for. */
    public const CHARTS = [
        'packaging_type',
        'packaging_type_share',
        'status',
        'department_pending',
        'npd_packaging_type',
        'npd_status',
        'imp_status',
        'risk',
        'mixing_status',
        'mixing_machine',
        'mixing_risk',
        'mixing_type',
    ];

    /** Backend catch-all bucket of Trial::productTypeBreakdown(). */
    private const OTHER_BUCKET = 'Lainnya';

    private const MAX_ROWS = 500;

    /** FG code values typed when the code is not known yet (lower case). */
    private const PLACEHOLDER_FG_CODES = ['n/a', 'na', '-', 'tbd', '0'];

    /**
     * @param  array{from: string, to: string}|null  $period
     * @return array{records: int, skus: int, truncated: bool, rows: list<array<string, mixed>>}|null null when the chart/value is not allowed for this user
     */
    public static function build(User $user, string $chart, string $value, ?array $period): ?array
    {
        $records = match ($chart) {
            'packaging_type' => self::packagingType($user, $value, 6, $period),
            'packaging_type_share' => self::packagingType($user, $value, 3, $period),
            'status' => self::trialRecords(self::status($user, $value, $period)),
            'department_pending' => self::departmentPending($user, $value, $period),
            'npd_packaging_type' => self::npdPackagingType($user, $value, $period),
            'npd_status' => self::caseStatus($user, 'NPD', $value, $period),
            'imp_status' => self::caseStatus($user, 'IMP', $value, $period),
            'risk' => self::risk($user, $value, $period),
            'mixing_status' => self::mixingStatus($user, $value, $period),
            'mixing_machine' => self::mixingMachine($user, $value, $period),
            'mixing_risk' => self::mixingV2Column($user, 'risk_level', $value, $period),
            'mixing_type' => self::mixingV2Column($user, 'mixing_type', $value, $period),
            default => null,
        };

        if ($records === null) {
            return null;
        }

        $rows = self::groupPerSku($records);

        return [
            'records' => count($records),
            'skus' => count($rows),
            'truncated' => count($rows) > self::MAX_ROWS,
            'rows' => array_slice($rows, 0, self::MAX_ROWS),
        ];
    }

    /**
     * @param  array{from: string, to: string}|null  $period
     * @return array<int, array<string, mixed>>
     */
    private static function packagingType(User $user, string $value, int $top, ?array $period): array
    {
        $query = Trial::query()->visibleTo($user)->createdWithin($period)->where('trials_header.product_type', '!=', 'Mixing');

        if ($value === self::OTHER_BUCKET) {
            $shown = collect(Trial::productTypeBreakdown($user, $top, $period))
                ->pluck('label')
                ->reject(fn ($label) => $label === self::OTHER_BUCKET)
                ->all();
            $query->whereNotIn('trials_header.product_type', $shown);
        } else {
            $query->where('trials_header.product_type', $value);
        }

        return self::trialRecords($query);
    }

    /**
     * Same buckets as Trial::summaryCounts(): "Rejected" also covers a rejected final decision.
     *
     * @param  array{from: string, to: string}|null  $period
     * @return Builder<Trial>|null
     */
    private static function status(User $user, string $value, ?array $period): ?Builder
    {
        $statuses = ['Draft', 'In Review', 'Ready for Approval', 'Need Revision', 'Approved', 'Rejected'];
        if (! in_array($value, $statuses, true)) {
            return null;
        }

        $query = Trial::query()->visibleTo($user)->createdWithin($period);

        return $value === 'Rejected'
            ? $query->where(fn (Builder $q) => $q->where('trials_header.progress_status', 'Rejected')
                ->orWhere('trials_header.final_decision', 'Rejected'))
            : $query->where('trials_header.progress_status', $value);
    }

    /**
     * Trials whose review by this department is Pending in the current round
     * (Trial::pendingReviewsByDepartment()).
     *
     * @param  array{from: string, to: string}|null  $period
     * @return array<int, array<string, mixed>>|null
     */
    private static function departmentPending(User $user, string $value, ?array $period): ?array
    {
        if (! in_array($value, User::reviewerDepartmentCodes(), true)) {
            return null;
        }

        $raw = User::expandReviewDepartmentAliases([$value]);
        $visibleIds = Trial::query()->visibleTo($user)->createdWithin($period)->select('trials_header.id');

        $query = Trial::query()
            ->whereIn('trials_header.id', $visibleIds)
            ->whereExists(fn ($q) => $q->select(DB::raw(1))
                ->from('trials_review as r')
                ->whereColumn('r.trial_id', 'trials_header.id')
                ->where('r.status', 'Pending')
                ->whereColumn('r.review_round', DB::raw('trials_header.revision_no + 1'))
                ->whereIn(DB::raw('UPPER(TRIM(r.department))'), $raw));

        return self::trialRecords($query);
    }

    /**
     * @param  array{from: string, to: string}|null  $period
     * @return array<int, array<string, mixed>>|null
     */
    private static function npdPackagingType(User $user, string $value, ?array $period): ?array
    {
        if (! self::hasCases()) {
            return null;
        }

        $query = DashboardValidationOverview::trialsOfCaseType($user, 'NPD', $period)
            ->where('progress_status', '!=', 'Draft');

        // The chart shows "-" for a blank packaging type.
        $value === '-'
            ? $query->where(fn (Builder $q) => $q->whereNull('product_type')->orWhere('product_type', ''))
            : $query->where('product_type', $value);

        return self::trialRecords($query);
    }

    /**
     * @param  array{from: string, to: string}|null  $period
     * @return array<int, array<string, mixed>>|null
     */
    private static function caseStatus(User $user, string $caseType, string $bucket, ?array $period): ?array
    {
        $status = array_search($bucket, DashboardValidationOverview::STATUS_BUCKETS, true);
        if (! self::hasCases() || $status === false) {
            return null;
        }

        return self::trialRecords(
            DashboardValidationOverview::trialsOfCaseType($user, $caseType, $period)->where('progress_status', $status),
        );
    }

    /**
     * Assessments per risk level (the dashboard's NPD risk card). Only for users who may open the register.
     *
     * @param  array{from: string, to: string}|null  $period
     * @return array<int, array<string, mixed>>|null
     */
    private static function risk(User $user, string $value, ?array $period): ?array
    {
        if (! Schema::hasTable('vd_assessments')
            || ! in_array($value, ['High', 'Medium', 'Low'], true)
            || ! Gate::forUser($user)->allows('viewAny', ValidationAssessment::class)) {
            return null;
        }

        $hasExtras = Schema::hasTable('vd_assessment_extras');

        $rows = DB::table('vd_assessments as a')
            ->leftJoin('vd_cases as c', 'c.id', '=', 'a.case_id')
            ->leftJoin('products as p', 'p.id', '=', 'a.product_id')
            ->when($hasExtras, fn ($q) => $q->leftJoin('vd_assessment_extras as x', 'x.assessment_id', '=', 'a.id'))
            ->whereNull('a.deleted_at')
            ->when($period !== null, fn ($q) => $q->whereBetween('a.created_at', DashboardValidationOverview::range($period)))
            ->where('a.risk_level', $value)
            ->get(array_merge(
                ['a.id', 'a.product_name', 'a.packaging_type', 'a.risk_level', 'a.receive_date', 'a.created_at', 'c.case_no', 'p.product_name as master_name', 'p.finish_good_code'],
                $hasExtras ? ['x.fg_code', 'x.sku_name'] : [],
            ));

        return $rows->map(fn ($r) => [
            'kind' => 'assessment',
            'fg_code' => trim((string) (($r->fg_code ?? null) ?: $r->finish_good_code)),
            'name' => trim((string) (($r->sku_name ?? null) ?: ($r->master_name ?: $r->product_name))),
            'packaging_type' => (string) $r->packaging_type,
            'code' => (string) ($r->case_no ?? ''),
            'url' => route('validation.assessments.index', ['q' => (string) ($r->case_no ?? '')], false),
            'status' => (string) $r->risk_level,
            'date' => $r->receive_date ? substr((string) $r->receive_date, 0, 10) : null,
            'created_at' => (string) $r->created_at,
        ])->values()->all();
    }

    /**
     * Older Mixing trials plus Mixing v2 records with the status bucket.
     *
     * @param  array{from: string, to: string}|null  $period
     * @return array<int, array<string, mixed>>|null
     */
    private static function mixingStatus(User $user, string $bucket, ?array $period): ?array
    {
        $status = array_search($bucket, DashboardValidationOverview::STATUS_BUCKETS, true);
        if ($status === false) {
            return null;
        }

        $records = self::trialRecords(DashboardValidationOverview::legacyMixingTrials($user, $period)->where('progress_status', $status));
        $v2 = DashboardValidationOverview::mixingV2($user, $period);
        if ($v2 !== null) {
            $records = array_merge($records ?? [], self::mixingRecords($v2->where('progress_status', $status)));
        }

        return $records;
    }

    /**
     * @param  array{from: string, to: string}|null  $period
     * @return array<int, array<string, mixed>>
     */
    private static function mixingMachine(User $user, string $value, ?array $period): array
    {
        $value = trim($value);
        $records = [];

        $v2 = DashboardValidationOverview::mixingV2($user, $period);
        if ($v2 !== null) {
            $records = self::mixingRecords($v2->where('progress_status', '!=', 'Draft')->whereRaw('TRIM(mixing_machine) = ?', [$value]));
        }

        // machine_used is a JSON list on older Mixing trials: narrow with LIKE, then match exactly in PHP.
        $legacy = DashboardValidationOverview::legacyMixingTrials($user, $period)
            ->where('progress_status', '!=', 'Draft')
            ->where('machine_used', 'like', '%'.addcslashes($value, '%_\\').'%')
            ->get()
            ->filter(fn (Trial $t) => in_array($value, array_map(fn ($m) => trim((string) $m), (array) $t->machine_used), true));

        return array_merge($records, $legacy->map(fn (Trial $t) => self::trialRecord($t))->values()->all());
    }

    /**
     * @param  array{from: string, to: string}|null  $period
     * @return array<int, array<string, mixed>>|null
     */
    private static function mixingV2Column(User $user, string $column, string $value, ?array $period): ?array
    {
        $allowed = $column === 'risk_level' ? ['High', 'Medium', 'Low'] : ['first_batch', 'pilot', 'rework'];
        $v2 = DashboardValidationOverview::mixingV2($user, $period);
        if ($v2 === null || ! in_array($value, $allowed, true) || ! Schema::hasColumn('vd_mixings', $column)) {
            return null;
        }

        return self::mixingRecords($v2->where('progress_status', '!=', 'Draft')->where($column, $value));
    }

    /**
     * @param  Builder<Trial>|null  $query
     * @return array<int, array<string, mixed>>|null
     */
    private static function trialRecords(?Builder $query): ?array
    {
        if ($query === null) {
            return null;
        }

        return $query->get()->map(fn (Trial $t) => self::trialRecord($t))->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private static function trialRecord(Trial $t): array
    {
        return [
            'kind' => 'trial',
            'fg_code' => trim((string) $t->finish_good_code),
            'name' => trim((string) $t->product_name),
            'packaging_type' => (string) $t->product_type,
            'code' => (string) $t->trial_code,
            'url' => route('trials.report.show', $t->id, false),
            'status' => (string) $t->progress_status,
            'date' => $t->validation_date ? substr((string) $t->getRawOriginal('validation_date'), 0, 10) : null,
            'created_at' => (string) $t->getRawOriginal('created_at'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function mixingRecords(QueryBuilder $query): array
    {
        // No join here: the dashboard base query filters on unqualified columns (deleted_at, ...).
        $mixings = $query->get(['id', 'mixing_code', 'product_id', 'product_name', 'product_type', 'progress_status', 'mixing_date', 'created_at']);
        $fgCodes = DB::table('products')
            ->whereIn('id', $mixings->pluck('product_id')->filter()->unique()->all())
            ->pluck('finish_good_code', 'id');

        return $mixings
            ->map(fn ($m) => [
                'kind' => 'mixing',
                'fg_code' => trim((string) ($fgCodes[$m->product_id] ?? '')),
                'name' => trim((string) $m->product_name),
                'packaging_type' => (string) $m->product_type,
                'code' => (string) $m->mixing_code,
                'url' => route('mixings.show', $m->id, false),
                'status' => (string) $m->progress_status,
                'date' => $m->mixing_date ? substr((string) $m->mixing_date, 0, 10) : null,
                'created_at' => (string) $m->created_at,
            ])->values()->all();
    }

    /**
     * One row per SKU (FG code, else name): how many records, and the newest one.
     *
     * @param  array<int, array<string, mixed>>  $records
     * @return array<int, array<string, mixed>>
     */
    private static function groupPerSku(array $records): array
    {
        $groups = [];
        foreach ($records as $r) {
            // Placeholder FG codes ("N/A", "-") are not a real SKU: group those by name.
            if (in_array(mb_strtolower($r['fg_code']), self::PLACEHOLDER_FG_CODES, true)) {
                $r['fg_code'] = '';
            }
            $key = $r['fg_code'] !== '' ? 'fg:'.mb_strtolower($r['fg_code']) : 'name:'.mb_strtolower($r['name'] !== '' ? $r['name'] : '-');
            $groups[$key][] = $r;
        }

        $rows = [];
        foreach ($groups as $items) {
            usort($items, fn ($a, $b) => strcmp((string) $b['created_at'], (string) $a['created_at']));
            $latest = $items[0];
            $name = collect($items)->pluck('name')->first(fn ($n) => $n !== '') ?? '';
            $rows[] = [
                'fg_code' => $latest['fg_code'] !== '' ? $latest['fg_code'] : null,
                'name' => $name !== '' ? $name : '-',
                'packaging_type' => $latest['packaging_type'] !== '' ? $latest['packaging_type'] : null,
                'count' => count($items),
                'latest' => [
                    'kind' => $latest['kind'],
                    'code' => $latest['code'],
                    'url' => $latest['url'],
                    'status' => $latest['status'],
                    'date' => $latest['date'],
                ],
            ];
        }

        usort($rows, fn ($a, $b) => [$b['count'], $a['name']] <=> [$a['count'], $b['name']]);

        return $rows;
    }

    private static function hasCases(): bool
    {
        return Schema::hasTable('vd_cases') && Schema::hasTable('vd_case_links');
    }
}
