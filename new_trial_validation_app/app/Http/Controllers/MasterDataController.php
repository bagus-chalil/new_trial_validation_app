<?php

namespace App\Http\Controllers;

use App\Actions\MasterData\SaveBulk;
use App\Actions\MasterData\SaveFinishedGood;
use App\Actions\MasterData\SavePackagingMaterial;
use App\Http\Requests\MasterData\SaveBulkRequest;
use App\Http\Requests\MasterData\SaveFinishedGoodRequest;
use App\Http\Requests\MasterData\SavePackagingMaterialRequest;
use App\Models\MdBulk;
use App\Models\MdFinishedGood;
use App\Models\MdIerpItem;
use App\Models\MdPackagingMaterial;
use App\Services\MasterData\MasterActor;
use App\Support\IerpSupplyType;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Central master data, split by iERP supply type (decision 2026-12-11):
 * FG (1), WIP (2), Bulk (3), Raw Material (6) and Packaging Material (7).
 * FG / Bulk / PM are editable masters (Gate manage-master-data); WIP and Raw
 * Material are read-only lists of the iERP copy (md_ierp_items). IPC maintains
 * FG rows through the internal API (Internal\MasterDataController).
 */
class MasterDataController extends Controller
{
    private const TABS = ['fg', 'wip', 'bulk', 'rm', 'pm'];

    /** Cache key of the five tab counts (about 100k rows to count; changes only on save / import). */
    public const COUNTS_CACHE_KEY = 'master-data.tab-counts';

    private const IERP_COLUMNS = ['ierp_supply_type', 'ierp_status', 'ierp_item_type'];

    private const STATUSES = ['active', 'inactive', 'unverified', 'ierp_mismatch', 'not_in_ierp'];

    public function index(Request $request): Response
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : 'fg';
        $q = trim((string) $request->query('q', ''));
        $status = in_array($request->query('status'), self::STATUSES, true) ? (string) $request->query('status') : '';
        $like = '%'.addcslashes($q, '%_\\').'%';

        $items = match ($tab) {
            'bulk' => $this->bulks($q, $like, $status),
            'pm' => $this->packagingMaterials($q, $like, $status),
            'wip', 'rm' => $this->ierpItems((string) IerpSupplyType::forTab($tab), $q, $like, $status),
            default => $this->finishedGoods($q, $like, $status),
        };

