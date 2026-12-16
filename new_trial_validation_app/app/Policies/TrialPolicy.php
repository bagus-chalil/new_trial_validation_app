<?php

namespace App\Policies;

use App\Models\Trial;
use App\Models\TrialAdditionalAttachment;
use App\Models\TrialDeleteRequest;
use App\Models\TrialReview;
use App\Models\User;
use App\Support\SelfApprovalGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Port of the trial-related authorization checks in the legacy app's
 * app/bootstrap.php: can_view_trial(), can_edit(), can_approve_trial().
 * Trial::scopeVisibleTo() is the list-level counterpart (scoped_trials_parts()).
 */
class TrialPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Trial $trial): bool
    {
        // A user who may sign the Line Configuration Report's current stage
        // (Checked(PROD) acknowledge / Approved(PIE Leader)) (see MarkTrialLineConfigurationReportSignOff)
        // needs to open this trial's Report Summary to act on it, regardless
        // of status/role — they may be a PIE-department user with none of
        // the ordinary staff/reviewer/approver access below.
        $lineConfigurationReport = $trial->lineConfigurationReport;
        if ($lineConfigurationReport
            && $lineConfigurationReport->isSubmittedForApproval()
            && $lineConfigurationReport->canBeSignedBy($user)
        ) {
            return true;
        }

        if ($trial->progress_status === 'Draft') {
            return $user->isSuperAdmin()
                || $user->isTrialOwner($trial)
                || $user->hasTrialEditPermission($trial->id);
        }

        if ($user->isViewer()) {
            return true;
        }

        if ($user->isStaff() || in_array($user->effectiveRole(), User::approverEligibleRoles(), true)) {
            return true;
        }

        if ($user->isReviewer()) {
            $departments = User::expandReviewDepartmentAliases($user->reviewDepartmentsForUser());
            $round = $trial->currentReviewRound();

            return TrialReview::query()
                ->where('trial_id', $trial->id)
                ->whereIn(DB::raw('UPPER(TRIM(department))'), $departments)
                ->when(
                    in_array($trial->progress_status, ['In Review', 'Ready for Approval'], true),
                    fn ($q) => $q->where('review_round', $round)
                )
                ->exists();
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->isStaff();
    }

    /**
     * In Review is a deliberate deviation from legacy's can_edit(), which
     * never allows editing past Draft/Need Revision at all — added per direct
     * user request so an owner can fix a mistake before anyone has acted on
     * it. Narrower than Draft's window: only while every department review
     * for the current round is still Pending (Trial::currentRoundReviewStarted()),
     * so an edit can never silently invalidate a review already submitted
     * against older data. Once any department has reviewed, this locks again
     * until Need Revision or Approval, same as legacy.
     */
    public function update(User $user, Trial $trial): bool
    {
        if (! $user->isStaff() || ! in_array($trial->progress_status, ['Draft', 'Need Revision', 'In Review'], true)) {
            return false;
        }

        if ($trial->progress_status === 'In Review' && $trial->currentRoundReviewStarted()) {
            return false;
        }

        if (in_array($trial->progress_status, ['Draft', 'In Review'], true)) {
            return $user->isTrialOwner($trial) || $user->hasTrialEditPermission($trial->id);
        }

        return true;
    }

    /**
     * Wizard Step 6 (Review & Submit) specifically — narrower than update()'s
     * general edit window. update() deliberately still allows fixing the
     * trial's own data (header/validation/weighing/attachments) while In
     * Review and unreviewed, but re-running the *submit-for-review* action
     * itself (department/approver selection) only ever makes sense before
     * the trial has been sent for review the first time, or after it's been
     * kicked back to Need Revision — never while it's already In Review,
     * since that would let someone silently reassign departments/approver
     * out from under a review that's already active.
     */
    public function submitForReview(User $user, Trial $trial): bool
    {
        if (! in_array($trial->progress_status, ['Draft', 'Need Revision'], true)) {
            return false;
        }

        return $this->update($user, $trial);
    }

    /**
     * Port of the authorization checks inline in legacy's POST
     * /trials/{id}/approval handler (public/index.php:884-898). Note this is
     * narrower than the approval *queue's* visibility (see
     * Trial::scopeAwaitingApprovalFor()): every Manager-tier role (Manager
     * QAC, Team Leader, Part Leader, Team Leader QA, Team Leader Production
     * — see User::effectiveRole()) can *see* every Ready-for-Approval trial
     * in the queue, but can only actually approve one that's specifically
     * assigned to them via approver_user_id.
     *
     * The blanket "Manager QAC can approve any trial" bypass legacy grants
     * is deliberately dropped for this app (2026-09-22, Phase 2 of the
     * RBAC/Team-master redesign) — only Admin/Super Admin keep an
     * unconditional bypass here. This only affects this Laravel app's own
     * authorization; legacy's own can_approve_trial() is separate PHP code
     * reading the untouched `role` column, so legacy's behavior for these
     * users is completely unchanged.
     */
    public function approve(User $user, Trial $trial): bool
    {
        // Brief 02: nobody approves a trial they prepared (Admin included).
        if (SelfApprovalGuard::isPreparerByEmail($user, $trial->created_by)) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        if (! empty($trial->approver_user_id)) {
            return (int) $trial->approver_user_id === $user->id;
        }

        // No approver picked on the trial: the approvers set in Konfigurasi
        // Lane ("Approval Trial") may decide it — any one of them is enough.
        if (\App\Models\LineConfigurationLane::isTrialApprover($user)) {
            return true;
        }

        // Trials migrated from the legacy app (mostly June 2026) never had an
        // approver picked — legacy let any Manager QAC approve them. Keep that
        // for approver-less *legacy* trials only, so they don't become
        // admin-only; new-app trials always carry an approver.
        return $user->role === 'Manager QAC' && $trial->cameFromLegacyApp();
    }

    /**
     * Additional Attachments (supplementary PDF/images) — deliberately NOT
     * tied to progress_status: the trial's drafter (owner or a granted
     * editor) or any reviewer assigned to one of its department reviews, in
     * any round, may upload at any point, including after Approved/Rejected.
     * Admin may too.
     */
    public function uploadAdditionalAttachment(User $user, Trial $trial): bool
    {
        return $this->additionalAttachmentUploaderRole($user, $trial) !== null;
    }

    /**
     * The original uploader may remove their own file while they still hold
     * drafter/reviewer standing on this trial; Admin may remove any file
     * (e.g. a wrong upload by someone else).
     */
    public function deleteAdditionalAttachment(User $user, Trial $trial, TrialAdditionalAttachment $attachment): bool
    {
        if ((int) $attachment->trial_id !== $trial->id) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        return (int) $attachment->uploaded_by_user_id === $user->id
            && $this->uploadAdditionalAttachment($user, $trial);
    }

    /**
     * 'Drafter', 'Reviewer (DEPT)', 'Admin', or null when the user is none
     * of those.
     */
    public function additionalAttachmentUploaderRole(User $user, Trial $trial): ?string
    {
        if ($user->isTrialOwner($trial) || $user->hasTrialEditPermission($trial->id)) {
            return 'Drafter';
        }

        if ($user->isReviewer()) {
            $department = TrialReview::query()
                ->where('trial_id', $trial->id)
                ->visibleToReviewer($user)
                ->orderByDesc('review_round')
                ->value('department');

            if ($department !== null) {
                return 'Reviewer ('.$department.')';
            }
        }

        return $user->isAdmin() ? 'Admin' : null;
    }

    /**
     * "Hapus" (soft delete) — own Draft trials are deletable by the owner or
     * a granted editor (per direct user request, 2026-10-06, mirroring
     * ipc_app's delete-to-Trash pattern); Admin may delete any non-deleted
     * trial regardless of status, same bypass every other Admin-gated action
     * in this Policy already grants.
     */
    public function delete(User $user, Trial $trial): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $trial->progress_status === 'Draft'
            && ($user->isTrialOwner($trial) || $user->hasTrialEditPermission($trial->id));
    }

    /**
     * Tahap 8b, D5: a trial that already left Draft cannot be deleted
     * directly by its owner; they request it and an Admin decides.
     */
    public function requestDelete(User $user, Trial $trial): bool
    {
        if ($user->isAdmin() || $trial->progress_status === 'Draft') {
            return false;
        }

        return ($user->isTrialOwner($trial) || $user->hasTrialEditPermission($trial->id))
            && ! $this->hasPendingDelete($trial);
    }

    public function decideDelete(User $user, Trial $trial): bool
    {
        return $user->isAdmin() && $this->hasPendingDelete($trial);
    }

    private function hasPendingDelete(Trial $trial): bool
    {
        return Schema::hasTable('vd_trial_delete_requests')
            && TrialDeleteRequest::query()->where('trial_id', $trial->id)->where('status', 'Pending')->exists();
    }

    /**
     * Archive is Admin-only (mirrors ipc_app's `manage-master` route-gated
     * Archive action — see BatchArchiveController) and only ever makes sense
     * for a trial that has actually reached a final decision
     * (Trial::isArchivable()).
     */
    public function archive(User $user, Trial $trial): bool
    {
        return $user->isAdmin() && $trial->isArchivable() && ! $trial->isArchived();
    }

    public function unarchive(User $user, Trial $trial): bool
    {
        return $user->isAdmin() && $trial->isArchived();
    }
}
