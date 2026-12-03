<?php

namespace App\Actions\MasterData;

use App\Models\MdPackagingMaterial;
use App\Services\MasterData\MasterActor;
use App\Services\MasterData\MasterCode;
use App\Services\MasterData\MasterDataLog;

/**
 * Create or update one Packaging Material (upsert by pm_code). Which FGs use a
 * PM is edited from the FG side (SaveFinishedGood).
 */
class SavePackagingMaterial
{
    private const FIELDS = ['name', 'pm_type', 'supplier', 'uom', 'description'];

    /**
     * @param  array<string, mixed>  $data  pm_code, name, pm_type, supplier, uom, description, is_active
     * @return array{pm: MdPackagingMaterial, action: string}
     */
    public function __invoke(array $data, MasterActor $actor): array
    {
        $code = MasterCode::normalize((string) ($data['pm_code'] ?? ''));
        $pm = MdPackagingMaterial::withTrashed()->where('pm_code', $code)->first();
        $isNew = $pm === null;
        $old = $pm === null ? null : $this->snapshot($pm);

        if ($pm === null) {
            $pm = new MdPackagingMaterial;
            $pm->pm_code = $code;
            $pm->source = $actor->recordSource();
            $pm->created_by_user_id = $actor->userId;
            $pm->created_by_name = $actor->name;
            $pm->is_active = true;
            $pm->is_verified = false;
        } elseif ($pm->trashed()) {
            $pm->restore();
        }

        foreach (self::FIELDS as $field) {
            if (array_key_exists($field, $data)) {
                $value = trim((string) $data[$field]);
                $pm->{$field} = $value === '' && $field !== 'name' ? null : $value;
            }
        }
        if (array_key_exists('is_active', $data)) {
            $pm->is_active = (bool) $data['is_active'];
        }
        $pm->save();

        $new = $this->snapshot($pm);
        if ($old === $new) {
            return ['pm' => $pm, 'action' => 'unchanged'];
        }

        $action = $isNew ? 'create' : 'update';
        MasterDataLog::record(MasterDataLog::PACKAGING_MATERIAL, $code, $action, $old, $new, $actor);

        return ['pm' => $pm, 'action' => $action];
    }

    /** @return array<string, mixed> */
    private function snapshot(MdPackagingMaterial $pm): array
    {
        return [
            'name' => $pm->name, 'pm_type' => $pm->pm_type, 'supplier' => $pm->supplier,
            'uom' => $pm->uom, 'description' => $pm->description, 'is_active' => (bool) $pm->is_active,
        ];
    }
}
