<?php

namespace App\Models;

use App\Support\IerpSupplyType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Plain copy of the iERP item list for the supply types this app uses
 * (see App\Support\IerpSupplyType). Filled only by master:import-ierp-items;
 * never edited in the app.
 *
 * @property int $id
 * @property string $item_code
 * @property string $supply_type
 * @property string $name
 * @property string|null $management_type
 * @property string|null $management_type_code
 * @property string|null $unit
 * @property string|null $status
 * @property bool $is_partial
 * @property string|null $ierp_id
 * @property Carbon|null $ierp_created_at
 * @property Carbon|null $ierp_updated_at
 */
class MdIerpItem extends Model
{
    protected $table = 'md_ierp_items';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_partial' => 'boolean',
            'ierp_created_at' => 'datetime',
            'ierp_updated_at' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return $this->status !== IerpSupplyType::STATUS_DISCONTINUED;
    }
}
