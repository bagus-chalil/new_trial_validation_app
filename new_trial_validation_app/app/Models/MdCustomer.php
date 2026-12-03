<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A customer = the company that orders (not a brand). Brands hang under it.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $customer_code
 * @property string|null $category
 * @property bool $is_active
 */
class MdCustomer extends Model
{
    protected $table = 'md_customers';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return HasMany<MdBrand, $this> */
    public function brands(): HasMany
    {
        return $this->hasMany(MdBrand::class, 'customer_id');
    }
}
