<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Models\ActivityLog;
use App\Models\MasterOption;
use App\Models\Trial;
use App\Models\TrialEditPermission;
use App\Models\User;
use App\Services\Org\OrgDirectoryMatcher;
use App\Services\Org\OrgStructure;
use App\Services\Org\ReviewTeams;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Pengguna & Hak Akses" (/admin/users): the one place for accounts, roles,
 * the company structure, review teams and draft-edit permissions. Every Admin
 * manages accounts (tab "users"); what an existing account may do, and the
 * other tabs, are for Super Admin (`manage-access-rights`).
 */
class UserController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', User::class);

        $canManageRights = $request->user()->can('manage-access-rights');
        $tab = (string) $request->query('tab', 'users');
        if (! $canManageRights || ! in_array($tab, ['users', 'structure', 'reviewers', 'permissions'], true)) {
            $tab = 'users';
        }

        return Inertia::render('admin/users/index', [
            'tab' => $tab,
            'canManageRights' => $canManageRights,
            'canChangeRights' => $this->canChangeRights($request),
            'tabCounts' => $this->tabCounts(),
            ...match ($tab) {
                'structure' => $this->structureTab(),
                'reviewers' => $this->reviewersTab(),
                'permissions' => $this->permissionsTab(),
                default => $this->usersTab($request),
            },
        ]);
    }

    /** @return array<string, mixed> */
    private function usersTab(Request $request): array
    {
        $org = app(OrgStructure::class);
        $search = trim((string) $request->query('q', ''));
        $unitId = $request->integer('unit') ?: null;
        $unmapped = $request->boolean('unmapped');
        $role = (string) $request->query('role', '');
        $status = in_array($request->query('status'), ['active', 'inactive'], true) ? (string) $request->query('status') : '';
        $team = in_array($request->query('team'), OrgStructure::WORK_TEAMS, true) ? (string) $request->query('team') : '';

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
            ->when($unitId !== null, fn ($query) => $query->whereIn('org_unit_id', $org->subtreeIds((int) $unitId)))
            ->when($unmapped, fn ($query) => $query->whereNull('org_unit_id'))
            ->when($role !== '', fn ($query) => $query->where('role', $role))
            ->when($status !== '', fn ($query) => $query->where('is_active', $status === 'active'))
            ->when($team !== '', fn ($query) => $query->inWorkTeam($team))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();

        $matcher = new OrgDirectoryMatcher;
        $unitOf = fn (array $person): ?int => $org->idByNames([$person[0], $person[1], $person[2]]);

        $users->setCollection($users->getCollection()->map(function (User $user) use ($org, $matcher, $unitOf): User {
            $suggestion = null;
            if ($user->org_unit_id === null) {
                $person = $matcher->find($user->name, $user->email, $user->department, $user->review_unit, fn (array $p) => $org->workTeam($unitOf($p)));
                $suggestion = $person === null ? $org->idByDepartment($user->department) : $unitOf($person);
            }

            return $user->forceFill([
                'org_label' => $org->label($user->org_unit_id),
                'work_teams' => $user->workTeams(),
                'review_team' => $user->reviewDepartmentsForUser()[0] ?? null,
                'review_choice' => ReviewTeams::choiceOf($user),
                'suggested_unit_id' => $suggestion,
                'suggested_label' => $org->label($suggestion),
            ]);
        }));

        $roles = User::roleCategories();
        if (! $request->user()->isSuperAdmin() && self::hasActiveSuperAdmin()) {
            $roles = array_values(array_diff($roles, ['Super Admin']));
        }

        return [
            'users' => $users,
            'roleCategories' => $roles,
            'orgUnits' => $org->tree(),
            'reviewTeams' => User::reviewTeams(),
            'stats' => $this->stats(),
            'filters' => ['q' => $search, 'unit' => $unitId, 'unmapped' => $unmapped, 'role' => $role, 'status' => $status, 'team' => $team],
            // Only read when somebody's panel is opened.
            'history' => Inertia::optional(fn (): array => $this->rightsHistory($request->integer('person'))),
        ];
    }

    /** @return array{users: int, structure: int, reviewers: int, permissions: int} */
    private function tabCounts(): array
    {
        return [
            'users' => User::query()->whereNull('deleted_at')->count(),
            'structure' => app(OrgStructure::class)->units()->count(),
            'reviewers' => count(User::reviewerDepartmentCodes()),
            'permissions' => $this->activePermissions()->count(),
        ];
    }

    /**
     * The numbers above the list. They count every account, whatever filter is on.
     *
     * @return array{total: int, active: int, inactive: int, unmapped: int, roles: array<string, int>, teams: array<string, int>}
     */
    private function stats(): array
    {
        $users = User::query()->whereNull('deleted_at')->get();
        $teams = [];
        foreach (OrgStructure::WORK_TEAMS as $team) {
            $teams[$team] = $users->filter(fn (User $u) => $u->worksFor($team))->count();
        }

        return [
            'total' => $users->count(),
            'active' => $users->where('is_active', true)->count(),
            'inactive' => $users->where('is_active', false)->count(),
            'unmapped' => $users->whereNull('org_unit_id')->count(),
            'roles' => array_map(intval(...), $users->countBy(fn (User $u) => (string) $u->role)->sortDesc()->all()),
            'teams' => $teams,
        ];
    }

    /**
     * The last changes to somebody's role, place and review team.
     *
     * @return list<array{id: int, action: string, by: string|null, at: string|null, changes: list<array{field: string, from: string|null, to: string|null}>}>
     */
    private function rightsHistory(int $userId): array
    {
        return array_values(ActivityLog::query()
            ->where('module', 'USER')
            ->where('record_id', (string) $userId)
            ->whereIn('action', ['CREATE', 'UPDATE_RIGHTS', 'UNIFY_ROLE', 'ORG_MAPPING', 'REACTIVATE'])
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->map(function (ActivityLog $log): array {
                $old = json_decode((string) $log->old_data, true) ?: [];
                $new = json_decode((string) $log->new_data, true) ?: [];
                $changes = [];
                foreach (['role', 'org_unit', 'department', 'review_team'] as $field) {
                    $from = $old[$field] ?? null;
                    $to = $new[$field] ?? null;
                    // The place already says the department.
                    if (! array_key_exists($field, $new) || $from === $to || ($field === 'department' && isset($new['org_unit']))) {
                        continue;
                    }
                    $changes[] = ['field' => $field, 'from' => $from, 'to' => $to];
                }

                return [
                    'id' => $log->id,
                    'action' => (string) $log->action,
                    'by' => $log->user_name,
                    'at' => $log->created_at === null ? null : Carbon::parse($log->created_at)->toIso8601String(),
                    'changes' => $changes,
                ];
            })->all());
    }

    /**
     * People as shown on the structure and review team tabs.
     *
     * @return list<array{id: int, name: string, email: string, role: string, is_active: bool, org_unit_id: int|null, org_label: string, work_team: string|null, review_team: string|null}>
     */
    private function people(): array
    {
        $org = app(OrgStructure::class);

        return array_values(User::query()->whereNull('deleted_at')->orderBy('name')->get()->map(fn (User $u): array => [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'role' => (string) $u->role,
            'is_active' => (bool) $u->is_active,
            'org_unit_id' => $u->org_unit_id,
            'org_label' => $org->label($u->org_unit_id),
            'work_team' => $u->homeTeam(),
            'review_team' => $u->reviewDepartmentsForUser()[0] ?? null,
        ])->all());
    }

    /** @return array<string, mixed> */
    private function reviewersTab(): array
    {
        return ['reviewerDepartments' => $this->reviewerDepartments(), 'people' => $this->people()];
    }

    /** @return Builder<TrialEditPermission> */
    private function activePermissions(): Builder
    {
        return TrialEditPermission::query()
            ->where('can_edit', 1)
            ->whereNull('revoked_at')
            ->whereHas('trial', fn ($q) => $q->whereNull('deleted_at'));
    }

    /** @return array<string, mixed> */
    private function structureTab(): array
    {
        return [
            'orgUnits' => app(OrgStructure::class)->tree(),
            'people' => $this->people(),
            'workTeams' => OrgStructure::WORK_TEAMS,
        ];
    }

    /** @return Collection<int, MasterOption> */
    private function reviewerDepartments(): Collection
    {
        return MasterOption::query()
            ->where('type', 'reviewer_department')
            ->where('is_active', 1)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'sort_order', 'is_active']);
    }

    /** @return array<string, mixed> */
    private function permissionsTab(): array
    {
        $staff = User::query()->where('is_active', 1)->whereNull('deleted_at');
        User::applyEffectiveRoleIn($staff, ['Staff']);

        return [
            'draftTrials' => Trial::query()
                ->where('progress_status', 'Draft')
                ->whereNull('deleted_at')
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->limit(100)
                ->get(['id', 'trial_code', 'product_name', 'created_by', 'created_at']),
            'staffUsers' => $staff->orderBy('name')->orderBy('email')->get(['id', 'name', 'email']),
            'draftPermissions' => $this->activePermissions()
                ->with(['trial:id,trial_code,product_name,created_by', 'user:id,name,email', 'grantedBy:id,name,email'])
                ->orderByDesc('granted_at')
                ->orderByDesc('id')
                ->get(),
        ];
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $existing = $request->target();
        Gate::authorize($existing ? 'update' : 'create', $existing ?? User::class);

        $user = $existing ?? new User;
        $before = $this->rights($user);

        $user->name = $data['name'];
        $user->email = $data['email'];
        $user->role = $data['role'] ?? $user->role;
        $this->place($user, $data);

        if ($user->role === 'Super Admin' && $before['role'] !== 'Super Admin' && ! $request->user()->isSuperAdmin() && self::hasActiveSuperAdmin()) {
            return back()->withErrors(['role' => __('admin.validation.super_admin_only')])->withInput();
        }

        $after = $this->rights($user);
        if ($existing && $after !== $before) {
            if ($existing->id === $request->user()->id) {
                return back()->withErrors(['role' => __('admin.validation.cannot_edit_self')])->withInput();
            }
            if (! $this->canChangeRights($request)) {
                return back()->withErrors(['role' => __('admin.validation.rights_super_admin_only')])->withInput();
            }
        }

        // password_hash, is_active, deleted_at and deleted_by are left out of
        // User's #[Fillable] on purpose, so they are set one by one here.
        if (filled($data['password'] ?? null)) {
            $user->password_hash = Hash::make($data['password']);
        }
        $wasInactive = $existing !== null && (! $existing->is_active || $existing->deleted_at !== null);
        $user->is_active = true;
        $user->deleted_at = null;
        $user->deleted_by = null;
        $user->save();

        if ($wasInactive) {
            $this->logReactivation($request, $user);
        }
        if ($after !== $before) {
            $this->logRights($request, $user, $existing ? $before : null, $after);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $existing ? __('admin.toast.user_updated') : __('admin.toast.user_created'),
        ]);

        return $existing ? back() : to_route('admin.users.index');
    }

    /**
     * Applies the chosen place in the company and review team. Saving an
     * account that isn't placed yet leaves its old department text alone.
     *
     * @param  array<string, mixed>  $data
     */
    private function place(User $user, array $data): void
    {
        if (array_key_exists('org_unit_id', $data)) {
            $unitId = $data['org_unit_id'] === null ? null : (int) $data['org_unit_id'];
            if ($unitId !== $user->org_unit_id) {
                $user->org_unit_id = $unitId;
                $user->department = app(OrgStructure::class)->departmentName($unitId);
            }
        }

        if (isset($data['review_team'])) {
            ReviewTeams::apply($user, (string) $data['review_team']);
        }
    }

    /**
     * What decides the account's rights, to compare before and after.
     *
     * @return array{role: string|null, department: string|null, org_unit: string, review_team: string|null}
     */
    private function rights(User $user): array
    {
        return [
            'role' => $user->role,
            'department' => $user->department,
            'org_unit' => app(OrgStructure::class)->label($user->org_unit_id),
            'review_team' => $user->reviewDepartmentsForUser()[0] ?? null,
        ];
    }

    /** Super Admin, or any Admin as long as the app has no Super Admin yet. */
    private function canChangeRights(Request $request): bool
    {
        return $request->user()->can('manage-access-rights') || ! self::hasActiveSuperAdmin();
    }

    /**
     * Reversible deactivate/reactivate (e.g. a resigned employee). Unlike
     * destroy(), the row stays in the list and deleted_at is untouched, so
     * history stays attributable and the account can be switched back on.
     */
    public function toggleActive(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('delete', $user);

        $user->is_active = ! $user->is_active;
        $user->save();

        if ($user->is_active) {
            $this->logReactivation($request, $user);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $user->is_active
                ? __('admin.toast.user_reactivated')
                : __('admin.toast.user_deactivated'),
        ]);

        return back();
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('delete', $user);

        $user->is_active = false;
        $user->deleted_at = Carbon::now();
        $user->deleted_by = $request->user()->id;
        $user->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.toast.user_deactivated')]);

        return to_route('admin.users.index');
    }

    private static function hasActiveSuperAdmin(): bool
    {
        $query = User::where('is_active', 1)->whereNull('deleted_at');
        User::applyEffectiveRoleIn($query, ['Super Admin']);

        return $query->exists();
    }

    /**
     * @param  array<string, string|null>|null  $before
     * @param  array<string, string|null>  $after
     */
    private function logRights(Request $request, User $user, ?array $before, array $after): void
    {
        ActivityLog::create([
            'user_id' => $request->user()->id,
            'user_name' => $request->user()->name,
            'user_role' => $request->user()->role,
            'action' => $before === null ? 'CREATE' : 'UPDATE_RIGHTS',
            'module' => 'USER',
            'record_id' => (string) $user->id,
            'record_label' => $user->email,
            'old_data' => $before === null ? null : json_encode($before, JSON_UNESCAPED_UNICODE),
            'new_data' => json_encode($after, JSON_UNESCAPED_UNICODE),
        ]);
    }

    /** Restarts the inactive-account clock so a switched-on account is not turned off again next night. */
    private function logReactivation(Request $request, User $user): void
    {
        $admin = $request->user();

        ActivityLog::create([
            'user_id' => $admin?->id,
            'user_name' => $admin?->name,
            'user_role' => $admin?->role,
            'action' => 'REACTIVATE',
            'module' => 'USER',
            'record_id' => (string) $user->id,
            'record_label' => $user->email,
        ]);
    }
}
