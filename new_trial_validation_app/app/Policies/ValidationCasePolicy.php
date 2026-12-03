<?php

namespace App\Policies;

use App\Models\User;
use App\Models\ValidationCase;
use App\Services\Validation\ValidationRoles;

/**
 * Product Journey access. Like the "Seluruh Trial" monitor, the journey is
 * readable by every logged-in user; links into the underlying trials are
 * still gated per trial by TrialPolicy::view().
 */
class ValidationCasePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, ValidationCase $case): bool
    {
        return true;
    }

    /** Open, work and close a conditional quality feedback loop: PIE or QA (and Admin). */
    public function manageFeedbackLoop(User $user, ValidationCase $case): bool
    {
        return ValidationRoles::isPie($user) || ValidationRoles::isQa($user);
    }

    /** Record or clear the client decision (OK / NOT OK); only RNI (and Admin), D15. */
    public function recordClientApproval(User $user, ValidationCase $case): bool
    {
        return ValidationRoles::isRni($user);
    }
}
