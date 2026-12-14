<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Central Bulk master (Tahap M). Natural key = bulk_code.
 *
 * @property int $id
 * @property string $bulk_code
 * @property string|null $name
 * @property bool $is_active
 * @property string $source
 * @property int|null $created_by_user_id
 * @property string|null $created_by_name
 * @property string|null $ierp_supply_type
 */
class MdBulk extends Model
{
    use SoftDeletes;

    protected $table = 'md_bulks';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsToMany<MdFinishedGood, $this> */
    public function finishedGoods(): BelongsToMany
    {
        return $this->belongsToMany(MdFinishedGood::class, 'md_fg_bulks', 'bulk_code', 'fg_code', 'bulk_code', 'fg_code');
    }
}
