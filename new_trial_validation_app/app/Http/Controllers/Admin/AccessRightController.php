<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GrantDraftPermissionRequest;
use App\Http\Requests\Admin\StoreReviewerDepartmentRequest;
use App\Http\Requests\Admin\UpdateReviewerDepartmentRequest;
use App\Http\Requests\Admin\UpdateUserRoleRequest;
use App\Models\MasterOption;
use App\Models\Trial;
use App\Models\TrialEditPermission;
use App\Models\User;
use App\Services\Validation\ValidationRoles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Port of the /admin/access-rights block in the legacy app's
 * public/index.php: user role/department reassignment, reviewer-department
 * master CRUD, and draft-trial edit-permission grant/revoke. Unlike Users/
 * Products/Parameters, every action here is Super-Admin-only (legacy's
 * is_super_admin() check, no Admin fallback) — see the `manage-access-rights`
 * Gate in App\Providers\AppServiceProvider.
 */
class AccessRightController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('manage-access-rights');

        $search = trim((string) $request->query('q', ''));

        $users = User::query()
            ->whereNull('deleted_at')
            ->when($search !== '', function ($query) use ($search) {
                $like = "%{$search}%";
                $query->where(function ($q) use ($like) {
                    $q->where('name', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('role', 'like', $like)
                        ->orWhere('department', 'like', $like);
                });
            })
            ->orderBy('role')
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        $editUser = null;
        if ($request->filled('edit') && ctype_digit((string) $request->query('edit'))) {
            $editUser = User::where('id', (int) $request->query('edit'))
                ->whereNull('deleted_at')
                ->first();
        }

        $reviewerDepartments = MasterOption::query()
            ->where('type', 'reviewer_department')
            ->where('is_active', 1)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'sort_order', 'is_active']);

        $draftTrials = Trial::query()
            ->where('progress_status', 'Draft')
            ->whereNull('deleted_at')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get(['id', 'trial_code', 'product_name', 'created_by', 'created_at']);

        $staffUsersQuery = User::query()
            ->where('is_active', 1)
            ->whereNull('deleted_at');
        User::applyEffectiveRoleIn($staffUsersQuery, ['Staff']);
        $staffUsers = $staffUsersQuery
            ->orderBy('name')
            ->orderBy('email')
            ->get(['id', 'name', 'email']);

        $draftPermissions = TrialEditPermission::query()
            ->with(['trial:id,trial_code,product_name,created_by', 'user:id,name,email', 'grantedBy:id,name,email'])
            ->where('can_edit', 1)
            ->whereNull('revoked_at')
            ->whereHas('trial', fn ($q) => $q->whereNull('deleted_at'))
            ->orderByDesc('granted_at')
            ->orderByDesc('id')
            ->get();

        return Inertia::render('admin/access-rights/index', [
            'users' => $users,
            'filters' => ['q' => $search],
            'editUser' => $editUser,
            'roleCategories' => User::roleCategories(),
            'reviewerDepartments' => $reviewerDepartments,
            'departments' => User::departmentNames(),
            'departmentsWithDuties' => ValidationRoles::DEPARTMENTS_WITH_DUTIES,
            'draftTrials' => $draftTrials,
            'staffUsers' => $staffUsers,
            'draftPermissions' => $draftPermissions,
        ]);
    }

    public function updateRole(UpdateUserRoleRequest $request, User $user): RedirectResponse
    {
        if ($user->id === $request->user()->id) {
            return back()->withErrors(['app_role' => __('admin.validation.cannot_edit_self')]);
        }

        $data = $request->validated();
        $appRole = trim($data['app_role']);

        if (! in_array($appRole, User::roleCategories(), true)) {
            return back()->withErrors(['app_role' => __('admin.validation.invalid_role')]);
        }

        // `department` is a legacy-shared attribute, never derived from Role or
        // Review Team. Since 2026-12-29 it is picked from the Department
        // master; only an explicit choice changes it ("__none" clears it).
        $department = $data['department'] ?? null;
        if ($department !== null) {
            $user->department = $department === '__none' ? null : $department;
        }

        // Phase 2 of the RBAC/Team-master redesign (see memory
        // rbac_team_lane_redesign_2026_09_22): this writes the this-app-owned
        // `app_role` column, never the legacy-shared `role` column — legacy
        // hardcodes literal checks against role strings like 'Manager QAC'
        // (../app/bootstrap.php), which this screen must never rewrite.
        // User::effectiveRole() reads app_role first, falling back to a
        // mapped `role` only while app_role is still unset.
        $user->app_role = $appRole;

        // Phase 1 of the RBAC/Team-master redesign (see memory
        // rbac_team_lane_redesign_2026_09_22): the Review Team picker now
        // posts review_team_id (a master_options row id). review_unit — the
        // old free-text column — is kept in sync going forward (set to the
        // resolved row's normalized name, or null) purely for backward
        // compatibility, since several places still query it directly
        // (raw `UPPER(TRIM(review_unit))` lookups in TrialReportController,
        // CreateNotification, SubmitTrialForReviewRequest, etc.) rather than
        // going through reviewDepartmentsForUser().
        $reviewTeamId = $data['review_team_id'] ?? null;
        $user->review_team_id = $reviewTeamId;
        $user->review_unit = $reviewTeamId !== null
            ? User::normalizeDepartment(MasterOption::query()->whereKey($reviewTeamId)->value('name'))
            : null;

        $user->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.toast.role_updated')]);

        return to_route('admin.access-rights.index');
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

        return to_route('admin.access-rights.index');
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

        return to_route('admin.access-rights.index');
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

        return to_route('admin.access-rights.index');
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

        return to_route('admin.access-rights.index');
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

        return to_route('admin.access-rights.index');
    }
}
