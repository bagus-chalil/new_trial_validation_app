<?php

namespace App\Http\Controllers;

use App\Exports\MasterProductsTemplateExport;
use App\Http\Requests\StoreMasterProductRequest;
use App\Models\MasterProduct;
use App\Models\MasterProductBulkCode;
use App\Services\CentralMaster\CentralMasterUnavailable;
use App\Services\CentralMaster\CentralMasterWriter;
use App\Services\CentralMaster\SyncCentralMasterProducts;
use App\Support\SearchTerm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MasterProductController extends Controller
{
    public function index(Request $request): Response
    {
        // The chip counts follow the search, so they are built from the same base query.
        $searched = MasterProduct::query()
            ->when($request->string('q')->toString(), function ($query, $q) {
                // Each word may be in the name, FG code or any of the product's bulk codes.
                foreach (SearchTerm::tokens($q) as $token) {
                    $like = SearchTerm::like($token);
                    $query->where(fn ($word) => $word
                        ->where('product_name', 'like', $like)
                        ->orWhere('fg_code', 'like', $like)
                        ->orWhereIn('id', MasterProductBulkCode::query()
                            ->select('master_product_id')
                            ->where('bulk_code', 'like', $like)));
                }
            });

        $products = (clone $searched)
            ->withCount('bulkCodes')
            ->with(['bulkCodes' => fn ($query) => $query->orderBy('bulk_code')])
            ->when($request->string('bulk')->toString(), fn ($query, $bulk) => match ($bulk) {
                'with' => $query->has('bulkCodes'),
                'without' => $query->doesntHave('bulkCodes'),
                default => $query,
            })
            ->orderBy('product_name')
            ->paginate(20)
            ->withQueryString();

        $total = (clone $searched)->count();
        $withBulkCodes = (clone $searched)->has('bulkCodes')->count();

        return Inertia::render('masters/products/index', [
            'products' => $products,
            'filters' => $request->only('q', 'bulk'),
            'centralMasterUrl' => config('services.trial_app.public_url') ? rtrim((string) config('services.trial_app.public_url'), '/').'/master-data' : null,
            'bulkCodeCounts' => [
                'all' => $total,
                'with' => $withBulkCodes,
                'without' => $total - $withBulkCodes,
            ],
        ]);
    }

    /** Identity (FG code, name, active) is written to the central master first; shelf life / coding formula stay here. */
    public function store(StoreMasterProductRequest $request, CentralMasterWriter $writer): RedirectResponse
    {
        $data = $request->validated();
        $existing = isset($data['id']) ? MasterProduct::find($data['id']) : null;
        if ($existing) {
            // The FG code is the central key; it is not editable here.
            $data['fg_code'] = $existing->fg_code;
            $data['is_active'] = $data['is_active'] ?? $existing->is_active;
        }

        try {
            $writer->saveProduct($data, $request->user());
        } catch (CentralMasterUnavailable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $existing ? 'Produk diperbarui di master pusat.' : 'Produk ditambahkan ke master pusat.');
    }

    /** "Nonaktifkan": the central flag decides; the product (and its batches) stay. */
    public function destroy(MasterProduct $masterProduct, Request $request, CentralMasterWriter $writer): RedirectResponse
    {
        try {
            $writer->deactivate($masterProduct, $request->user());
        } catch (CentralMasterUnavailable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Produk dinonaktifkan di master pusat.');
    }

    public function sync(SyncCentralMasterProducts $sync): RedirectResponse
    {
        $r = $sync->apply();
        if (! $r['available']) {
            return back()->with('error', 'Master pusat tidak dapat dibaca. Tidak ada yang diubah.');
        }

        return back()->with('success', "Sinkron selesai: {$r['created']} produk baru, {$r['updated']} diperbarui.");
    }

    public function template(): BinaryFileResponse
    {
        return Excel::download(new MasterProductsTemplateExport, 'template-master-produk.xlsx');
    }
}
