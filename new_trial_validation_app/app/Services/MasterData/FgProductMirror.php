<?php

namespace App\Services\MasterData;

use App\Models\MdFinishedGood;
use App\Models\Product;
use Illuminate\Support\Facades\Schema;

/**
 * Master Produk was taken down: the central FG master is the one place a
 * product is created. The legacy `products` table stays only as a mirror,
 * because trials_header (and the legacy app) still reference products.id.
 * A mirror row is created once per FG code; existing rows are never renamed
 * (several product rows may share a code on purpose, e.g. versions).
 */
class FgProductMirror
{
    /** Bulk loads (IPC seed) do not create mirrors; they are made when the FG is first used or edited by hand. */
    public const SKIP_SOURCES = ['ipc_seed'];

    public static function ensure(MdFinishedGood $fg): ?Product
    {
        $code = trim((string) $fg->fg_code);
        if ($code === '' || ! Schema::hasTable('products')) {
            return null;
        }

        $existing = Product::query()->where('finish_good_code', $code)->whereNull('deleted_at')->orderBy('id')->first();
        if ($existing !== null) {
            return $existing;
        }

        $product = new Product;
        $product->product_name = (string) $fg->name;
        $product->finish_good_code = $code;
        $product->is_active = (bool) $fg->is_active;
        $product->save();

        return $product;
    }
}
