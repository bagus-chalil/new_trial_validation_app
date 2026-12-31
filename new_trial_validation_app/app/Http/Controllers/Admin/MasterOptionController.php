<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreMasterOptionRequest;
use App\Models\MasterOption;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Port of the /admin/masters (/templates/master) block in the legacy app's
 * public/index.php: paginated list with edit-in-place, create-or-update-by-
 * id-or-(type,name) upsert, soft delete. Gated by the existing `manage-master`
 * Gate (App\Providers\AppServiceProvider), the same check legacy's
 * can_manage_master() performs.
 *
 * `role_category` is "privileged": only Super Admin sees it here. Review teams
 * and departments live on /admin/users instead (ELSEWHERE_TYPES).
 */
class MasterOptionController extends Controller
{
    public const BASE_TYPES = [
        'validation_category',
        'validation_scope',
        'machine_used',
        'product_type',
        'product_category',
        'attachment_category',
        'improvement_type',
        'project_category',
        'project_vendor',
    ];

    public const PRIVILEGED_TYPES = [
        'role_category',
    ];

    /** Kept on /admin/users (company structure and review teams), so never listed or changed here. */
    public const ELSEWHERE_TYPES = ['department', 'reviewer_department'];

    public function index(Request $request): Response
    {
        Gate::authorize('manage-master');

        $isSuperAdmin = $request->user()->isSuperAdmin();

        $visible = fn () => MasterOption::query()
            ->where('is_active', 1)
            ->whereNull('deleted_at')
            ->whereNotIn('type', self::ELSEWHERE_TYPES)
            ->when(! $isSuperAdmin, fn ($query) => $query->whereNotIn('type', self::PRIVILEGED_TYPES));

        $allTypes = $isSuperAdmin ? array_merge(self::BASE_TYPES, self::PRIVILEGED_TYPES) : self::BASE_TYPES;
        $typeFilter = in_array($request->query('type'), $allTypes, true) ? (string) $request->query('type') : null;
        $search = trim((string) $request->query('q', ''));

        $typeCounts = $visible()->selectRaw('type, COUNT(*) as total')->groupBy('type')->pluck('total', 'type');

        $options = $visible()
            ->when($typeFilter, fn ($query) => $query->where('type', $typeFilter))
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->orderBy('type')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        $editOption = null;
        if ($request->filled('edit') && ctype_digit((string) $request->query('edit'))) {
            $editOption = MasterOption::where('id', (int) $request->query('edit'))
                ->where('is_active', 1)
                ->whereNotIn('type', self::ELSEWHERE_TYPES)
                ->first();

            if ($editOption && in_array($editOption->type, self::PRIVILEGED_TYPES, true) && ! $isSuperAdmin) {
                $editOption = null;
            }
        }

        return Inertia::render('admin/masters/index', [
            'options' => $options,
            'editOption' => $editOption,
            'types' => self::BASE_TYPES,
            'filters' => ['type' => $typeFilter, 'q' => $search],
            'typeCounts' => $typeCounts,
        ]);
    }

    public function store(StoreMasterOptionRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $id = ! empty($data['id']) ? (int) $data['id'] : null;

        try {
            if ($id) {
                $option = MasterOption::whereNotIn('type', self::ELSEWHERE_TYPES)->find($id);
                if (! $option) {
                    return back()->withErrors(['name' => __('master_data.errors.master_not_found')])->withInput();
                }
                $option->type = $data['type'];
                $option->name = $data['name'];
                $option->sort_order = $data['sort_order'] ?? 0;
                $option->is_active = true;
                $option->deleted_at = null;
                $option->deleted_by = null;
                $option->save();
            } else {
                $option = MasterOption::where('type', $data['type'])->where('name', $data['name'])->first()
                    ?? new MasterOption(['type' => $data['type'], 'name' => $data['name']]);
                $option->sort_order = $data['sort_order'] ?? 0;
                $option->is_active = true;
                $option->deleted_at = null;
                $option->deleted_by = null;
                $option->save();
            }
        } catch (QueryException $e) {
            return back()->withErrors(['name' => __('master_data.errors.master_duplicate')])->withInput();
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $id ? __('master_data.toast.master_updated') : __('master_data.toast.master_created'),
        ]);

        return to_route('admin.masters.index');
    }

    public function destroy(Request $request, MasterOption $masterOption): RedirectResponse
    {
        Gate::authorize('manage-master');
        abort_if(in_array($masterOption->type, self::ELSEWHERE_TYPES, true), 404);

        if (in_array($masterOption->type, self::PRIVILEGED_TYPES, true) && ! $request->user()->isSuperAdmin()) {
            return back()->withErrors(['name' => __('master_data.errors.master_privileged_delete')]);
        }

        $masterOption->is_active = false;
        $masterOption->deleted_at = Carbon::now();
        $masterOption->deleted_by = $request->user()->id;
        $masterOption->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('master_data.toast.master_deleted')]);

        return to_route('admin.masters.index');
    }
}
