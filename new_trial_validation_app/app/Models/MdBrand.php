<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A brand sold by one customer (e.g. Avoskin of PT Avo Innovation Technology).
 *
 * @property int $id
 * @property int $customer_id
 * @property string $name
 * @property bool $is_active
 */
class MdBrand extends Model
{
    protected $table = 'md_brands';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsTo<MdCustomer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(MdCustomer::class, 'customer_id');
    }
}
