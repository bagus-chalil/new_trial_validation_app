<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveOrgUnitRequest;
use App\Models\ActivityLog;
use App\Models\OrgUnit;
use App\Models\User;
use App\Services\Org\OrgStructure;
use App\Services\Org\ReviewTeams;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Company structure Division > Team > Part (tab "Struktur Organisasi" of
 * /admin/users). Super Admin only: the work team set here gives everybody
 * below it their rights.
 */
class OrgUnitController extends Controller
{
    public function store(SaveOrgUnitRequest $request, OrgStructure $org): RedirectResponse
    {
        $data = $request->validated();
        $parentId = isset($data['parent_id']) ? (int) $data['parent_id'] : null;

        $unit = OrgUnit::create([
            'parent_id' => $parentId,
            'level' => OrgUnit::LEVELS[count($org->path($parentId))],
            'name' => trim($data['name']),
            'work_team' => $data['work_team'] ?? null,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);
        $this->log($request, 'CREATE', $unit, null);

        return $this->done('admin.toast.org_saved');
    }

    public function update(SaveOrgUnitRequest $request, OrgUnit $orgUnit, OrgStructure $org): RedirectResponse
    {
        abort_if($orgUnit->deleted_at !== null, 404);

        $data = $request->validated();
        $before = $orgUnit->only(['name', 'work_team']);

        DB::transaction(function () use ($request, $orgUnit, $org, $data, $before): void {
            // Everybody whose review team simply follows the structure keeps following it.
            $people = User::query()->whereIn('org_unit_id', $org->subtreeIds($orgUnit->id))->get();
            $following = $people->filter(fn (User $u) => $u->review_unit !== null && ReviewTeams::choiceOf($u) === ReviewTeams::AUTO)->modelKeys();

            $orgUnit->fill([
                'name' => trim($data['name']),
                'work_team' => $data['work_team'] ?? null,
                'sort_order' => (int) ($data['sort_order'] ?? $orgUnit->sort_order),
            ])->save();

            foreach ($people as $user) {
                $user->department = $org->departmentName($user->org_unit_id);
                if (in_array($user->id, $following, true)) {
                    ReviewTeams::apply($user, ReviewTeams::AUTO);
                }
                $user->save();
            }

            $this->log($request, 'UPDATE', $orgUnit, $before);
        });

        return $this->done('admin.toast.org_saved');
    }

    public function destroy(Request $request, OrgUnit $orgUnit, OrgStructure $org): RedirectResponse
    {
        Gate::authorize('manage-access-rights');

        if (count($org->subtreeIds($orgUnit->id)) > 1) {
            return back()->withErrors(['org' => __('admin.org.errors.has_children')]);
        }
        if (User::query()->where('org_unit_id', $orgUnit->id)->whereNull('deleted_at')->exists()) {
            return back()->withErrors(['org' => __('admin.org.errors.has_people')]);
        }

        $orgUnit->is_active = false;
        $orgUnit->deleted_at = Carbon::now();
        $orgUnit->deleted_by = $request->user()->id;
        $orgUnit->save();
        $this->log($request, 'DELETE', $orgUnit, $orgUnit->only(['name', 'work_team']));

        return $this->done('admin.toast.org_deleted');
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __($message)]);

        return to_route('admin.users.index', ['tab' => 'structure']);
    }

    /** @param array<string, mixed>|null $before */
    private function log(Request $request, string $action, OrgUnit $unit, ?array $before): void
    {
        ActivityLog::create([
            'user_id' => $request->user()->id,
            'user_name' => $request->user()->name,
            'user_role' => $request->user()->role,
            'action' => $action,
            'module' => 'ORG_UNIT',
            'record_id' => (string) $unit->id,
            'record_label' => app(OrgStructure::class)->label($unit->id) ?: $unit->name,
            'old_data' => $before === null ? null : json_encode($before, JSON_UNESCAPED_UNICODE),
            'new_data' => $action === 'DELETE' ? null : json_encode($unit->only(['name', 'work_team']), JSON_UNESCAPED_UNICODE),
        ]);
    }
}
