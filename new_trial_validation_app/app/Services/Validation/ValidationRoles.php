<?php

namespace App\Services\Validation;

use App\Models\User;
use App\Services\Projects\ToolingWorkflow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Who acts in the v2.0 validation flow. Roles come from the account's
 * department / review unit (same idea as ToolingWorkflow::hasRole); no new
 * accounts or role strings. Everybody logged in may read.
 */
final class ValidationRoles
{
    /**
     * Department names that also give their team's working rights (sign, edit,
     * confirm) through users.department. Used to warn whoever sets the
     * department in Access Rights; Viewers get none of it, except in
     * QA (IM numbers) and PPIC (plan confirmation).
     */
    public const DEPARTMENTS_WITH_DUTIES = ['PIE', 'PI', 'PROD', 'PRD', 'PRODUCTION', 'PRNI', 'RNI', 'QA', 'QAC', 'PPIC'];

    /**
     * Read-only project observer (config projects.observer_departments, default
     * `*` = everybody): may SEE projects and every Check Tooling request, any
     * role incl. Viewer, but never gets a signing role or an edit ability from this.
     */
    public static function isProjectObserver(User $user): bool
    {
        /** @var array<int, string> $departments */
        $departments = (array) config('projects.observer_departments', []);
        if ($departments === []) {
            return false;
        }

        if (in_array('*', $departments, true)) {
            return true;
        }

        foreach ([$user->department, $user->review_unit] as $value) {
            if (in_array(strtoupper(trim((string) $value)), $departments, true)) {
                return true;
            }
        }

        return false;
    }

    /** PIE unit or a read-only project observer: may open the Projects module. */
    public static function canViewProjects(User $user): bool
    {
        return self::inPieUnit($user) || self::isProjectObserver($user);
    }

    /** PIE assesses (sets Risk, D9) and asks PPIC for trial weeks. */
    public static function isPie(User $user): bool
    {
        return $user->isAdmin() || ToolingWorkflow::hasRole($user, 'pi');
    }

    /**
     * Member of the PIE unit (department or review unit PI/PIE), any role incl.
     * Viewer, or Admin. Decides who may SEE the Projects module; changing
     * anything still needs isPie() (no Viewer).
     */
    public static function inPieUnit(User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        foreach ([$user->department, $user->review_unit] as $value) {
            if (in_array(strtoupper(trim((string) $value)), ['PI', 'PIE'], true)) {
                return true;
            }
        }

        return false;
    }

    /** PROD (production) team: department or review unit PROD / PRD, not a read-only Viewer. */
    public static function isProd(User $user): bool
    {
        return $user->isAdmin() || ToolingWorkflow::hasRole($user, 'production');
    }

    /**
     * Who maintains the shared setup masters (Masters, Validation Parameters,
     * Production Line / Equipment): PIE and PROD editors, plus Admin. Viewers
     * and every other department are excluded, even with the generic Staff role.
     */
    public static function canManageSetupMasters(User $user): bool
    {
        return self::isPie($user) || self::isProd($user);
    }

    /** PPIC sees the weekly requests and confirms them. */
    public static function isPpic(User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        foreach ([$user->department, $user->review_unit] as $value) {
            if (strtoupper(trim((string) $value)) === 'PPIC') {
                return true;
            }
        }

        return false;
    }

    /** RNI records the client decision on a trial (OK / NOT OK). */
    public static function isRni(User $user): bool
    {
        return $user->isAdmin() || ToolingWorkflow::hasRole($user, 'rni');
    }

    /** PRNI issues QCO numbers. */
    public static function isPrni(User $user): bool
    {
        return $user->isAdmin() || ToolingWorkflow::hasRole($user, 'prni');
    }

    /** QA (department QA or QAC) issues IM numbers. */
    public static function isQa(User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        foreach ([$user->department, $user->review_unit] as $value) {
            if (in_array(strtoupper(trim((string) $value)), ['QA', 'QAC'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * QA accounts that may work on an IM (prepare, review, approve): QA by
     * department / review unit and not a read-only Viewer (real data has QA
     * departments full of Viewer accounts). Admin always.
     */
    public static function isQaEditor(User $user): bool
    {
        return $user->isAdmin() || (self::isQa($user) && $user->effectiveRole() !== 'Viewer');
    }

    /**
     * Active accounts that may review / approve an IM: department or review
     * unit QA or QAC (the whole IM chain stays inside QA).
     *
     * @return Builder<User>
     */
    public static function qaUsers(): Builder
    {
        return User::query()
            ->where('is_active', 1)
            ->whereNull('deleted_at')
            ->whereRaw("COALESCE(NULLIF(TRIM(app_role), ''), role) <> 'Viewer'")
            ->where(function ($q) {
                $q->whereIn(DB::raw('UPPER(TRIM(department))'), ['QA', 'QAC'])
                    ->orWhereIn(DB::raw('UPPER(TRIM(review_unit))'), ['QA', 'QAC']);
            });
    }
}
