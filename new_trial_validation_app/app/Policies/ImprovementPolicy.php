<?php

namespace App\Policies;

use App\Models\Improvement;
use App\Models\User;
use App\Services\Validation\ValidationRoles;

/**
 * Improvement access. Three kinds (Improvement::SOURCES):
 *  - self: PIE opens a Project directly; the mirror record here is read-only.
 *  - other_department: any account outside PIE submits, incl. Viewers (operators); PIE decides.
 *  - trial: raised from a trial report by whoever may view that trial.
 *
 * Only the PIE unit (and Admin) sees every request; everybody else sees only
 * their own. Only PIE/Admin decides, and never on their own submission (Admin
 * excepted, so a lone administrator is never locked out).
 */
class ImprovementPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    /** Whether this user sees every improvement (else only their own). */
    public function seesAll(User $user): bool
    {
        return ValidationRoles::inPieUnit($user);
    }

    public function view(User $user, Improvement $improvement): bool
    {
        return $this->seesAll($user) || $this->isOwner($user, $improvement);
    }

    public function create(User $user): bool
    {
        return true;
    }

    /** The submitter may edit their own request's content until PIE has picked it up. */
    public function update(User $user, Improvement $improvement): bool
    {
        return $improvement->source !== Improvement::SOURCE_SELF
            && $this->isOwner($user, $improvement)
            && $improvement->status === 'Baru';
    }

    /** Set status/decision/PIE feedback, convert to a project, close or reject. */
    public function review(User $user, Improvement $improvement): bool
    {
        if (! ValidationRoles::isPie($user)) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        return ! $this->isOwner($user, $improvement) || $improvement->source === Improvement::SOURCE_SELF;
    }

    public function delete(User $user, Improvement $improvement): bool
    {
        return $user->isAdmin();
    }

    private function isOwner(User $user, Improvement $improvement): bool
    {
        return $improvement->submitted_by_user_id !== null
            && (int) $improvement->submitted_by_user_id === $user->id;
    }
}
