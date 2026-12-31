<?php

namespace App\Models;

use App\Services\Org\OrgStructure;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One box of the company structure: Division > Team > Part (`parent_id`).
 * `work_team` says which team's rights its people get in this app; NULL takes
 * the parent's, OrgStructure::NO_TEAM stops the inheritance.
 *
 * @property int $id
 * @property int|null $parent_id
 * @property string $level division | team | part
 * @property string $name
 * @property string|null $work_team
 * @property string|null $source_system company master this unit comes from
 * @property string|null $source_code its key there
 * @property int $sort_order
 * @property bool $is_active
 * @property Carbon|null $deleted_at
 * @property int|null $deleted_by
 */
#[Fillable(['parent_id', 'level', 'name', 'work_team', 'source_system', 'source_code', 'sort_order', 'is_active'])]
class OrgUnit extends Model
{
    public const LEVELS = ['division', 'team', 'part'];

    protected static function booted(): void
    {
        static::saved(fn () => app(OrgStructure::class)->flush());
        static::deleted(fn () => app(OrgStructure::class)->flush());
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'deleted_at' => 'datetime',
        ];
    }
}
