<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;
use App\Services\Validation\ValidationRoles;

/**
 * Projects module access: only the PIE unit (and Admin) works with projects.
 * Everybody else never sees the portfolio; other departments only see the
 * Improvement requests they submitted themselves (ImprovementPolicy). Creating
 * a Project, including a Self Improvement, needs a PIE/Admin account (a PIE
 * Viewer may read but not change). Read-only observer departments (BM,
 * config projects.observer_departments) may read too. Editing is limited to the project's PIC or
 * creator, Admin can edit all.
 */
class ProjectPolicy
{
    public function viewAny(User $user): bool
    {
        return ValidationRoles::canViewProjects($user);
    }

    public function view(User $user, Project $project): bool
    {
        return ValidationRoles::canViewProjects($user);
    }

    public function create(User $user): bool
    {
        return ValidationRoles::isPie($user);
    }

    public function update(User $user, Project $project): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return ValidationRoles::isPie($user)
            && ((int) $project->pic_user_id === $user->id || (int) $project->created_by_user_id === $user->id);
    }

    public function delete(User $user, Project $project): bool
    {
        return $user->isAdmin();
    }
}
