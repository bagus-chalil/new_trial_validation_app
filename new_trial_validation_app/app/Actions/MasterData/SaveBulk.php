<?php

namespace App\Actions\MasterData;

use App\Models\MdBulk;
use App\Services\MasterData\MasterActor;
use App\Services\MasterData\MasterCode;
use App\Services\MasterData\MasterDataLog;

/**
 * Create or update one Bulk (upsert by bulk_code). Which FGs use a bulk is
 * edited from the FG side (SaveFinishedGood); this only owns the bulk row.
 */
class SaveBulk
{
    /**
     * @param  array<string, mixed>  $data  bulk_code, name, is_active
     * @return array{bulk: MdBulk, action: string}
     */
    public function __invoke(array $data, MasterActor $actor): array
    {
        $code = MasterCode::normalize((string) ($data['bulk_code'] ?? ''));
        $bulk = MdBulk::withTrashed()->where('bulk_code', $code)->first();
        $isNew = $bulk === null;
        $old = $bulk === null ? null : $this->snapshot($bulk);

        if ($bulk === null) {
            $bulk = new MdBulk;
            $bulk->bulk_code = $code;
            $bulk->source = $actor->recordSource();
            $bulk->created_by_user_id = $actor->userId;
            $bulk->created_by_name = $actor->name;
            $bulk->is_active = true;
        } elseif ($bulk->trashed()) {
            $bulk->restore();
        }

        if (array_key_exists('name', $data)) {
            $name = trim((string) $data['name']);
            $bulk->name = $name === '' ? null : $name;
        }
        if (array_key_exists('is_active', $data)) {
            $bulk->is_active = (bool) $data['is_active'];
        }
        $bulk->save();

        $new = $this->snapshot($bulk);
        if ($old === $new) {
            return ['bulk' => $bulk, 'action' => 'unchanged'];
        }

        $action = $isNew ? 'create' : 'update';
        MasterDataLog::record(MasterDataLog::BULK, $code, $action, $old, $new, $actor);

        return ['bulk' => $bulk, 'action' => $action];
    }

    /** @return array<string, mixed> */
    private function snapshot(MdBulk $bulk): array
    {
        return ['name' => $bulk->name, 'is_active' => (bool) $bulk->is_active];
    }
}
