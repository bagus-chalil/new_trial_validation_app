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
use App\Models\MdPackagingMaterial;
use App\Services\MasterData\MasterActor;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Central FG / Bulk / Packaging Material master (Tahap M). One page with three
 * tabs; everybody logged in reads, PIE and Admin edit (Gate manage-master-data).
 * IPC maintains the same rows through the internal API (Internal\MasterDataController).
 */
class MasterDataController extends Controller
{
    private const TABS = ['fg', 'bulk', 'pm'];

    public function index(Request $request): Response
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : 'fg';
        $q = trim((string) $request->query('q', ''));
        $status = in_array($request->query('status'), ['active', 'inactive', 'unverified'], true) ? (string) $request->query('status') : '';
        $like = '%'.addcslashes($q, '%_\\').'%';

        $items = match ($tab) {
            'bulk' => $this->bulks($q, $like, $status),
            'pm' => $this->packagingMaterials($q, $like, $status),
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
            'counts' => [
                'fg' => MdFinishedGood::query()->count(),
                'bulk' => MdBulk::query()->count(),
                'pm' => MdPackagingMaterial::query()->count(),
            ],
            'pmOptions' => MdPackagingMaterial::query()->where('is_active', 1)->orderBy('pm_code')
                ->get(['pm_code', 'name', 'pm_type'])
                ->map(fn ($p) => ['value' => $p->pm_code, 'label' => $p->pm_code.' — '.$p->name])->values(),
            'pmTypes' => MdPackagingMaterial::TYPES,
            'can' => ['manage' => Gate::allows('manage-master-data')],
        ]);
    }

    public function storeFinishedGood(SaveFinishedGoodRequest $request, SaveFinishedGood $action): RedirectResponse
    {
        $result = $action($request->validated(), MasterActor::fromUser($request->user()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('central_master.toast.'.($result['action'] === 'create' ? 'created' : 'saved'), ['code' => $result['fg']->fg_code])]);

        return back();
    }

    public function storeBulk(SaveBulkRequest $request, SaveBulk $action): RedirectResponse
    {
        $result = $action($request->validated(), MasterActor::fromUser($request->user()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('central_master.toast.'.($result['action'] === 'create' ? 'created' : 'saved'), ['code' => $result['bulk']->bulk_code])]);

        return back();
    }

    public function storePackagingMaterial(SavePackagingMaterialRequest $request, SavePackagingMaterial $action): RedirectResponse
    {
        $result = $action($request->validated(), MasterActor::fromUser($request->user()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('central_master.toast.'.($result['action'] === 'create' ? 'created' : 'saved'), ['code' => $result['pm']->pm_code])]);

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

        return back();
    }

    /** @return LengthAwarePaginator<int, MdFinishedGood> */
    private function finishedGoods(string $q, string $like, string $status): LengthAwarePaginator
    {
        return MdFinishedGood::query()
            ->with(['bulks', 'packagingMaterials:id,pm_code,name'])
            ->when($q !== '', fn ($query) => $query->where(function ($w) use ($like) {
                $w->where('fg_code', 'like', $like)->orWhere('name', 'like', $like)
                    ->orWhere('brand_customer', 'like', $like)
                    ->orWhereIn('fg_code', fn ($s) => $s->select('fg_code')->from('md_fg_bulks')->where('bulk_code', 'like', $like));
            }))
            ->when($status === 'active', fn ($query) => $query->where('is_active', 1))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', 0))
            ->when($status === 'unverified', fn ($query) => $query->where('is_verified', 0))
            ->orderBy('fg_code')
            ->paginate(20)->withQueryString();
    }

    /** @return LengthAwarePaginator<int, MdBulk> */
    private function bulks(string $q, string $like, string $status): LengthAwarePaginator
    {
        return MdBulk::query()->withCount('finishedGoods')
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('bulk_code', 'like', $like)->orWhere('name', 'like', $like)))
            ->when($status === 'active', fn ($query) => $query->where('is_active', 1))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', 0))
            ->orderBy('bulk_code')
            ->paginate(20)->withQueryString();
    }

    /** @return LengthAwarePaginator<int, MdPackagingMaterial> */
    private function packagingMaterials(string $q, string $like, string $status): LengthAwarePaginator
    {
        return MdPackagingMaterial::query()->withCount('finishedGoods')
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('pm_code', 'like', $like)->orWhere('name', 'like', $like)->orWhere('supplier', 'like', $like)))
            ->when($status === 'active', fn ($query) => $query->where('is_active', 1))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', 0))
            ->when($status === 'unverified', fn ($query) => $query->where('is_verified', 0))
            ->orderBy('pm_code')
            ->paginate(20)->withQueryString();
    }

    /** @return array<string, mixed> */
    private function row(MdFinishedGood|MdBulk|MdPackagingMaterial $m): array
    {
        if ($m instanceof MdFinishedGood) {
            return [
                'id' => $m->id,
                'fg_code' => $m->fg_code,
                'name' => $m->name,
                'brand_customer' => $m->brand_customer,
                'product_type' => $m->product_type,
                'is_active' => $m->is_active,
                'is_verified' => $m->is_verified,
                'source' => $m->source,
                'bulks' => $m->bulks->map(fn (MdBulk $b) => ['code' => $b->bulk_code, 'primary' => (bool) data_get($b, 'pivot.is_primary')])->all(),
                'pm_codes' => $m->packagingMaterials->pluck('pm_code')->all(),
            ];
        }

        if ($m instanceof MdBulk) {
            return [
                'id' => $m->id, 'bulk_code' => $m->bulk_code, 'name' => $m->name, 'is_active' => $m->is_active,
                'source' => $m->source, 'fg_count' => (int) $m->getAttribute('finished_goods_count'),
            ];
        }

        return [
            'id' => $m->id, 'pm_code' => $m->pm_code, 'name' => $m->name, 'pm_type' => $m->pm_type,
            'supplier' => $m->supplier, 'uom' => $m->uom, 'description' => $m->description,
            'is_active' => $m->is_active, 'is_verified' => $m->is_verified,
            'fg_count' => (int) $m->getAttribute('finished_goods_count'),
        ];
    }
}
