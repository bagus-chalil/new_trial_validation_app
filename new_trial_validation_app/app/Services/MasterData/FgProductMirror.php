<?php

namespace App\Services\MasterData;

use App\Models\MdBulk;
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

    private static bool $paused = false;

    /**
     * Runs a bulk load without creating mirror rows (the IPC seed re-saves
     * thousands of existing FGs; a mirror is made later when an FG is used).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withoutMirroring(callable $callback): mixed
    {
        $before = self::$paused;
        self::$paused = true;
        try {
            return $callback();
        } finally {
            self::$paused = $before;
        }
    }

    public static function paused(): bool
    {
        return self::$paused;
    }

    /**
     * Mixing makes a Bulk, so its product can be a Bulk code: the mirror row
     * carries the bulk code in finish_good_code (no FG master row has that code,
     * so the picker keeps showing the products row's own name).
     */
    public static function ensureBulk(MdBulk $bulk): ?Product
    {
        $code = trim((string) $bulk->bulk_code);
        if ($code === '' || ! Schema::hasTable('products')) {
            return null;
        }

        $existing = Product::query()->where('finish_good_code', $code)->whereNull('deleted_at')->orderBy('id')->first();
        if ($existing !== null) {
            return $existing;
        }

        $name = trim((string) $bulk->name);
        if (Product::query()->where('product_name', $name)->exists()) {
            $name = mb_substr($name, 0, 200 - mb_strlen($code) - 3).' ('.$code.')';
        }

        $product = new Product;
        $product->product_name = $name;
        $product->finish_good_code = $code;
        $product->is_active = (bool) $bulk->is_active;
        $product->save();

        return $product;
    }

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

        // products.product_name is unique; two FGs may share a name (e.g. a reformulation under a new code).
        $name = trim((string) $fg->name);
        if (Product::query()->where('product_name', $name)->exists()) {
            $name = mb_substr($name, 0, 200 - mb_strlen($code) - 3).' ('.$code.')';
        }

        $product = new Product;
        $product->product_name = $name;
        $product->finish_good_code = $code;
        $product->is_active = (bool) $fg->is_active;
        $product->save();

        return $product;
    }
}
