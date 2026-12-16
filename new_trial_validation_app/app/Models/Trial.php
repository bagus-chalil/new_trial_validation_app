<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Legacy `trials_header` table — the core "trial" record. Minimal stub for
 * now (see App\Policies\TrialPolicy for the row-level authorization this
 * exists to support); Fase 3 (Inti workflow trial) will flesh out the rest
 * of the workflow (weighing, results, attachments, reviews).
 *
 * @property int $id
 * @property string $trial_code
 * @property int|null $product_id
 * @property string $product_name
 * @property string $product_type
 * @property string $progress_status
 * @property string|null $final_decision
 * @property int $revision_no
 * @property int|null $approver_user_id
 * @property string|null $created_by
 * @property string|null $approved_by
 * @property Carbon|null $approved_at
 * @property string|null $rejected_by
 * @property Carbon|null $rejected_at
 * @property string|null $approval_comment
 * @property string|null $pending_with
 * @property Carbon|null $validation_date
 * @property array<int, string>|null $validation_scope
 * @property array<int, string>|null $machine_used
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property int|null $deleted_by
 * @property Carbon|null $archived_at
 * @property int|null $archived_by
 */
#[Fillable([
    'trial_code', 'product_id', 'product_name', 'finish_good_code', 'product_type',
    'validation_date', 'validation_category', 'risk_level', 'validation_scope',
    'machine_used', 'estimate_qty', 'batch_number', 'bulk_code', 'support_team',
    'initiated_person_team', 'reason', 'bom', 'current_step', 'progress_status',
    'pending_with', 'final_decision', 'revision_no', 'approved_by', 'approved_at',
    'rejected_by', 'rejected_at', 'approval_comment', 'approver_user_id', 'created_by',
])]
class Trial extends Model
{
    protected $table = 'trials_header';

    const UPDATED_AT = 'updated_at';

    const CREATED_AT = 'created_at';

    /** @var list<string> */
    protected $appends = ['is_legacy'];

