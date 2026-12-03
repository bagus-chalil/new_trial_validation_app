<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Central Packaging Material master (Tahap M). Natural key = pm_code.
 *
 * @property int $id
 * @property string $pm_code
 * @property string $name
 * @property string|null $pm_type
 * @property string|null $supplier
 * @property string|null $uom
 * @property string|null $description
 * @property bool $is_active
 * @property bool $is_verified
 * @property Carbon|null $verified_at
 * @property string $source
 * @property int|null $created_by_user_id
 * @property string|null $created_by_name
 */
class MdPackagingMaterial extends Model
{
    use SoftDeletes;

    public const TYPES = ['primary', 'secondary', 'tertiary'];

    protected $table = 'md_packaging_materials';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_verified' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    /** @return BelongsToMany<MdFinishedGood, $this> */
    public function finishedGoods(): BelongsToMany
    {
        return $this->belongsToMany(MdFinishedGood::class, 'md_fg_packaging_materials', 'pm_code', 'fg_code', 'pm_code', 'fg_code');
    }
}
