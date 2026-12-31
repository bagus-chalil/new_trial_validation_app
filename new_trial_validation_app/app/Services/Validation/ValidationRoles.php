<?php

namespace App\Services\Validation;

use App\Models\User;
use App\Services\Projects\ToolingWorkflow;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who acts in the v2.0 validation flow. The team comes from User::workTeams()
 * (place in the company structure, or review team). Viewers get none of these
 * rights, except in QA (IM numbers) and PPIC (plan confirmation). Everybody
 * logged in may read.
 */
final class ValidationRoles
{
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

        return in_array('*', $departments, true) || array_intersect($user->teamCodes(), $departments) !== [];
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
     * Member of the PIE team, any role incl. Viewer, or Admin.
     * Decides who may SEE the Projects module; changing
     * anything still needs isPie() (no Viewer).
     */
    public static function inPieUnit(User $user): bool
    {
        return $user->isAdmin() || $user->worksFor('PIE');
    }

    /** PROD (production) team, not a read-only Viewer. */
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
        return $user->isAdmin() || $user->worksFor('PPIC');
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

    /** QA issues IM numbers. */
    public static function isQa(User $user): bool
    {
        return $user->isAdmin() || $user->worksFor('QAC');
    }

    /**
     * QA accounts that may work on an IM (prepare, review, approve): in the QA team
     * and not a read-only Viewer (real data has QA
     * departments full of Viewer accounts). Admin always.
     */
    public static function isQaEditor(User $user): bool
    {
        return $user->isAdmin() || (self::isQa($user) && $user->effectiveRole() !== 'Viewer');
    }

    /**
     * Active accounts that may review / approve an IM (the whole IM chain
     * stays inside QA).
     *
     * @return Builder<User>
     */
    public static function qaUsers(): Builder
    {
        return User::query()
            ->where('is_active', 1)
            ->whereNull('deleted_at')
            ->where('role', '<>', 'Viewer')
            ->inWorkTeam('QAC');
    }
}