    protected function casts(): array
    {
        return [
            'validation_date' => 'date:Y-m-d',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'deleted_at' => 'datetime',
            'archived_at' => 'datetime',
            'validation_scope' => 'array',
            'machine_used' => 'array',
            'estimate_qty' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /**
     * @return HasMany<TrialReview, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(TrialReview::class, 'trial_id');
    }

    /**
     * @return HasMany<TrialEditPermission, $this>
     */
    public function editPermissions(): HasMany
    {
        return $this->hasMany(TrialEditPermission::class, 'trial_id');
    }

    /**
     * Read-only — see App\Models\TrialResult's doc comment. Writes go
     * through DB::table('trials_results')->upsert().
     *
     * @return HasMany<TrialResult, $this>
     */
    public function results(): HasMany
    {
        return $this->hasMany(TrialResult::class, 'trial_id');
    }

    /**
     * @return HasMany<TrialWeighing, $this>
     */
    public function weighings(): HasMany
    {
        return $this->hasMany(TrialWeighing::class, 'trial_id');
    }

    /**
     * @return HasMany<TrialAttachmentFile, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(TrialAttachmentFile::class, 'trial_id');
    }

    /**
     * @return HasMany<TrialAdditionalAttachment, $this>
     */
    public function additionalAttachments(): HasMany
    {
        return $this->hasMany(TrialAdditionalAttachment::class, 'trial_id');
    }

    /**
     * The one *editable* Line Configuration Report row (is_locked=false) —
     * see TrialLineConfigurationReport's doc comment on versioning. Historical
     * (Returned-then-superseded) versions are lineConfigurationReportVersions()
     * below.
     *
     * @return HasOne<TrialLineConfigurationReport, $this>
     */
    public function lineConfigurationReport(): HasOne
    {
        return $this->hasOne(TrialLineConfigurationReport::class, 'trial_id')->where('is_locked', false);
    }

    /**
     * Locked, read-only, download-only historical versions, newest first.
     *
     * @return HasMany<TrialLineConfigurationReport, $this>
     */
    public function lineConfigurationReportVersions(): HasMany
    {
        return $this->hasMany(TrialLineConfigurationReport::class, 'trial_id')
            ->where('is_locked', true)
            ->orderByDesc('version');
    }

    /**
     * Named `deletedByUser` (not `deletedBy`) so JSON serialization keys it
     * as `deleted_by_user` — Eloquent's toArray() otherwise collides a
     * loaded relation's snake_case key with the raw `deleted_by` column
     * (foreign key id) of the same name, and the relation would silently
     * win, hiding the id from any consumer that still wants it.
     *
     * @return BelongsTo<User, $this>
     */
    public function deletedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * Not named archivedBy for the same toArray()-collision reason as
     * deletedByUser() above.
     *
     * @return BelongsTo<User, $this>
     */
    public function archivedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    /**
     * Archive is a separate, non-deletion concept from delete (see
     * TrashController's doc comment) — ported from ipc_app's
     * IpcBatch::isArchivable()/archived_at pattern per direct user request
     * (2026-10-06): only a trial that has reached a final decision is
     * eligible, since archiving an active Draft/In Review/Ready for Approval
     * trial would hide something still in progress, not something finished
     * and just cluttering the list.
     */
    public function isArchivable(): bool
    {
        return in_array($this->progress_status, ['Approved', 'Rejected'], true)
            || $this->final_decision === 'Rejected';
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * Trials created before the new app took over (config trials.legacy_cutoff)
     * came from the legacy app's data transfer — flagged in the UI so users
     * know they carry legacy-era data (old department codes, no approver, ...).
     * Derived from created_at, so nothing is written to the shared table.
     */
    public function cameFromLegacyApp(): bool
    {
        $cutoff = config('trials.legacy_cutoff');

        return $cutoff && $this->created_at !== null && $this->created_at->lt(Carbon::parse($cutoff));
    }

    /**
     * @return Attribute<bool, never>
     */
    protected function isLegacy(): Attribute
    {
        return Attribute::get(fn () => $this->cameFromLegacyApp());
    }

    /**
     * Matches legacy admin_trash's `u_creator.email=h.created_by` join —
     * `created_by` stores the creating user's email, not their id.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'email');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_user_id');
    }

    public function currentReviewRound(): int
    {
        return (int) $this->revision_no + 1;
    }

    /**
     * Whether any trials_review row for this trial's current round has moved
     * past Pending — i.e. at least one department has already submitted its
     * review. Drives TrialPolicy::update()'s In Review edit window: the
     * owner may still fix a mistake while every department is untouched, but
     * once one has reviewed, further edits are blocked so a later change
     * can't silently invalidate a review already submitted against older data.
     */
    public function currentRoundReviewStarted(): bool
    {
        return $this->reviews()
            ->where('review_round', $this->currentReviewRound())
            ->where('status', '!=', 'Pending')
            ->exists();
    }

    /**
     * Per-department review pivot for this trial's current review round —
     * factors out the inline computation legacy repeats in both report.php
     * and report_department_review.php (public/index.php:281-308). Every
     * known reviewer department gets an entry, defaulting to N/A when no
     * trials_review row exists for it in the current round.
     *
     * @return array<string, array{status: string, review: TrialReview|null}>
     */
    public function reviewStatusByDepartment(): array
    {
        $round = $this->currentReviewRound();

        $reviews = $this->reviews()
            ->where('review_round', $round)
            ->with('reviewer:id,name,email')
            ->get()
            ->keyBy(fn (TrialReview $r) => User::normalizeReviewDepartment($r->department));

        $result = [];
        foreach (User::reviewerDepartmentCodes() as $dept) {
            $review = $reviews->get(User::normalizeReviewDepartment($dept));
            $result[$dept] = [
                'status' => $review->status ?? 'N/A',
                'review' => $review,
            ];
        }

        return $result;
    }

    /**
     * Row-level visibility scope — port of scoped_trials_parts() in the
     * legacy app/bootstrap.php. Restricts $query to trials $user is allowed
     * to see at all; App\Policies\TrialPolicy::view() makes the same call
     * for a single already-loaded trial.
     *
     * $statusGroup mirrors the legacy status-group filters used by list
     * pages (approved/in-review/need-revision/rejected/waiting/draft).
     * List-page search filters (q, product_type, etc.) are NOT part of this
     * scope — those aren't authorization, they belong in the controller
     * that builds the trials list (Fase 2).
     *
     * @param  Builder<Trial>  $query
     * @return Builder<Trial>
     */
    public function scopeVisibleTo(Builder $query, User $user, ?string $statusGroup = null): Builder
    {
        if ($user->isReviewer() && ! $user->isStaff() && ! $user->canApproveTrials()) {
            $departments = User::expandReviewDepartmentAliases($user->reviewDepartmentsForUser());

            $query->join('trials_review as tr_scope', 'tr_scope.trial_id', '=', 'trials_header.id')
                ->whereIn(DB::raw('UPPER(TRIM(tr_scope.department))'), $departments)
                ->where(function (Builder $q) {
                    $q->whereNotIn('trials_header.progress_status', ['In Review', 'Ready for Approval'])
                        ->orWhereRaw('tr_scope.review_round = trials_header.revision_no + 1');
                })
                ->select('trials_header.*')
                ->distinct();
        }

        $query->whereNull('trials_header.deleted_at');
        $query->whereNull('trials_header.archived_at');

        if (! $user->isSuperAdmin()) {
            $email = strtolower(trim($user->email));

            $query->where(function (Builder $q) use ($user, $email) {
                $q->where('trials_header.progress_status', '!=', 'Draft')
                    ->orWhereRaw('LOWER(TRIM(trials_header.created_by)) = ?', [$email])
                    ->orWhereExists(function ($sub) use ($user) {
                        $sub->select(DB::raw(1))
                            ->from('trial_edit_permissions as tep')
                            ->whereColumn('tep.trial_id', 'trials_header.id')
                            ->where('tep.user_id', $user->id)
                            ->where('tep.can_edit', 1)
                            ->whereNull('tep.revoked_at');
                    });
            });
        }

        match ($statusGroup) {
            'approved' => $query->where('trials_header.progress_status', 'Approved'),
            'in-review' => $query->where('trials_header.progress_status', 'In Review'),
            'need-revision' => $query->where('trials_header.progress_status', 'Need Revision'),
            'rejected' => $query->where(fn (Builder $q) => $q->where('trials_header.progress_status', 'Rejected')
                ->orWhere('trials_header.final_decision', 'Rejected')),
            'waiting' => $query->where('trials_header.progress_status', 'Ready for Approval'),
            // Merged monitor-only group (2026-09-11 menu restructure) behind
            // the sidebar's single "Tracking Proses" entry — everything
            // actively moving through the process, In Review and Ready for
            // Approval together. 'in-review'/'waiting' above stay as
            // internal-only building blocks (still used by summaryCounts()
            // and the dashboard's per-status card links via the `status`
            // list filter), just no longer exposed as their own URL groups.
            'tracking' => $query->whereIn('trials_header.progress_status', ['In Review', 'Ready for Approval']),
            'draft' => $query->where('trials_header.progress_status', 'Draft'),
            default => null,
        };

        // The Ready-for-Approval-only narrowing (port of legacy's
        // scoped_trials_parts(), which applies this only to that one
        // status) must keep applying to just the Ready for Approval slice
        // of the merged 'tracking' group — an In Review row is never
        // touched by it, matching legacy's per-status behavior exactly.
        // Matches scopeAwaitingApprovalFor()'s canSeeAll list — a
        // Manager-tier user (User::approverEligibleRoles(), via
        // effectiveRole()) not specifically assigned as approver_user_id
        // would otherwise disappear from this general list while still
        // seeing the same trial in their Approval Queue.
        $canSeeAllApprovals = $user->isAdmin() || in_array($user->effectiveRole(), User::approverEligibleRoles(), true);

        if (in_array($statusGroup, ['waiting', 'tracking'], true)) {
            if (! $canSeeAllApprovals) {
                $query->where(function (Builder $q) use ($user, $statusGroup) {
                    $isLaneApprover = LineConfigurationLane::isTrialApprover($user);
                    if ($statusGroup === 'tracking') {
                        $q->where('trials_header.progress_status', '!=', 'Ready for Approval')
                            ->orWhere('trials_header.approver_user_id', $user->id);
                        if ($isLaneApprover) {
                            $q->orWhereNull('trials_header.approver_user_id');
                        }
                    } else {
                        $q->where('trials_header.approver_user_id', $user->id);
                        if ($isLaneApprover) {
                            $q->orWhereNull('trials_header.approver_user_id');
                        }
                    }
                });
            } elseif (! $user->isAdmin()) {
                $query->where(function (Builder $q) use ($user, $statusGroup) {
                    if ($statusGroup === 'tracking') {
                        $q->where('trials_header.progress_status', '!=', 'Ready for Approval')
                            ->orWhereNull('trials_header.approver_user_id')
                            ->orWhere('trials_header.approver_user_id', $user->id);
                    } else {
                        $q->whereNull('trials_header.approver_user_id')
                            ->orWhere('trials_header.approver_user_id', $user->id);
                    }
                });
            }
        }

        return $query;
    }

    /**
     * Port of the /approvals queue query (public/index.php:859-880). Distinct
     * from TrialPolicy::approve() — this decides who sees which trials in the
     * approval *queue list*, not who may actually submit a decision for one.
     * Admin and every Manager-tier role (User::approverEligibleRoles(), via
     * effectiveRole()) see every Ready-for-Approval trial; anyone else only
     * sees trials specifically assigned to them via approver_user_id.
     *
     * @param  Builder<Trial>  $query
     * @return Builder<Trial>
     */
    public function scopeAwaitingApprovalFor(Builder $query, User $user): Builder
    {
        $query->where('trials_header.progress_status', 'Ready for Approval')
            ->whereNull('trials_header.deleted_at');

        // Only Admin sees every trial — TrialPolicy::approve() lets nobody else
        // act on a trial assigned to someone else, so showing it is just noise.
        if (! $user->isAdmin()) {
            $query->where(function (Builder $q) use ($user) {
                $q->where('trials_header.approver_user_id', $user->id);

                // Lane-configured approvers see every trial without a picked approver.
                if (LineConfigurationLane::isTrialApprover($user)) {
                    $q->orWhereNull('trials_header.approver_user_id');
                }

                // Approver-less legacy trials: see TrialPolicy::approve().
                if ($user->role === 'Manager QAC' && config('trials.legacy_cutoff')) {
                    $q->orWhere(function (Builder $legacy) {
                        $legacy->whereNull('trials_header.approver_user_id')
                            ->where('trials_header.created_at', '<', Carbon::parse(config('trials.legacy_cutoff')));
                    });
                }
            });
        }

        return $query;
    }

    /**
     * List-page search filters — port of the filter tail of scoped_trials_parts()
     * (app/bootstrap.php:668-701). Not authorization (see scopeVisibleTo above),
     * just the q/product_type/status/date_from/date_to fields the dashboard and
     * trials-list pages actually expose.
     *
     * @param  Builder<Trial>  $query
     * @param  array<string, string>  $filters
     * @return Builder<Trial>
     */
    public function scopeSearch(Builder $query, array $filters): Builder
    {
        $q = trim($filters['q'] ?? '');
        if ($q !== '') {
            $like = '%'.$q.'%';
            $query->where(function (Builder $sub) use ($like) {
                $sub->where('trial_code', 'like', $like)
                    ->orWhere('product_name', 'like', $like)
                    ->orWhere('finish_good_code', 'like', $like)
                    ->orWhere('product_type', 'like', $like)
                    ->orWhere('validation_category', 'like', $like)
                    ->orWhere('validation_scope', 'like', $like)
                    ->orWhere('machine_used', 'like', $like);
            });
        }

        $productType = trim($filters['product_type'] ?? '');
        if ($productType !== '') {
            $query->where('product_type', $productType);
        }

        $status = trim($filters['status'] ?? '');
        if ($status !== '') {
            $query->where('progress_status', $status);
        }

        // Quote-wrapped LIKE (not a bare '%value%') so selecting "Filling"
        // doesn't also match a trial whose only scope is "Filling-sealing" —
        // validation_scope is stored as a JSON-encoded array (see the array
        // cast above), so each entry is wrapped in double quotes on disk.
        $validationScope = trim($filters['validation_scope'] ?? '');
        if ($validationScope !== '') {
            $query->where('validation_scope', 'like', '%"'.$validationScope.'"%');
        }

        $dateFrom = trim($filters['date_from'] ?? '');
        if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) === 1) {
            $query->where('validation_date', '>=', $dateFrom);
        }

        $dateTo = trim($filters['date_to'] ?? '');
        if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo) === 1) {
            $query->where('validation_date', '<=', $dateTo);
        }

