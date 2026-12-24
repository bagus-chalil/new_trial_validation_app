<?php

namespace App\Http\Controllers;

use App\Actions\MasterData\SaveCustomer;
use App\Models\MdBrand;
use App\Models\MdCustomer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Customer (the company that orders) and Brand (what it sells) master. Everybody
 * logged in reads; QA and Admin edit (Gate manage-master-data); PRNI may only
 * add new customers and new brands (Gate add-customers), never change or switch
 * anything on or off.
 */
class CustomerBrandController extends Controller
{
    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $status = in_array($request->query('status'), ['active', 'inactive'], true) ? (string) $request->query('status') : '';
        $like = '%'.addcslashes($q, '%_\\').'%';

        $rows = MdCustomer::query()
            ->with(['brands' => fn ($b) => $b->orderBy('name')])
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x
                ->where('name', 'like', $like)->orWhere('code', 'like', $like)->orWhere('customer_code', 'like', $like)
                ->orWhereHas('brands', fn ($b) => $b->where('name', 'like', $like))))
            ->when($status === 'active', fn ($w) => $w->where('is_active', true))
            ->when($status === 'inactive', fn ($w) => $w->where('is_active', false))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('master-data/customers', [
            'customers' => [
                'data' => $rows->getCollection()->map(fn (MdCustomer $c) => [
                    'id' => $c->id,
                    'code' => $c->code,
                    'name' => $c->name,
                    'customer_code' => $c->customer_code,
                    'category' => $c->category,
                    'is_active' => $c->is_active,
                    'brands' => $c->brands->where('is_active', true)->pluck('name')->values()->all(),
                ])->values(),
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
                'links' => $rows->linkCollection()->all(),
            ],
            'filters' => ['q' => $q, 'status' => $status],
            'counts' => ['customers' => MdCustomer::query()->count(), 'brands' => MdBrand::query()->where('is_active', true)->count()],
            'categories' => MdCustomer::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category')->values(),
            'can' => [
                'manage' => Gate::allows('manage-master-data'),
                'add' => Gate::allows('add-customers'),
            ],
        ]);
    }

    public function store(Request $request, SaveCustomer $save): RedirectResponse
    {
        Gate::authorize($request->filled('id') ? 'manage-master-data' : 'add-customers');

        $customer = $save($request->only(['id', 'code', 'name', 'customer_code', 'category', 'brands']));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('customer_brand.toast.saved', ['name' => $customer->name])]);

        return back();
    }

    /** Quick add of one brand to an existing customer (popup inside other forms). Additive only. */
    public function storeBrand(Request $request, int $customer, SaveCustomer $save): RedirectResponse
    {
        Gate::authorize('add-customers');

        $row = MdCustomer::query()->findOrFail($customer);
        $data = $request->validate(['name' => ['required', 'string', 'max:150']]);
        $save->addBrand($row, $data['name'], $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('customer_brand.toast.saved', ['name' => $row->name])]);

        return back();
    }

    public function toggleActive(int $customer): RedirectResponse
    {
        Gate::authorize('manage-master-data');

        $row = MdCustomer::query()->findOrFail($customer);
        $row->is_active = ! $row->is_active;
        $row->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('customer_brand.toast.saved', ['name' => $row->name])]);

        return back();
    }
}
