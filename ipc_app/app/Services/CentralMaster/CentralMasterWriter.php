<?php

namespace App\Services\CentralMaster;

use App\Models\MasterProduct;
use App\Models\MasterProductBulkCode;
use App\Models\User;

/**
 * Write-through for Master Produk edits made in IPC: identity and bulk codes go
 * to the central master first (CentralMasterUnavailable = nothing saved), then
 * that one FG is synced back into the local copy, then the IPC-owned columns
 * (shelf life, coding formula) are stored locally. Never writes the centre's DB.
 */
class CentralMasterWriter
{
    public function __construct(private CentralMasterClient $client, private SyncCentralMasterProducts $sync) {}

    /**
     * @param  array{fg_code: string, product_name: string, shelf_life_months?: int|null, coding_formula?: string|null, is_active?: bool}  $data
     */
    public function saveProduct(array $data, ?User $user): MasterProduct
    {
        $this->client->saveFinishedGood($data['fg_code'], [
            'name' => $data['product_name'],
            'is_active' => (bool) ($data['is_active'] ?? true),
        ], $this->actor($user));

        $active = (bool) ($data['is_active'] ?? true);
        $product = $this->pull($data['fg_code'], trim($data['product_name']), $active);
        // The centre just accepted exactly this, so the local copy follows even if the read-back was unavailable.
        $product->product_name = trim($data['product_name']);
        $product->is_active = $active;
        if ($product->trashed() && $active) {
            $product->deleted_at = null;
            $product->deleted_by = null;
        }
        foreach (['shelf_life_months', 'coding_formula'] as $own) {
            if (array_key_exists($own, $data)) {
                $product->{$own} = $data[$own];
            }
        }
        $product->save();

        return $product;
    }

    /** Adds (or removes) one bulk code on the centre, then syncs that FG. */
    public function changeBulk(MasterProduct $product, ?User $user, ?string $add, ?string $remove): void
    {
        $fields = ['name' => $product->product_name];
        if ($add !== null && $add !== '') {
            $fields['add_bulk_codes'] = [$add];
        }
        if ($remove !== null && $remove !== '') {
            $fields['remove_bulk_codes'] = [$remove];
        }
        $this->client->saveFinishedGood($product->fg_code, $fields, $this->actor($user));
        if (! $this->sync->apply($product->fg_code)['available']) {
            // Centre not readable from here: mirror the accepted change locally.
            if ($remove !== null && $remove !== '') {
                $product->bulkCodes()->whereRaw('UPPER(bulk_code) = ?', [mb_strtoupper($remove)])->get()->each->delete();
            }
            if ($add !== null && $add !== '') {
                $row = MasterProductBulkCode::withTrashed()->where('master_product_id', $product->id)->whereRaw('UPPER(bulk_code) = ?', [mb_strtoupper($add)])->first()
                    ?? new MasterProductBulkCode(['master_product_id' => $product->id, 'bulk_code' => $add]);
                $row->is_active = true;
                $row->deleted_at = null;
                $row->save();
            }
        }
    }

    /** "Nonaktifkan": the centre flag is the truth, the product stays (batches keep pointing at it). */
    public function deactivate(MasterProduct $product, ?User $user): void
    {
        $this->client->saveFinishedGood($product->fg_code, ['name' => $product->product_name, 'is_active' => false], $this->actor($user));
        $local = $this->pull($product->fg_code, $product->product_name, false);
        $local->is_active = false;
        $local->save();
    }

    private function pull(string $fgCode, string $name, bool $active): MasterProduct
    {
        $this->sync->apply($fgCode);

        $product = MasterProduct::withTrashed()->where('fg_code', mb_strtoupper(trim($fgCode)))->first();
        if ($product === null) {
            // Centre not readable from here (md_* missing): keep the local copy usable.
            $product = new MasterProduct(['fg_code' => mb_strtoupper(trim($fgCode)), 'product_name' => $name, 'is_active' => $active]);
        }

        return $product;
    }

    private function actor(?User $user): string
    {
        return $user !== null ? (string) $user->name : 'IPC';
    }
}
