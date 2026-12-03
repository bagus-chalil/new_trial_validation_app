<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Central Finished Good master (Tahap M). Natural key = fg_code. IPC reads it
 * (and writes through the internal API); shelf_life_months / coding_formula are
 * owned by IPC and are not stored here.
 *
 * @property int $id
 * @property string $fg_code
 * @property string $name
 * @property string|null $brand_customer
 * @property string|null $product_type
 * @property bool $is_active
 * @property bool $is_verified
 * @property Carbon|null $verified_at
 * @property string $source
 * @property int|null $created_by_user_id
 * @property string|null $created_by_name
 */
class MdFinishedGood extends Model
{
    use SoftDeletes;

    protected $table = 'md_finished_goods';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_verified' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    /** @return BelongsToMany<MdBulk, $this> */
    public function bulks(): BelongsToMany
    {
        return $this->belongsToMany(MdBulk::class, 'md_fg_bulks', 'fg_code', 'bulk_code', 'fg_code', 'bulk_code')
            ->withPivot('is_primary');
    }

    /** @return BelongsToMany<MdPackagingMaterial, $this> */
    public function packagingMaterials(): BelongsToMany
    {
        return $this->belongsToMany(MdPackagingMaterial::class, 'md_fg_packaging_materials', 'fg_code', 'pm_code', 'fg_code', 'pm_code');
    }
}
