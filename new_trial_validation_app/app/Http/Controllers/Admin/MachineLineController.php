<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Machines\GenerateLineCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreMachineLineRequest;
use App\Http\Requests\Admin\StorePlantRequest;
use App\Models\ActivityLog;
use App\Models\Equipment;
use App\Models\MachineLine;
use App\Models\Plant;
use App\Services\Machines\LineDashboard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Machine master (Cosmax Line Specification Database 2026): lines + plants
 * here, equipment in EquipmentController. Staff/Admin via `manage-machines`.
 * The line code is kept on update so IPC's reference never breaks.
 */
class MachineLineController extends Controller
{
    public function index(Request $request, LineDashboard $dashboard): Response
    {
        Gate::authorize('manage-machines');

        $filterKeys = ['q', 'category', 'status', 'plant_id', 'ipc'];
        $hasFilters = $request->hasAny($filterKeys) && collect($filterKeys)->contains(fn ($k) => $request->filled($k));
        // Excel opens on its Dashboard sheet; any search/filter belongs to the line list.
        $tab = $request->query('tab', $hasFilters ? 'lines' : 'dashboard');
        $tab = in_array($tab, ['dashboard', 'lines'], true) ? $tab : 'dashboard';

        $lines = null;
        if ($tab === 'lines') {
            $q = trim((string) $request->query('q', ''));
            $lines = MachineLine::query()
                ->with('plant:id,code,name')
                ->withCount('equipment')
                ->withCount(['equipment as no_qty_count' => fn ($e) => $e->whereNull('qty')])
                ->withSum('equipment as qty_sum', 'qty')
                ->when($q !== '', function ($query) use ($q) {
                    $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
                    $query->where(fn ($w) => $w->where('line_code', 'like', $like)->orWhere('name', 'like', $like)
                        ->orWhere('line_type', 'like', $like)->orWhere('area', 'like', $like)
                        ->orWhere('products', 'like', $like)->orWhere('pic', 'like', $like));
                })
                ->when($request->filled('category'), fn ($query) => $query->where('category', $request->query('category')))
                ->when($request->filled('status'), fn ($query) => $query->where('status', $request->query('status')))
                ->when($request->filled('ipc'), fn ($query) => $request->query('ipc') === 'none'
                    ? $query->whereNull('ipc_category')
                    : $query->where('ipc_category', $request->query('ipc')))
                ->when($request->filled('plant_id'), fn ($query) => $query->where('plant_id', (int) $request->query('plant_id')))
                ->orderBy('category')->orderBy('line_code')
                ->paginate(20)->withQueryString();

            $lines->getCollection()->each(function (MachineLine $l) {
                $l->setAttribute('data_check', LineDashboard::dataCheck($l, (int) $l->equipment_count));
                $l->setAttribute('total_units', LineDashboard::totalUnits((int) $l->no_qty_count, (int) $l->qty_sum));
            });
        }

        return Inertia::render('admin/machines/index', [
            'tab' => $tab,
            'dashboard' => $tab === 'dashboard' ? $dashboard->build() : null,
            'lines' => $lines,
            'firstLineId' => MachineLine::query()->orderBy('category')->orderBy('line_code')->value('id'),
            'plants' => Plant::query()->orderBy('code')->get(['id', 'code', 'name', 'address', 'is_active']),
            'options' => $this->options(),
            'filters' => $request->only('q', 'category', 'status', 'plant_id', 'ipc'),
        ]);
    }

    /** Line Search sheet: one line with its info block and the full equipment spec list. */
    public function show(MachineLine $line): Response
    {
        Gate::authorize('manage-machines');

        $equipment = $line->equipment()->get();
        $equipment->each(fn (Equipment $e) => $e->setAttribute('condition_check', LineDashboard::conditionCheck($e)));
        $noQty = $equipment->whereNull('qty')->count();

        return Inertia::render('admin/machines/show', [
            'line' => $line->load('plant:id,code,name')->setAttribute(
                'data_check',
                LineDashboard::dataCheck($line, $equipment->count()),
            ),
            'equipment' => $equipment,
            'summary' => [
                'equipment' => $equipment->count(),
                'units' => LineDashboard::totalUnits($noQty, (int) $equipment->sum('qty')),
            ],
            'allLines' => MachineLine::query()->orderBy('category')->orderBy('line_code')->get(['id', 'line_code', 'name']),
            'plants' => Plant::query()->orderBy('code')->get(['id', 'code', 'name', 'address', 'is_active']),
            'options' => $this->options(),
        ]);
    }

    public function store(StoreMachineLineRequest $request, GenerateLineCode $generateCode): RedirectResponse
    {
        $data = $request->validated();
        $data['is_active'] = $request->boolean('is_active', true);
        $id = ! empty($data['id']) ? (int) $data['id'] : null;
        unset($data['id']);

        if ($id) {
            $line = MachineLine::findOrFail($id);
            unset($data['line_code']); // trace key never changes after creation
            $line->fill($data)->save();
        } else {
            $data['line_code'] = strtoupper($data['line_code'] ?? '') ?: $generateCode($data['category']);
            $line = MachineLine::create($data);
        }

        $this->log($request, $id ? 'UPDATE' : 'CREATE', $line->id, $line->line_code);
        Inertia::flash('toast', ['type' => 'success', 'message' => __($id ? 'machines.toast.updated' : 'machines.toast.created', ['code' => $line->line_code])]);

        return back();
    }

    public function destroy(Request $request, MachineLine $line): RedirectResponse
    {
        Gate::authorize('manage-machines');

        $line->deleted_by = $request->user()->id;
        $line->is_active = false;
        $line->save();
        $line->delete();
        $this->log($request, 'DELETE', $line->id, $line->line_code);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('machines.toast.deleted')]);

        return to_route('admin.machines.index');
    }

    public function storePlant(StorePlantRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['is_active'] = $request->boolean('is_active', true);
        $id = ! empty($data['id']) ? (int) $data['id'] : null;
        unset($data['id']);
        $data['code'] = strtoupper($data['code']);

        $plant = $id ? Plant::findOrFail($id) : new Plant;
        $plant->fill($data)->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('machines.toast.plant_saved')]);

        return back();
    }

    public function destroyPlant(Request $request, Plant $plant): RedirectResponse
    {
        Gate::authorize('manage-machines');

        if (MachineLine::where('plant_id', $plant->id)->exists()) {
            return back()->withErrors(['plant' => __('machines.errors.plant_in_use')]);
        }

        $plant->deleted_by = $request->user()->id;
        $plant->save();
        $plant->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('machines.toast.plant_deleted')]);

        return back();
    }

    /** @return array<string, array<int, string>> */
    private function options(): array
    {
        return [
            'categories' => MachineLine::CATEGORIES,
            'ipcCategories' => MachineLine::IPC_CATEGORIES,
            'statuses' => MachineLine::STATUSES,
            'automation' => MachineLine::AUTOMATION,
            'capacityUnits' => MachineLine::CAPACITY_UNITS,
            'equipmentTypes' => Equipment::TYPES,
            'conditions' => Equipment::CONDITIONS,
            'manualStatuses' => Equipment::MANUAL_STATUSES,
        ];
    }

    private function log(Request $request, string $action, int $id, string $label): void
    {
        $user = $request->user();
        ActivityLog::create([
            'user_id' => $user->id,
            'user_name' => $user->name,
            'user_role' => $user->role,
            'action' => $action,
            'module' => 'MACHINE',
            'record_id' => (string) $id,
            'record_label' => $label,
            'old_data' => null,
            'new_data' => null,
        ]);
    }
}
