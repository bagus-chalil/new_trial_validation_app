<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMasterProductBulkCodeRequest;
use App\Models\MasterProduct;
use App\Models\MasterProductBulkCode;
use App\Services\CentralMaster\CentralMasterUnavailable;
use App\Services\CentralMaster\CentralMasterWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MasterProductBulkCodeController extends Controller
{
    /** Bulk codes are central data: add/remove goes to the master pusat, then this FG is synced back. */
    public function store(StoreMasterProductBulkCodeRequest $request, MasterProduct $masterProduct, CentralMasterWriter $writer): RedirectResponse
    {
        $data = $request->validated();
        $existing = isset($data['id']) ? MasterProductBulkCode::find($data['id']) : null;
        $active = $request->boolean('is_active', true);
        $new = $data['bulk_code'];

        $add = $active ? $new : null;
        $remove = null;
        if ($existing && (! $active || mb_strtoupper($existing->bulk_code) !== mb_strtoupper($new))) {
            $remove = $existing->bulk_code;
        }

        try {
            $writer->changeBulk($masterProduct, $request->user(), $add, $remove);
        } catch (CentralMasterUnavailable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $existing ? 'Bulk code diperbarui di master pusat.' : 'Bulk code ditambahkan ke master pusat.');
    }

    public function destroy(MasterProduct $masterProduct, MasterProductBulkCode $bulkCode, Request $request, CentralMasterWriter $writer): RedirectResponse
    {
        abort_unless($bulkCode->master_product_id === $masterProduct->id, 404);

        try {
            $writer->changeBulk($masterProduct, $request->user(), null, $bulkCode->bulk_code);
        } catch (CentralMasterUnavailable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Bulk code dihapus dari master pusat.');
    }
}
