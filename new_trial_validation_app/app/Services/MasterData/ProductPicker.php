<?php

namespace App\Services\MasterData;

use App\Models\MdFinishedGood;
use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Product pickers read the central FG master (Master Produk was taken down).
 * The picked value stays products.id because trials_header and others still
 * reference it; the shown name comes from the FG master, one entry per FG code
 * (lowest product id), and an FG switched off in the master leaves the list.
 * A product without a real FG code stays selectable under its own name until
 * it is completed in the FG master.
 */
class ProductPicker
{
    /** @return Collection<int, Product> */
    public static function all(?int $limit = null): Collection
    {
        $products = Product::query()->where('is_active', 1)->whereNull('deleted_at')
            ->orderBy('id')->get(['id', 'product_name', 'finish_good_code']);

        $fgs = Schema::hasTable('md_finished_goods')
            ? MdFinishedGood::query()->whereIn('fg_code', $products->pluck('finish_good_code')->filter()->unique()->all())->get(['fg_code', 'name', 'is_active'])->keyBy('fg_code')
            : collect();

        $seen = [];
        $out = $products->filter(function (Product $p) use ($fgs, &$seen) {
            $code = trim((string) $p->finish_good_code);
            $fg = $fgs->get($code);
            if ($fg !== null) {
                if (! $fg->is_active || isset($seen[$code])) {
                    return false;
                }
                $seen[$code] = true;
                $p->product_name = (string) $fg->name;
            }

            return true;
        })->sortBy(fn (Product $p) => mb_strtolower((string) $p->product_name))->values();

        return $limit === null ? $out : $out->take($limit)->values();
    }
}
