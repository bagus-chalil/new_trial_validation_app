<?php

namespace App\Services\MasterData;

use App\Models\MdBrand;
use App\Models\MdCustomer;
use Illuminate\Support\Facades\Schema;

/**
 * Customers with their brands, shaped for the shared CustomerBrandFields picker.
 * Customer and brand are separate things: the customer is the company that orders,
 * the brand is what it sells.
 */
class CustomerCatalog
{
    /**
     * @return list<array{id:int, code:string, name:string, brands:list<string>}>
     */
    public static function options(): array
    {
        if (! Schema::hasTable('md_customers') || ! Schema::hasTable('md_brands')) {
            return [];
        }

        $brands = MdBrand::query()->where('is_active', true)->orderBy('name')->get(['customer_id', 'name'])->groupBy('customer_id');

        return array_values(MdCustomer::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name'])
            ->map(fn (MdCustomer $c) => [
                'id' => $c->id,
                'code' => $c->code,
                'name' => $c->name,
                'brands' => array_values(($brands->get($c->id) ?? collect())->pluck('name')->all()),
            ])->all());
    }
}
