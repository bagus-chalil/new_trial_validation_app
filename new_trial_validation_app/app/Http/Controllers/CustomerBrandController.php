<?php

namespace App\Http\Controllers;

use App\Models\MdBrand;
use App\Models\MdCustomer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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

    public function store(Request $request): RedirectResponse
    {
        $id = $request->filled('id') ? (int) $request->input('id') : null;
        Gate::authorize($id === null ? 'add-customers' : 'manage-master-data');

        // "kki ces" means KKI-CES: every stored code uses hyphens, so fix it instead of refusing it.
        $request->merge([
            'code' => self::normalizeCode((string) $request->input('code')),
            'name' => trim((string) preg_replace('/\s+/u', ' ', (string) $request->input('name'))),
        ]);

        $data = $request->validate([
            'id' => ['nullable', 'integer'],
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9-]+$/'],
            'name' => ['required', 'string', 'max:200', Rule::unique('md_customers', 'name')->ignore($id)],
            'customer_code' => ['nullable', 'string', 'max:20'],
            'category' => ['nullable', 'string', 'max:60'],
            'brands' => ['nullable', 'string', 'max:5000'],
        ], [
            'code.required' => __('customer_brand.guide.code_required'),
            'code.regex' => __('customer_brand.guide.code_format'),
            'code.max' => __('customer_brand.guide.code_max'),
            'name.required' => __('customer_brand.guide.name_required'),
            'name.unique' => $this->nameTakenMessage((string) $request->input('name')),
        ]);

        $names = collect(preg_split('/[\r\n,]+/', (string) ($data['brands'] ?? '')) ?: [])
            ->map(fn ($b) => mb_substr(trim((string) $b), 0, 150))->filter()->unique()->values();

        DB::transaction(function () use ($id, $data, $names) {
            $customer = $id === null ? new MdCustomer(['source' => 'manual']) : MdCustomer::query()->findOrFail($id);
            $customer->code = strtoupper(trim($data['code']));
            $customer->name = trim($data['name']);
            $customer->customer_code = trim((string) ($data['customer_code'] ?? '')) ?: null;
            $customer->category = trim((string) ($data['category'] ?? '')) ?: null;
            if ($id === null) {
                $customer->is_active = true;
            }
            $customer->save();

            // The list is the truth: brands left out are switched off (history stays), new ones added.
            foreach ($names as $name) {
                MdBrand::query()->updateOrCreate(['customer_id' => $customer->id, 'name' => $name], ['is_active' => true]);
            }
            MdBrand::query()->where('customer_id', $customer->id)->whereNotIn('name', $names->all())->update(['is_active' => false]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('customer_brand.toast.saved', ['name' => $data['name']])]);

        return back();
    }

    private static function normalizeCode(string $code): string
    {
        return trim((string) preg_replace('/[\s_-]+/u', '-', strtoupper(trim($code))), '-');
    }

    /** Say which customer already has this name and what to do, instead of only "already used". */
    private function nameTakenMessage(string $name): string
    {
        $existing = MdCustomer::query()->where('name', $name)->first();
        if ($existing === null) {
            return '';
        }

        return __($existing->is_active ? 'customer_brand.guide.name_taken' : 'customer_brand.guide.name_taken_inactive', [
            'name' => $existing->name,
            'code' => $existing->code,
        ]);
    }

    /** Quick add of one brand to an existing customer (popup inside other forms). Additive only. */
    public function storeBrand(Request $request, int $customer): RedirectResponse
    {
        Gate::authorize('add-customers');

        $row = MdCustomer::query()->findOrFail($customer);
        $data = $request->validate(['name' => ['required', 'string', 'max:150']]);
        $name = mb_substr(trim($data['name']), 0, 150);

        // Switching a brand back on is a change to the master, not an addition.
        if (Gate::denies('manage-master-data')
            && MdBrand::query()->where('customer_id', $row->id)->where('name', $name)->where('is_active', false)->exists()) {
            throw ValidationException::withMessages(['name' => __('customer_brand.guide.brand_inactive', ['brand' => $name])]);
        }

        MdBrand::query()->updateOrCreate(['customer_id' => $row->id, 'name' => $name], ['is_active' => true]);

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
