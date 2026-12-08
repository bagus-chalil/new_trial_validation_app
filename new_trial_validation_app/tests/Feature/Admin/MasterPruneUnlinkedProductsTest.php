<?php

use App\Models\Product;
use App\Models\Trial;

/*
 * Master Produk take-down: products without a real FG code are soft deleted only
 * when nothing else references them.
 */

function ppProduct(string $name, ?string $fg): Product
{
    $p = new Product;
    $p->product_name = $name;
    $p->finish_good_code = $fg;
    $p->is_active = 1;
    $p->save();

    return $p;
}

test('dry run writes nothing', function () {
    $free = ppProduct('Free product', 'N/A');

    $this->artisan('master:prune-unlinked-products')->assertSuccessful();

    expect(Product::find($free->id)->deleted_at)->toBeNull();
});

test('apply soft deletes only unlinked products without an FG code', function () {
    $free = ppProduct('Free product', '');
    $linked = ppProduct('Linked product', 'n/a');
    $real = ppProduct('Real FG product', 'FG-REAL-1');

    $trial = new Trial;
    $trial->trial_code = 'TRIAL-PP-1';
    $trial->product_id = $linked->id;
    $trial->product_name = 'Linked product';
    $trial->product_type = 'Tube';
    $trial->progress_status = 'Draft';
    $trial->save();

    $this->artisan('master:prune-unlinked-products --apply')->assertSuccessful();

    expect(Product::find($free->id)->deleted_at)->not->toBeNull()
        ->and(Product::find($linked->id)->deleted_at)->toBeNull()
        ->and(Product::find($real->id)->deleted_at)->toBeNull();
});