        return Inertia::render('master-data/index', [
            'tab' => $tab,
            'filters' => ['q' => $q, 'status' => $status],
            'items' => [
                'data' => collect($items->items())->map(fn ($m) => $this->row($m))->all(),
                'current_page' => $items->currentPage(),
                'last_page' => $items->lastPage(),
                'per_page' => $items->perPage(),
                'total' => $items->total(),
            ],
            'counts' => $this->counts(),
            'pmTypes' => MdPackagingMaterial::TYPES,
            'can' => ['manage' => Gate::allows('manage-master-data')],
        ]);
    }

    public function storeFinishedGood(SaveFinishedGoodRequest $request, SaveFinishedGood $action): RedirectResponse
    {
        $result = $action($request->validated(), MasterActor::fromUser($request->user()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('central_master.toast.'.($result['action'] === 'create' ? 'created' : 'saved'), ['code' => $result['fg']->fg_code])]);

        Cache::forget(self::COUNTS_CACHE_KEY);

        return back();
    }

    public function storeBulk(SaveBulkRequest $request, SaveBulk $action): RedirectResponse
    {
        $result = $action($request->validated(), MasterActor::fromUser($request->user()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('central_master.toast.'.($result['action'] === 'create' ? 'created' : 'saved'), ['code' => $result['bulk']->bulk_code])]);

        Cache::forget(self::COUNTS_CACHE_KEY);

        return back();
    }

    public function storePackagingMaterial(SavePackagingMaterialRequest $request, SavePackagingMaterial $action): RedirectResponse
    {
        $result = $action($request->validated(), MasterActor::fromUser($request->user()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('central_master.toast.'.($result['action'] === 'create' ? 'created' : 'saved'), ['code' => $result['pm']->pm_code])]);

        Cache::forget(self::COUNTS_CACHE_KEY);

        return back();
    }

    /** Activate / deactivate (rows are never hard-deleted: batches and trials keep pointing at the code). */
    public function toggleActive(
        Request $request,
        string $entity,
        int $id,
        SaveFinishedGood $fg,
        SaveBulk $bulk,
        SavePackagingMaterial $pm,
    ): RedirectResponse {
        Gate::authorize('manage-master-data');
        $actor = MasterActor::fromUser($request->user());

        if ($entity === 'fg') {
            $row = MdFinishedGood::query()->findOrFail($id);
            $fg(['fg_code' => $row->fg_code, 'is_active' => ! $row->is_active], $actor);
        } elseif ($entity === 'bulk') {
            $row = MdBulk::query()->findOrFail($id);
            $bulk(['bulk_code' => $row->bulk_code, 'is_active' => ! $row->is_active], $actor);
        } else {
            $row = MdPackagingMaterial::query()->findOrFail($id);
            $pm(['pm_code' => $row->pm_code, 'is_active' => ! $row->is_active], $actor);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('central_master.toast.saved', ['code' => $row->getAttribute($entity === 'fg' ? 'fg_code' : ($entity === 'bulk' ? 'bulk_code' : 'pm_code'))])]);

        Cache::forget(self::COUNTS_CACHE_KEY);

        return back();
    }

    /** Typeahead over the PM master (tens of thousands of iERP rows, so never sent in full). */
    public function pmSearch(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $like = '%'.addcslashes($q, '%_\\').'%';

        $rows = MdPackagingMaterial::query()
            ->where('is_active', true)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('pm_code', 'like', $like)->orWhere('name', 'like', $like)))
            ->orderBy('pm_code')
            ->limit(20)
            ->get(['pm_code', 'name']);

        return response()->json($rows->map(fn (MdPackagingMaterial $p) => ['code' => $p->pm_code, 'name' => $p->name])->values());
    }

    /** Typeahead over the Bulk master: the FG form picks its Bulk codes from here only. */
    public function bulkSearch(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $like = '%'.addcslashes($q, '%_\\').'%';

        $rows = MdBulk::query()
            ->where('is_active', true)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('bulk_code', 'like', $like)->orWhere('name', 'like', $like)))
            ->orderBy('bulk_code')
            ->limit(20)
            ->get(['bulk_code', 'name']);

        return response()->json($rows->map(fn (MdBulk $b) => ['code' => $b->bulk_code, 'name' => (string) $b->name])->values());
    }

    /** "Tambah Bulk baru" from inside the FG form: the same Bulk master save, answered as JSON so the form stays open. */
    public function quickBulk(SaveBulkRequest $request, SaveBulk $action): JsonResponse
    {
        $result = $action($request->validated(), MasterActor::fromUser($request->user()));

        Cache::forget(self::COUNTS_CACHE_KEY);

        return response()->json(['code' => $result['bulk']->bulk_code, 'name' => (string) $result['bulk']->name]);
    }

    /**
     * Tab counts, cached for 10 minutes and dropped on every save here and on
     * each iERP import; rows written through IPC's internal API show up when
     * the cache expires.
     *
     * @return array<string, int>
     */
    private function counts(): array
    {
        /** @var array<string, int> */
        return Cache::remember(self::COUNTS_CACHE_KEY, now()->addMinutes(10), fn (): array => $this->freshCounts());
    }

    /** @return array<string, int> */
    private function freshCounts(): array
    {
        $ierp = Schema::hasTable('md_ierp_items')
            ? MdIerpItem::query()->whereIn('supply_type', [IerpSupplyType::WIP, IerpSupplyType::RAW_MATERIAL])
                ->groupBy('supply_type')->selectRaw('supply_type, COUNT(*) as n')->pluck('n', 'supply_type')
            : collect();

        return [
            'fg' => MdFinishedGood::query()->count(),
            'wip' => (int) ($ierp[IerpSupplyType::WIP] ?? 0),
            'bulk' => MdBulk::query()->count(),
            'rm' => (int) ($ierp[IerpSupplyType::RAW_MATERIAL] ?? 0),
            'pm' => MdPackagingMaterial::query()->count(),
        ];
    }

    /**
     * The iERP tag columns, when the migration that adds them has run.
     *
     * @return list<string>
     */
    private function ierpColumns(string $table): array
    {
        return Schema::hasColumn($table, 'ierp_supply_type') ? self::IERP_COLUMNS : [];
    }

    /**
     * Filters shared by the three editable masters: the iERP filters compare
     * the row's own tab with the supply type iERP gives its code.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function applyStatus(Builder $query, string $status, string $ownType): Builder
    {
        $hasIerp = Schema::hasColumn($query->getModel()->getTable(), 'ierp_supply_type');

        return $query
            ->when($status === 'active', fn ($w) => $w->where('is_active', 1))
            ->when($status === 'inactive', fn ($w) => $w->where('is_active', 0))
            ->when($status === 'ierp_mismatch' && $hasIerp, fn ($w) => $w->whereNotNull('ierp_supply_type')->where('ierp_supply_type', '!=', $ownType))
            ->when($status === 'not_in_ierp' && $hasIerp, fn ($w) => $w->whereNull('ierp_supply_type'));
    }

    /** @return LengthAwarePaginator<int, MdIerpItem> */
    private function ierpItems(string $supplyType, string $q, string $like, string $status): LengthAwarePaginator
    {
        return MdIerpItem::query()
            ->select(['id', 'item_code', 'name', 'management_type', 'unit', 'status'])
            ->where('supply_type', $supplyType)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('item_code', 'like', $like)->orWhere('name', 'like', $like)->orWhere('management_type', 'like', $like)))
            ->when($status === 'active', fn ($w) => $w->where(fn ($x) => $x->whereNull('status')->orWhere('status', '!=', IerpSupplyType::STATUS_DISCONTINUED)))
            ->when($status === 'inactive', fn ($w) => $w->where('status', IerpSupplyType::STATUS_DISCONTINUED))
            ->orderBy('item_code')
            ->paginate(20)->withQueryString();
    }

    /** @return LengthAwarePaginator<int, MdFinishedGood> */
    private function finishedGoods(string $q, string $like, string $status): LengthAwarePaginator
    {
        return MdFinishedGood::query()
            ->select(['id', 'fg_code', 'name', 'product_type', 'is_active', 'is_verified', 'source', ...$this->ierpColumns('md_finished_goods')])
            ->with(['bulks:id,bulk_code', 'packagingMaterials:id,pm_code'])
            ->when($q !== '', fn ($query) => $query->where(function ($w) use ($like) {
                $w->where('fg_code', 'like', $like)->orWhere('name', 'like', $like)
                    ->orWhereIn('fg_code', fn ($s) => $s->select('fg_code')->from('md_fg_bulks')->where('bulk_code', 'like', $like));
            }))
            ->tap(fn ($query) => $this->applyStatus($query, $status, IerpSupplyType::FG))
            ->when($status === 'unverified', fn ($query) => $query->where('is_verified', 0))
            ->orderBy('fg_code')
            ->paginate(20)->withQueryString();
    }

    /** @return LengthAwarePaginator<int, MdBulk> */
    private function bulks(string $q, string $like, string $status): LengthAwarePaginator
    {
        return MdBulk::query()
            ->select(['id', 'bulk_code', 'name', 'is_active', 'source', ...$this->ierpColumns('md_bulks')])
            ->withCount('finishedGoods')
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('bulk_code', 'like', $like)->orWhere('name', 'like', $like)))
            ->tap(fn ($query) => $this->applyStatus($query, $status, IerpSupplyType::BULK))
            ->orderBy('bulk_code')
            ->paginate(20)->withQueryString();
    }

    /** @return LengthAwarePaginator<int, MdPackagingMaterial> */
    private function packagingMaterials(string $q, string $like, string $status): LengthAwarePaginator
    {
        return MdPackagingMaterial::query()
            ->select(['id', 'pm_code', 'name', 'pm_type', 'supplier', 'uom', 'description', 'is_active', 'is_verified', ...$this->ierpColumns('md_packaging_materials')])
            ->withCount('finishedGoods')
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('pm_code', 'like', $like)->orWhere('name', 'like', $like)->orWhere('supplier', 'like', $like)))
            ->tap(fn ($query) => $this->applyStatus($query, $status, IerpSupplyType::PACKAGING_MATERIAL))
            ->when($status === 'unverified', fn ($query) => $query->where('is_verified', 0))
            ->orderBy('pm_code')
            ->paginate(20)->withQueryString();
    }

    /** @return array<string, mixed> */
    private function row(MdFinishedGood|MdBulk|MdPackagingMaterial|MdIerpItem $m): array
    {
        if ($m instanceof MdIerpItem) {
            return [
                'id' => $m->id, 'code' => $m->item_code, 'name' => $m->name,
                'management_type' => $m->management_type, 'unit' => $m->unit,
                'ierp_status' => $m->status, 'is_active' => $m->isActive(),
            ];
        }

        $ierp = [
            'ierp_supply_type' => $m->getAttribute('ierp_supply_type'),
            'ierp_status' => $m->getAttribute('ierp_status'),
            'ierp_item_type' => $m->getAttribute('ierp_item_type'),
        ];

        if ($m instanceof MdFinishedGood) {
            return [
                'id' => $m->id,
                'fg_code' => $m->fg_code,
                'name' => $m->name,
                'product_type' => $m->product_type,
                'is_active' => $m->is_active,
                'is_verified' => $m->is_verified,
                'source' => $m->source,
                'bulks' => $m->bulks->map(fn (MdBulk $b) => ['code' => $b->bulk_code, 'primary' => (bool) data_get($b, 'pivot.is_primary')])->all(),
                'pm_codes' => $m->packagingMaterials->pluck('pm_code')->all(),
            ] + $ierp;
        }

        if ($m instanceof MdBulk) {
            return [
                'id' => $m->id, 'bulk_code' => $m->bulk_code, 'name' => $m->name, 'is_active' => $m->is_active,
                'source' => $m->source, 'fg_count' => (int) $m->getAttribute('finished_goods_count'),
            ] + $ierp;
        }

        return [
            'id' => $m->id, 'pm_code' => $m->pm_code, 'name' => $m->name, 'pm_type' => $m->pm_type,
            'supplier' => $m->supplier, 'uom' => $m->uom, 'description' => $m->description,
            'is_active' => $m->is_active, 'is_verified' => $m->is_verified,
            'fg_count' => (int) $m->getAttribute('finished_goods_count'),
        ] + $ierp;
    }
}
