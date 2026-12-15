<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Port of the /admin/users (and /settings/users) block in the legacy app's
 * public/index.php (list, save/upsert-by-email, soft-delete). Role-category
 * master data and the separate Access Rights screen are ported later.
 */
class UserController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', User::class);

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

        $roleCategories = User::roleCategories();
        $hasSuperAdmin = self::hasActiveSuperAdmin();
        if (! $request->user()->isSuperAdmin() && $hasSuperAdmin) {
            $roleCategories = array_values(array_filter($roleCategories, fn ($role) => $role !== 'Super Admin'));
        }

        return Inertia::render('admin/users/index', [
            'users' => $users,
            'roleCategories' => $roleCategories,
            'filters' => ['q' => $search],
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $role = $data['role'];

        if ($role === 'Super Admin' && ! $request->user()->isSuperAdmin() && self::hasActiveSuperAdmin()) {
            return back()->withErrors(['role' => __('admin.validation.super_admin_only')])->withInput();
        }

        // The edit dialog identifies the row by id, not by email — email
        // itself is an editable field here, so matching by email would treat
        // "edit + change email" as a brand new user instead of updating the
        // existing row (this was a real bug: it silently created a duplicate
        // row and left the original untouched).
        $existing = isset($data['id'])
            ? User::where('id', $data['id'])->firstOrFail()
            : User::where('email', $data['email'])->first();
        if ($existing) {
            Gate::authorize('update', $existing);
        } else {
            Gate::authorize('create', User::class);
        }

        // Set attributes directly rather than mass-assigning: password_hash,
        // is_active, deleted_at and deleted_by are intentionally excluded
        // from User's #[Fillable] list since they shouldn't be settable from
        // arbitrary request input.
        // `department` is a legacy-shared attribute (see the 2026-09-14
        // review_unit migration doc comment) — this form no longer edits it,
        // so an existing user's value is left untouched and a brand new user
        // simply gets none (nullable column; only relevant to the still-live
        // legacy app, which has its own admin screen for it).
        $user = $existing ?? new User(['email' => $data['email']]);
        $user->name = $data['name'];
        $user->email = $data['email'];
        $user->role = $role;
        // Empty password on an existing user = keep the current one.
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

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $existing ? __('admin.toast.user_updated') : __('admin.toast.user_created'),
        ]);

        return to_route('admin.users.index');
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

    /**
     * Whether an active Super Admin currently exists — checked against each
     * user's *effective* role (User::applyEffectiveRoleIn(), Phase 2 of the
     * RBAC/Team-master redesign), not just the legacy-shared `role` column,
     * since a Super Admin promoted via Access Rights only ever has that
     * reflected in `app_role`.
     */
    private static function hasActiveSuperAdmin(): bool
    {
        $query = User::where('is_active', 1)->whereNull('deleted_at');
        User::applyEffectiveRoleIn($query, ['Super Admin']);

        return $query->exists();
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
