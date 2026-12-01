<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Append-only change history of the central master data (for the DWH and for
 * "who changed this FG"). `source_app` says which app made the change.
 *
 * @property int $id
 * @property string $entity
 * @property string $entity_key
 * @property string $action
 * @property array<string, mixed>|null $old_data
 * @property array<string, mixed>|null $new_data
 * @property string $source_app
 * @property string|null $actor_name
 */
class MdChangeLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'md_change_logs';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'old_data' => 'array',
            'new_data' => 'array',
        ];
    }
}