        return $query;
    }

    /**
     * List-page filters for /report/trial-summary (public/index.php:262-279)
     * — a distinct field set from scopeSearch() above (adds validation_scope/
     * machine_used/product_name as individual LIKE filters instead of one
     * free-text q, and a status filter instead of a fixed status group).
     *
     * @param  Builder<Trial>  $query
     * @param  array<string, string>  $filters
     * @return Builder<Trial>
     */
    public function scopeTrialSummaryFilters(Builder $query, array $filters): Builder
    {
        $dateFrom = trim($filters['date_from'] ?? '');
        if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) === 1) {
            $query->where('validation_date', '>=', $dateFrom);
        }

        $dateTo = trim($filters['date_to'] ?? '');
        if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo) === 1) {
            $query->where('validation_date', '<=', $dateTo);
        }

        $status = trim($filters['status'] ?? '');
        if ($status !== '') {
            $query->where('progress_status', $status);
        }

        $productType = trim($filters['product_type'] ?? '');
        if ($productType !== '') {
            $query->where('product_type', $productType);
        }

        $validationScope = trim($filters['validation_scope'] ?? '');
        if ($validationScope !== '') {
            $query->where('validation_scope', 'like', '%'.$validationScope.'%');
        }

        $machineUsed = trim($filters['machine_used'] ?? '');
        if ($machineUsed !== '') {
            $query->where('machine_used', 'like', '%'.$machineUsed.'%');
        }

        $productName = trim($filters['product_name'] ?? '');
        if ($productName !== '') {
            $query->where('product_name', 'like', '%'.$productName.'%');
        }

        return $query;
    }

    /**
     * Port of trial_summary_counts() (app/bootstrap.php:722-734). Legacy loads
     * every visible trial into PHP and buckets it in a loop; this runs 7 small
     * COUNT queries instead. Deliberately calls visibleTo($user) with NO
     * $statusGroup for every bucket, matching legacy's scoped_trials_query()
     * call with no args — the 'ready' bucket must NOT get the 'waiting' group's
     * approver-only narrowing, which only the dedicated waiting-approval list
     * page applies.
     *
     * $period (optional, see scopeCreatedWithin()) narrows every bucket to
     * trials created inside the Dashboard's selected period.
     *
     * @param  array{from: string, to: string}|null  $period
     * @return array{total: int, total_mixing: int, total_filling: int, draft: int, in_review: int, ready: int, approved: int, need_revision: int, rejected: int}
     */
    public static function summaryCounts(User $user, ?array $period = null): array
    {
        $base = fn () => static::query()->visibleTo($user)->createdWithin($period);

        return [
            'total' => $base()->count('trials_header.id'),
            'total_mixing' => $base()->where('product_type', 'Mixing')->count('trials_header.id'),
            'total_filling' => $base()->where('product_type', '!=', 'Mixing')->count('trials_header.id'),
            'draft' => $base()->where('progress_status', 'Draft')->count('trials_header.id'),
            'in_review' => $base()->where('progress_status', 'In Review')->count('trials_header.id'),
            'ready' => $base()->where('progress_status', 'Ready for Approval')->count('trials_header.id'),
            'approved' => $base()->where('progress_status', 'Approved')->count('trials_header.id'),
            'need_revision' => $base()->where('progress_status', 'Need Revision')->count('trials_header.id'),
            'rejected' => $base()->where(fn (Builder $q) => $q->where('progress_status', 'Rejected')
                ->orWhere('final_decision', 'Rejected'))->count('trials_header.id'),
        ];
    }

    /**
     * Restricts to trials created between $period['from'] and
     * $period['to'] (both inclusive Y-m-d dates) — the Dashboard's period
     * filter. A null period is a no-op ("all time").
     *
     * @param  Builder<Trial>  $query
     * @param  array{from: string, to: string}|null  $period
     * @return Builder<Trial>
     */
    public function scopeCreatedWithin(Builder $query, ?array $period): Builder
    {
        if ($period === null) {
            return $query;
        }

        return $query
            ->where('trials_header.created_at', '>=', $period['from'].' 00:00:00')
            ->where('trials_header.created_at', '<=', $period['to'].' 23:59:59');
    }

    /**
     * Trials created over time, scoped by visibleTo($user) (no status group,
     * same as summaryCounts()). Without a $period: one bucket per month for
     * the last $months months. With a $period: monthly buckets across it, or
     * daily buckets when it spans at most ~2 months, so a single selected
     * month still reads as a real trend instead of one lone point. Every
     * bucket in the range is present even when its count is 0, so a trend
     * chart never shows a gap.
     *
     * @param  array{from: string, to: string}|null  $period
     * @return list<array{period: string, count: int}>
     */
    public static function trendByMonth(User $user, int $months = 6, ?array $period = null): array
    {
        if ($period === null) {
            $start = Carbon::now()->startOfMonth()->subMonths($months - 1);
            $end = Carbon::now()->endOfMonth();
        } else {
            $start = Carbon::parse($period['from'])->startOfDay();
            $end = Carbon::parse($period['to'])->endOfDay();
        }
        $start = $start->toImmutable();
        $end = $end->toImmutable();

        $daily = $period !== null && $start->diffInDays($end) <= 62;
        $format = $daily ? 'Y-m-d' : 'Y-m';

        // Bucketed in PHP rather than a DATE_FORMAT()/GROUP BY query so this
        // works identically on the shared MySQL DB and sqlite (tests) — no
        // portable cross-driver month-truncation SQL exists for both.
        $counts = [];
        $createdAts = static::query()->visibleTo($user)
            ->where('trials_header.created_at', '>=', $start)
            ->where('trials_header.created_at', '<=', $end)
            ->pluck('trials_header.created_at');
        foreach ($createdAts as $createdAt) {
            $key = Carbon::parse($createdAt)->format($format);
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        $result = [];
        $cursor = $daily ? $start->startOfDay() : $start->startOfMonth();
        while ($cursor <= $end) {
            $key = $cursor->format($format);
            $result[] = ['period' => $key, 'count' => $counts[$key] ?? 0];
            $cursor = $daily ? $cursor->addDay() : $cursor->addMonth();
        }

        return $result;
    }

    /**
     * Trials created over time per SKU (finish_good_code, falling back to the
     * product name), same bucketing as trendByMonth(). The top $top SKUs by
     * volume each get a series; everything else folds into one "other"
     * series (key `__other`), so the chart never needs more colours than
     * the validated categorical palette offers.
     *
     * @param  array{from: string, to: string}|null  $period
     * @return array{series: list<array{key: string, label: string}>, rows: list<array<string, int|string>>}
     */
    public static function createdBySku(User $user, int $top = 3, ?array $period = null, int $months = 6): array
    {
        if ($period === null) {
            $start = Carbon::now()->startOfMonth()->subMonths($months - 1);
            $end = Carbon::now()->endOfMonth();
        } else {
            $start = Carbon::parse($period['from'])->startOfDay();
            $end = Carbon::parse($period['to'])->endOfDay();
        }
        $start = $start->toImmutable();
        $end = $end->toImmutable();

        $daily = $period !== null && $start->diffInDays($end) <= 62;
        $format = $daily ? 'Y-m-d' : 'Y-m';

        $trials = static::query()->visibleTo($user)
            ->where('trials_header.created_at', '>=', $start)
            ->where('trials_header.created_at', '<=', $end)
            ->get(['trials_header.created_at', 'trials_header.finish_good_code', 'trials_header.product_name']);

        $perSku = [];
        $labels = [];
        $totals = [];
        foreach ($trials as $trial) {
            $key = trim((string) ($trial->finish_good_code ?: $trial->product_name));
            if ($key === '') {
                $key = '-';
            }
            $labels[$key] ??= trim((string) $trial->product_name) !== '' ? $trial->product_name : $key;
            $totals[$key] = ($totals[$key] ?? 0) + 1;
            $bucket = Carbon::parse($trial->created_at)->format($format);
            $perSku[$bucket][$key] = ($perSku[$bucket][$key] ?? 0) + 1;
        }

        arsort($totals);
        $topKeys = array_slice(array_keys($totals), 0, $top);

        // Alias keys (sku0, sku1...) instead of the raw SKU: the chart turns
        // each key into a CSS variable name, which codes with spaces or dots
        // would break.
        $alias = [];
        $series = [];
        foreach ($topKeys as $i => $key) {
            $alias[$key] = 'sku'.$i;
            $series[] = ['key' => 'sku'.$i, 'label' => $labels[$key] === $key ? $key : $key.' - '.$labels[$key]];
        }
        if (count($totals) > count($topKeys)) {
            $series[] = ['key' => '__other', 'label' => '__other'];
        }

        $rows = [];
        $cursor = $daily ? $start->startOfDay() : $start->startOfMonth();
        while ($cursor <= $end) {
            $bucket = $cursor->format($format);
            $row = ['period' => $bucket];
            $other = 0;
            foreach ($perSku[$bucket] ?? [] as $key => $count) {
                if (in_array($key, $topKeys, true)) {
                    $row[$alias[$key]] = $count;
                } else {
                    $other += $count;
                }
            }
            foreach ($series as $serie) {
                $row[$serie['key']] ??= $serie['key'] === '__other' ? $other : 0;
            }
            $rows[] = $row;
            $cursor = $daily ? $cursor->addDay() : $cursor->addMonth();
        }

        return ['series' => $series, 'rows' => $rows];
    }

    /**
     * Trial count per product_type, scoped by visibleTo($user), top $top
     * types by count with everything past that bucketed into one "Lainnya"
     * row so a long tail of one-off product types doesn't blow up the chart.
     * Legacy Mixing trials (product_type 'Mixing') are left out: Mixing has
     * its own dashboard tab now (piloting feedback 2026-12, item 1).
     *
     * @param  array{from: string, to: string}|null  $period
     * @return list<array{label: string, count: int}>
     */
    public static function productTypeBreakdown(User $user, int $top = 6, ?array $period = null): array
    {
        $rows = static::query()->visibleTo($user)->createdWithin($period)
            ->where('product_type', '!=', 'Mixing')
            ->select(DB::raw('product_type, COUNT(*) as cnt'))
            ->groupBy('product_type')
            ->orderByDesc('cnt')
            ->toBase()
            ->get();

        $result = [];
        $otherCount = 0;
        foreach ($rows as $i => $row) {
            if ($i < $top) {
                $result[] = ['label' => (string) $row->product_type, 'count' => (int) $row->cnt];
            } else {
                $otherCount += (int) $row->cnt;
            }
        }

        if ($otherCount > 0) {
            $result[] = ['label' => 'Lainnya', 'count' => $otherCount];
        }

        return $result;
    }

    /**
     * Currently-Pending trials_review rows per reviewer department, scoped
     * to trials visible to $user (visibleTo(), no status group) — the same
     * "current round" condition (review_round = revision_no + 1) used by
     * reviewStatusByDepartment().
     * Every known reviewer department appears, 0 if none pending.
     *
     * @param  array{from: string, to: string}|null  $period
     * @return list<array{department: string, count: int}>
     */
    public static function pendingReviewsByDepartment(User $user, ?array $period = null): array
    {
        $visibleIds = static::query()->visibleTo($user)->createdWithin($period)->pluck('trials_header.id');

        $counts = TrialReview::query()
            ->join('trials_header as h', 'h.id', '=', 'trials_review.trial_id')
            ->whereIn('trials_review.trial_id', $visibleIds)
            ->where('trials_review.status', 'Pending')
            ->whereRaw('trials_review.review_round = h.revision_no + 1')
            ->selectRaw('UPPER(TRIM(trials_review.department)) as department, COUNT(*) as cnt')
            ->groupBy('department')
            ->pluck('cnt', 'department');

        $result = [];
        foreach (User::reviewerDepartmentCodes() as $dept) {
            $count = 0;
            foreach (User::expandReviewDepartmentAliases([$dept]) as $rawDept) {
                $count += (int) ($counts[$rawDept] ?? 0);
            }
            $result[] = ['department' => $dept, 'count' => $count];
        }

        return $result;
    }

    /**
     * Headline dashboard metrics beyond the plain per-status counts:
     * approval rate, average time-to-approval, how many trials are actively
     * in progress right now, and which reviewer department currently has
     * the most Pending reviews (a bottleneck signal). $summary is the
     * already-computed summaryCounts($user) result — reused rather than
     * requeried.
     *
     * @param  array{total: int, draft: int, in_review: int, ready: int, approved: int, need_revision: int, rejected: int}  $summary
     * @param  array{from: string, to: string}|null  $period
     * @return array{approvalRate: float|null, avgApprovalDays: float|null, activeTrials: int, bottleneckDepartment: array{department: string, count: int}|null}
     */
    public static function approvalHealth(User $user, array $summary, ?array $period = null): array
    {
        $decided = $summary['approved'] + $summary['rejected'];
        $approvalRate = $decided > 0 ? round($summary['approved'] / $decided * 100, 1) : null;

        // Averaged in PHP rather than TIMESTAMPDIFF() (MySQL-only, breaks on
        // the sqlite connection tests run against) — same reasoning as
        // trendByMonth() above.
        $approvedTrials = static::query()->visibleTo($user)->createdWithin($period)
            ->where('progress_status', 'Approved')
            ->whereNotNull('approved_at')
            ->get(['created_at', 'approved_at']);
        $avgApprovalDays = $approvedTrials->isNotEmpty()
            ? round($approvedTrials->sum(fn (self $t) => $t->created_at->diffInHours($t->approved_at)) / $approvedTrials->count() / 24, 1)
            : null;

        $activeTrials = $summary['draft'] + $summary['in_review'] + $summary['ready'] + $summary['need_revision'];

        $bottleneck = null;
        foreach (static::pendingReviewsByDepartment($user, $period) as $row) {
            if ($bottleneck === null || $row['count'] > $bottleneck['count']) {
                $bottleneck = $row;
            }
        }
        if ($bottleneck !== null && $bottleneck['count'] === 0) {
            $bottleneck = null;
        }

        return [
            'approvalRate' => $approvalRate,
            'avgApprovalDays' => $avgApprovalDays,
            'activeTrials' => $activeTrials,
            'bottleneckDepartment' => $bottleneck,
        ];
    }
}
