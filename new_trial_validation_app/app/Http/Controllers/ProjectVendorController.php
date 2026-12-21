<?php

namespace App\Http\Controllers;

use App\Http\Requests\Projects\SaveVendorContactRequest;
use App\Models\ActivityLog;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\VendorContact;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The vendor contact book that pre-fills a Purchase Order's "To" block, like
 * the old tracker's "Daftar Vendor" settings. A PO keeps its own copy of the
 * vendor fields, so editing or removing a contact here never changes a PO.
 */
class ProjectVendorController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('access-finance');

        $q = trim((string) $request->query('q', ''));
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';

        $poCounts = PurchaseOrder::query()
            ->whereNull('deleted_at')
            ->selectRaw('LOWER(vendor_name) as vendor_key, COUNT(*) as total')
            ->groupBy('vendor_key')
            ->pluck('total', 'vendor_key');

        $vendors = VendorContact::query()
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('name', 'like', $like)
                ->orWhere('contact', 'like', $like)
                ->orWhere('email', 'like', $like)))
            ->orderBy('name')
            ->get()
            ->map(fn (VendorContact $v) => [
                'id' => $v->id,
                'name' => $v->name,
                'contact' => (string) $v->contact,
                'phone' => (string) $v->phone,
                'email' => (string) $v->email,
                'address' => (string) $v->address,
                'po_count' => (int) ($poCounts[mb_strtolower((string) $v->name)] ?? 0),
            ])
            ->values();

        return Inertia::render('projects/vendors', [
            'vendors' => $vendors,
            'filters' => ['q' => $q],
        ]);
    }

    public function store(SaveVendorContactRequest $request): RedirectResponse
    {
        $vendor = VendorContact::create($request->payload());
        $this->log($request->user(), 'CREATE', $vendor, null, $vendor->only(['name', 'contact', 'phone', 'email', 'address']));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.vendors.created')]);

        return back();
    }

    public function update(SaveVendorContactRequest $request, VendorContact $vendor): RedirectResponse
    {
        $old = $vendor->only(['name', 'contact', 'phone', 'email', 'address']);
        $vendor->fill($request->payload())->save();
        $this->log($request->user(), 'UPDATE', $vendor, $old, $vendor->only(['name', 'contact', 'phone', 'email', 'address']));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.vendors.updated')]);

        return back();
    }

    public function destroy(Request $request, VendorContact $vendor): RedirectResponse
    {
        Gate::authorize('access-finance');

        $old = $vendor->only(['name', 'contact', 'phone', 'email', 'address']);
        $vendor->delete();
        $this->log($request->user(), 'DELETE', $vendor, $old, null);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.vendors.deleted')]);

        return back();
    }

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    private function log(?User $user, string $action, VendorContact $vendor, ?array $old, ?array $new): void
    {
        if ($user === null) {
            return;
        }

        ActivityLog::create([
            'user_id' => $user->id,
            'user_name' => $user->name,
            'user_role' => $user->role,
            'action' => $action,
            'module' => 'PROJECT_VENDOR',
            'record_id' => (string) $vendor->id,
            'record_label' => (string) $vendor->name,
            'old_data' => $old === null ? null : json_encode($old),
            'new_data' => $new === null ? null : json_encode($new),
        ]);
    }
}
