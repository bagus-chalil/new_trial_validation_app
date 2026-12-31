<?php

namespace App\Models;

use App\Services\Org\OrgStructure;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Maps onto the legacy `users` table, shared with the old PHP app (see
 * ../../../CLAUDE.md and MIGRATION_PLAN.md §4). Schema is
 * id/name/email/password_hash/role/department/is_active/created_at/deleted_at/deleted_by
 * — no `password`, `updated_at`, `email_verified_at`, or `remember_token`
 * columns, so several Authenticatable defaults are overridden below.
 *
 * What an account may do comes from three things, all edited on one screen
 * (Pengguna & Hak Akses, /admin/users):
 *
 *   role          how much: Super Admin, Admin, Manager, Staff, Reviewer, Viewer
 *   org_unit_id   whose work: Division > Team > Part, see workTeams()
 *   review_unit   the team it reviews trials for, see reviewDepartmentsForUser()
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $password_hash
 * @property string $role
 * @property string|null $app_role copy of `role`, never read (see booted())
 * @property string|null $department name of the team (or division) of org_unit_id
 * @property int|null $org_unit_id
 * @property string|null $review_unit
 * @property int|null $review_team_id
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $deleted_at
 * @property int|null $deleted_by
 */
#[Fillable(['name', 'email', 'role', 'department', 'org_unit_id', 'review_unit', 'review_team_id'])]
#[Hidden(['password_hash'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public $timestamps = false;

    /**
     * `role` is the only role. `app_role` held a second one while the legacy
     * app was still open; it is kept equal so an older release of this app
     * still reads the right value after a rollback.
     */
    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            $user->app_role = $user->role;
        });
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'created_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function getAuthPassword(): string
    {
        return $this->password_hash;
    }

    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    /**
     * Legacy `users` table has no remember_token column.
     */
    public function getRememberToken(): ?string
    {
        return null;
    }

    public function setRememberToken($value): void {}

    public function getRememberTokenName(): string
    {
        return '';
    }

    /**
     * Port of display_person_name() (app/bootstrap.php:42-54): several
     * report-facing columns (approved_by/rejected_by/reviewer_name) can hold
     * a bare email address on rows the still-live legacy app itself wrote —
     * this resolves it to that user's real name when possible, else returns
     * the value as-is.
     */
    public static function displayName(?string $value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        if (str_contains($value, '@')) {
            $name = trim((string) self::query()->where('email', $value)->value('name'));
            if ($name !== '') {
                return $name;
            }
        }

        return $value;
    }

    public static function normalizeDepartment(?string $dept): string
    {
        $dept = strtoupper(trim((string) $dept));

        return preg_replace('/\s+/', ' ', $dept) ?? '';
    }

    /** Older role names, still possible on a row written before 2027-01-09, in today's words. */
    private const LEGACY_ROLE_TO_GENERIC = [
        'Manager QAC' => 'Manager',
        'Team Leader' => 'Manager',
        'Part Leader' => 'Manager',
        'Team Leader QA' => 'Manager',
        'Team Leader Production' => 'Manager',
        'PRNI' => 'Reviewer',
        'RNI' => 'Reviewer',
        'PRD' => 'Reviewer',
        'PROD' => 'Reviewer',
        'PI' => 'Reviewer',
        'PIE' => 'Reviewer',
        'QAC' => 'Reviewer',
    ];

    public function effectiveRole(): string
    {
        return self::mapLegacyRoleToGeneric($this->role);
    }

    public static function mapLegacyRoleToGeneric(?string $role): string
    {
        $role = trim((string) $role);

        return self::LEGACY_ROLE_TO_GENERIC[$role] ?? $role;
    }

    /**
     * SQL side of effectiveRole(), for pickers and Rule::exists() checks.
     *
     * @param  \Illuminate\Database\Query\Builder|Builder<User>  $query
     * @param  list<string>  $roles
     */
    public static function applyEffectiveRoleIn($query, array $roles): void
    {
        $legacy = array_keys(array_filter(self::LEGACY_ROLE_TO_GENERIC, fn (string $generic) => in_array($generic, $roles, true)));

        $query->whereIn('role', [...$roles, ...$legacy]);
    }

    /** @return BelongsTo<OrgUnit, $this> */
    public function orgUnit(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class);
    }

    /**
     * The teams (OrgStructure::WORK_TEAMS) whose work this account does: the
     * one its place in the company belongs to, plus its review team. An
     * account not placed yet still goes by the department text. The single
     * source for "is this person RNI?" everywhere in the app.
     *
     * @return list<string>
     */
    public function workTeams(): array
    {
        return array_values(array_unique(array_filter([$this->homeTeam(), OrgStructure::teamFromCode($this->review_unit)])));
    }

    /** The work team of the account's own place in the company (review team left out). */
    public function homeTeam(): ?string
    {
        $org = app(OrgStructure::class);

        return $org->path($this->org_unit_id) !== []
            ? $org->workTeam($this->org_unit_id)
            : OrgStructure::teamFromCode($this->department);
    }

    public function worksFor(string $team): bool
    {
        return in_array($team, $this->workTeams(), true);
    }

    /**
     * Every name this account answers to: its work teams in all spellings plus
     * the plain department and review team (QC has no work team, but may still
     * be named in a config list).
     *
     * @return list<string>
     */
    public function teamCodes(): array
    {
        $codes = [self::normalizeDepartment($this->department), $this->reviewUnitCode()];
        foreach ($this->workTeams() as $team) {
            array_push($codes, ...OrgStructure::codesFor($team));
        }

        return array_values(array_unique(array_filter($codes)));
    }

    /**
     * SQL side of worksFor().
     *
     * @param  Builder<User>  $query
     */
    public function scopeInWorkTeam(Builder $query, string $team): void
    {
        $codes = OrgStructure::codesFor($team);
        $org = app(OrgStructure::class);
        if ($org->units()->isEmpty()) {
            $query->where(fn (Builder $q) => $q
                ->whereIn(DB::raw('UPPER(TRIM(department))'), $codes)
                ->orWhereIn(DB::raw('UPPER(TRIM(review_unit))'), $codes));

            return;
        }
        $unitIds = $org->unitIdsForTeam($team);

        $query->where(fn (Builder $q) => $q
            ->whereIn('org_unit_id', $unitIds)
            ->orWhere(fn (Builder $text) => $text->whereNull('org_unit_id')->whereIn(DB::raw('UPPER(TRIM(department))'), $codes))
            ->orWhereIn(DB::raw('UPPER(TRIM(review_unit))'), $codes));
    }

    /** What the legacy role "Manager QAC" stood for. */
    public function isQacManager(): bool
    {
        return $this->effectiveRole() === 'Manager' && $this->worksFor('QAC');
    }

    public function isSuperAdmin(): bool
    {
        return $this->effectiveRole() === 'Super Admin';
    }

    public function isAdmin(): bool
    {
        return $this->effectiveRole() === 'Admin' || $this->isSuperAdmin();
    }

    public function isStaff(): bool
    {
        return $this->effectiveRole() === 'Staff' || $this->isAdmin();
    }

    public function isViewer(): bool
    {
        return $this->effectiveRole() === 'Viewer';
    }

    /**
     * Roles structurally eligible to be assigned as a trial's approver —
     * used to restrict the approver picker on the Review & Submit page
     * (wizard Step 6) and to re-validate approver_user_id server-side, so a
     * Staff/Viewer/etc. user can never be picked as an approver only to find
     * they have no way to act on it afterward (canApproveTrials() gates the
     * "Need Approval" sidebar entry on this same role set, plus an existing
     * assignment — see canApproveTrials() below).
     *
     * Narrowed 2026-09-22 (Phase 2 of the RBAC/Team-master redesign) from
     * the previous 8-entry legacy-role-string list to the 3 generic tiers
     * structurally eligible to hold final approval authority — every
     * legacy department-coupled role string (Manager QAC, Team Leader,
     * Part Leader, Team Leader QA, Team Leader Production) now maps onto
     * 'Manager' via effectiveRole()/applyEffectiveRoleIn(), so this list
     * stays exhaustive without needing to enumerate them here too.
     *
     * @return list<string>
     */
    public static function approverEligibleRoles(): array
    {
        return ['Manager', 'Admin', 'Super Admin'];
    }

    /**
     * Legacy review-team codes that were renamed going forward in this app
     * (see the 2026-09-14 `review_unit` migration doc comment) — kept here
     * so a `trials_review` row written before the rename (department='PRD')
     * still resolves to the same reviewer group as one written after
     * (review_unit='PROD'). Only used for reading old data; new
     * assignments always use the canonical code from reviewerDepartmentCodes().
     */
    private const REVIEW_DEPARTMENT_ALIASES = ['PRD' => 'PROD', 'PI' => 'PIE'];

    /**
     * The Department list: the Team level of the company structure. Not the
     * review teams, see reviewerDepartmentCodes().
     *
     * @return list<string>
     */
    public static function departmentNames(): array
    {
        return app(OrgStructure::class)->teamNames();
    }

    /**
     * Normalizes a stored trials_review.department value for comparison
     * against reviewerDepartmentCodes()/reviewDepartmentsForUser(), applying
     * REVIEW_DEPARTMENT_ALIASES so historical rows using a since-renamed code
     * still match.
     */
    public static function normalizeReviewDepartment(?string $dept): string
    {
        $code = self::normalizeDepartment($dept);

        return self::REVIEW_DEPARTMENT_ALIASES[$code] ?? $code;
    }

    /**
     * Expands a list of canonical review-department codes to also include
     * any legacy alias that maps onto one of them — for building a SQL
     * IN(...) list that must match both old and new stored values.
     *
     * @param  list<string>  $codes
     * @return list<string>
     */
    public static function expandReviewDepartmentAliases(array $codes): array
    {
        $expanded = $codes;
        foreach (self::REVIEW_DEPARTMENT_ALIASES as $old => $new) {
            if (in_array($new, $codes, true) && ! in_array($old, $expanded, true)) {
                $expanded[] = $old;
            }
        }

        return $expanded;
    }

    public function reviewUnitCode(): string
    {
        return self::normalizeDepartment($this->review_unit ?? '');
    }

    /**
     * Phase 1 of the RBAC/Team-master redesign (see memory
     * rbac_team_lane_redesign_2026_09_22): `review_team_id` points at a
     * `master_options` row (type=reviewer_department) — the same shared
     * table the legacy app and the "Reviewer Department
     * Master" panel already read/write. No DB-level FK (matches this app's
     * established no-FK-on-shared-tables convention).
     *
     * @return BelongsTo<MasterOption, $this>
     */
    public function reviewTeam(): BelongsTo
    {
        return $this->belongsTo(MasterOption::class, 'review_team_id');
    }

    /**
     * Active review teams (`master_options`, type=reviewer_department) as
     * id+name+sort_order rows, for id-based pickers (the user form's Review
     * Team select, and any future Lane Configuration picker per Phase 3 of
     * the RBAC/Team-master redesign) — as opposed to reviewerDepartmentCodes(),
     * which only returns the normalized name strings.
     *
     * @return Collection<int, array{id: int, name: string, sort_order: int}>
     */
    public static function reviewTeams(): Collection
    {
        return MasterOption::query()
            ->where('type', 'reviewer_department')
            ->where('is_active', 1)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'sort_order'])
            ->map(fn (MasterOption $option) => [
                'id' => $option->id,
                'name' => $option->name,
                'sort_order' => $option->sort_order,
            ]);
    }

    /**
     * The hardcoded default review-team codes, i.e. what's available even
     * with zero `master_options` (type=reviewer_department) rows. Exposed
     * separately from reviewerDepartmentCodes() so the user form
     * can display these as read-only "built-in" entries alongside whatever
     * custom departments have actually been added.
     *
     * @return list<string>
     */
    public static function defaultReviewerDepartmentCodes(): array
    {
        return ['PROD', 'RNI', 'QAC', 'PRNI', 'PIE'];
    }

    /**
     * Department codes eligible to be a per-department reviewer — fully
     * dynamic: whatever is active in `master_options` (type=reviewer_department),
     * i.e. exactly what the "Reviewer Department Master" panel
     * shows. The 5 hardcoded codes are no longer force-merged in regardless
     * of their real row's state — previously, soft-deleting one of them there
     * (e.g. 'PIE') had no effect here, since this method re-added it from
     * `defaultReviewerDepartmentCodes()` on every call, so a deleted
     * department kept appearing on the Review & Submit page. The
     * 2026-09-22 `review_team_id` migration already seeds all 5 defaults as
     * real `master_options` rows, so this only changes behavior once one is
     * actually edited/deleted there — it doesn't change anything for a
     * never-touched install. Falls back to the hardcoded defaults only when
     * the table has zero active reviewer_department rows at all (a fresh
     * install that hasn't migrated/seeded yet, or the table being
     * unqueryable) so the app never ends up with no reviewer departments.
     *
     * @return list<string>
     */
    public static function reviewerDepartmentCodes(): array
    {
        try {
            $names = MasterOption::query()
                ->where('type', 'reviewer_department')
                ->where('is_active', 1)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->pluck('name');

            $codes = [];
            foreach ($names as $name) {
                $code = self::normalizeDepartment($name);
                if ($code !== '' && ! in_array($code, $codes, true)) {
                    $codes[] = $code;
                }
            }

            return $codes !== [] ? $codes : self::defaultReviewerDepartmentCodes();
        } catch (\Throwable) {
            return self::defaultReviewerDepartmentCodes();
        }
    }

    /**
     * Review-team codes this user is a reviewer for. Prefers the ID-backed
     * `review_team_id` (Phase 1 of the RBAC/Team-master redesign — see
     * memory rbac_team_lane_redesign_2026_09_22) when set, resolving it to
     * its `master_options` row's name; falls back to the legacy free-text
     * `review_unit` column when `review_team_id` is null, so users not yet
     * backfilled/migrated to the new column still work. Same return shape
     * (list of team name strings) as before this phase, so every existing
     * call site (Rule::in() validations, TrialReviewPolicy,
     * Trial::reviewStatusByDepartment(), the manage-line-configuration-report
     * Gate, etc.) keeps working unmodified.
     *
     * @return list<string>
     */
    public function reviewDepartmentsForUser(): array
    {
        $codes = self::reviewerDepartmentCodes();

        if ($this->review_team_id !== null) {
            $name = MasterOption::query()
                ->where('id', $this->review_team_id)
                ->where('type', 'reviewer_department')
                ->value('name');

            if ($name !== null) {
                $code = self::normalizeDepartment($name);

                return in_array($code, $codes, true) ? [$code] : [];
            }
        }

        $unit = $this->reviewUnitCode();

        return in_array($unit, $codes, true) ? [$unit] : [];
    }

    public function isReviewer(): bool
    {
        return count($this->reviewDepartmentsForUser()) > 0;
    }

    /**
     * Roles that can be given to an account: the fixed ones, plus any added in
     * Master Pilihan Form (type role_category). A role never says which team
     * someone is in; the company structure does.
     *
     * @return list<string>
     */
    public static function roleCategories(): array
    {
        $roles = ['Staff', 'Viewer', 'Reviewer', 'Manager', 'Admin', 'Super Admin'];

        try {
            $names = MasterOption::query()
                ->where('type', 'role_category')
                ->where('is_active', 1)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->pluck('name');

            foreach ($names as $name) {
                $name = trim((string) $name);
                if ($name !== '' && ! in_array($name, $roles, true)) {
                    $roles[] = $name;
                }
            }
        } catch (\Throwable) {
            // fall through with defaults, matching legacy behavior
        }

        return $roles;
    }

    public function isTrialOwner(Trial $trial): bool
    {
        return trim((string) $trial->created_by) !== ''
            && strcasecmp(trim((string) $trial->created_by), trim((string) $this->email)) === 0;
    }

    public function hasTrialEditPermission(int $trialId): bool
    {
        if (! $trialId) {
            return false;
        }

        return TrialEditPermission::query()
            ->where('trial_id', $trialId)
            ->where('user_id', $this->id)
            ->where('can_edit', 1)
            ->whereNull('revoked_at')
            ->exists();
    }

    public function hasAssignedApproval(): bool
    {
        return Trial::query()
            ->where('progress_status', 'Ready for Approval')
            ->whereNull('deleted_at')
            ->where('approver_user_id', $this->id)
            ->exists()
            || TrialLineConfigurationReport::awaitingSignOffFor($this)->isNotEmpty();
    }

    /**
     * Whether this user can approve trials in general (used to gate the
     * approval queue / list scoping) — as opposed to Policy::approve(),
     * which checks a specific trial.
     */
    public function canApproveTrials(): bool
    {
        return $this->isAdmin()
            || in_array($this->effectiveRole(), self::approverEligibleRoles(), true)
            || $this->hasAssignedApproval()
            || LineConfigurationLane::isTrialApprover($this);
    }
}
