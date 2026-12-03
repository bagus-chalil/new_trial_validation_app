<?php

namespace App\Services\MasterData;

use App\Models\MdChangeLog;

final class MasterDataLog
{
    public const FINISHED_GOOD = 'finished_good';

    public const BULK = 'bulk';

    public const PACKAGING_MATERIAL = 'packaging_material';

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public static function record(string $entity, string $key, string $action, ?array $old, ?array $new, MasterActor $actor): void
    {
        MdChangeLog::create([
            'entity' => $entity,
            'entity_key' => $key,
            'action' => $action,
            'old_data' => $old,
            'new_data' => $new,
            'source_app' => $actor->sourceApp,
            'actor_user_id' => $actor->userId,
            'actor_name' => $actor->name,
        ]);
    }
}
