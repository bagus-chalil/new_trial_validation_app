<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;
use App\Services\Validation\ValidationRoles;

/**
 * Projects module access: everybody may follow the projects (read-only, config
 * projects.observer_departments), only the PIE unit and Admin work with them.
 * Creating a Project, including a Self Improvement, needs a PIE/Admin account
 * (a PIE Viewer may read but not change). Editing is limited to the project's
 * PIC or creator, Admin can edit all. Money stays behind `access-finance`.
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
