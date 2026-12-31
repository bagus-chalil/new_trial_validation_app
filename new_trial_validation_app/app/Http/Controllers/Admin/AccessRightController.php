<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GrantDraftPermissionRequest;
use App\Http\Requests\Admin\StoreReviewerDepartmentRequest;
use App\Http\Requests\Admin\UpdateReviewerDepartmentRequest;
use App\Models\MasterOption;
use App\Models\Trial;
use App\Models\TrialEditPermission;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Actions behind the "Tim Reviewer" and "Izin Edit Draft" tabs of
 * /admin/users: reviewer-department master and draft-trial edit permissions.
 * Super Admin only (`manage-access-rights`).
 */
class AccessRightController extends Controller
{
    /** The old "Hak Akses" page: now tabs of /admin/users. */
    public function index(): RedirectResponse
    {
        return to_route('admin.users.index');
    }

    public function storeReviewerDepartment(StoreReviewerDepartmentRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $name = User::normalizeDepartment($data['name']);

        if ($name === '') {
            return back()->withErrors(['name' => __('admin.validation.department_name_required')]);
        }

        $option = MasterOption::firstWhere(['type' => 'reviewer_department', 'name' => $name])
            ?? new MasterOption(['type' => 'reviewer_department', 'name' => $name]);
        $option->sort_order = (int) ($data['sort_order'] ?? 0);
        $option->is_active = true;
        $option->deleted_at = null;
        $option->deleted_by = null;
        $option->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.toast.department_saved')]);

        return to_route('admin.users.index', ['tab' => 'reviewers']);
    }

    public function updateReviewerDepartment(UpdateReviewerDepartmentRequest $request, MasterOption $reviewerDepartment): RedirectResponse
    {
        abort_if($reviewerDepartment->type !== 'reviewer_department', 404);

        $data = $request->validated();

        // Renaming this row in place is exactly what makes review_team_id
        // (Phase 1 of the RBAC/Team-master redesign) safe: every user who
        // references this master_options row by id automatically picks up
        // the new name, while anything that already snapshotted the old
        // name as plain text (e.g. trials_review.department) is unaffected.
        $reviewerDepartment->name = User::normalizeDepartment($data['name']);
        if (array_key_exists('sort_order', $data) && $data['sort_order'] !== null) {
            $reviewerDepartment->sort_order = (int) $data['sort_order'];
        }
        if (array_key_exists('is_active', $data) && $data['is_active'] !== null) {
            $reviewerDepartment->is_active = (bool) $data['is_active'];
        }
        $reviewerDepartment->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.toast.department_updated')]);

        return to_route('admin.users.index', ['tab' => 'reviewers']);
    }

    public function destroyReviewerDepartment(Request $request, MasterOption $reviewerDepartment): RedirectResponse
    {
        Gate::authorize('manage-access-rights');
        abort_if($reviewerDepartment->type !== 'reviewer_department', 404);

        $reviewerDepartment->is_active = false;
        $reviewerDepartment->deleted_at = Carbon::now();
        $reviewerDepartment->deleted_by = $request->user()->id;
        $reviewerDepartment->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.toast.department_deleted')]);

        return to_route('admin.users.index', ['tab' => 'reviewers']);
    }

    public function grantPermission(GrantDraftPermissionRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $trial = Trial::query()
            ->where('id', $data['trial_id'])
            ->where('progress_status', 'Draft')
            ->whereNull('deleted_at')
            ->first();

        $targetUserQuery = User::query()
            ->where('id', $data['user_id'])
            ->where('is_active', 1)
            ->whereNull('deleted_at');
        User::applyEffectiveRoleIn($targetUserQuery, ['Staff']);
        $targetUser = $targetUserQuery->first();

        if (! $trial || ! $targetUser) {
            return back()->withErrors(['trial_id' => __('admin.validation.invalid_draft_or_staff')]);
        }

        if (strcasecmp(trim((string) $trial->created_by), trim($targetUser->email)) === 0) {
            return back()->withErrors(['user_id' => __('admin.validation.owner_already_has_access')]);
        }

        $permission = TrialEditPermission::firstOrNew(['trial_id' => $trial->id, 'user_id' => $targetUser->id]);
        $permission->can_edit = true;
        $permission->granted_by = $request->user()->id;
        $permission->granted_at = Carbon::now();
        $permission->revoked_by = null;
        $permission->revoked_at = null;
        $permission->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.toast.permission_granted')]);

        return to_route('admin.users.index', ['tab' => 'permissions']);
    }

    public function revokePermission(Request $request, TrialEditPermission $permission): RedirectResponse
    {
        Gate::authorize('manage-access-rights');

        if (is_null($permission->revoked_at)) {
            $permission->can_edit = false;
            $permission->revoked_by = $request->user()->id;
            $permission->revoked_at = Carbon::now();
            $permission->save();

            Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.toast.permission_revoked')]);
        }

        return to_route('admin.users.index', ['tab' => 'permissions']);
    }
}
