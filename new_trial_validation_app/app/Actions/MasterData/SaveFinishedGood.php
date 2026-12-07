<?php

namespace App\Actions\MasterData;

use App\Models\FgMapping;
use App\Models\MdBulk;
use App\Models\MdFinishedGood;
use App\Models\MdPackagingMaterial;
use App\Services\MasterData\MasterActor;
use App\Services\MasterData\MasterCode;
use App\Services\MasterData\MasterDataLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Create or update one Finished Good in the central master (upsert by fg_code)
 * together with its Bulk and Packaging Material links. The same action serves
 * the Master Data page, the Assessment quick-create, the iERP import and the
 * internal API used by IPC, so every path validates and logs identically.
 *
 * Link lists are replaced as a whole when the key is present in $data and left
 * untouched when it is absent (an IPC row import that only sends bulks never
 * wipes the PM links). A write that changes nothing logs nothing, so seeding
 * and re-imports stay idempotent.
 *
 * $data keys: fg_code (required), name, brand_customer, product_type, is_active,
 * bulk_codes[], primary_bulk_code, pm_codes[].
 */
class SaveFinishedGood
{
    /**
     * @param  array<string, mixed>  $data
     * @return array{fg: MdFinishedGood, action: string} action = create|update|unchanged
     */
    public function __invoke(array $data, MasterActor $actor): array
    {
        $code = MasterCode::normalize((string) ($data['fg_code'] ?? ''));

        return DB::transaction(function () use ($data, $actor, $code): array {
            $fg = MdFinishedGood::withTrashed()->where('fg_code', $code)->first();
            $isNew = $fg === null;
            $old = $fg === null ? null : $this->snapshot($fg);

            if ($fg === null) {
                $fg = new MdFinishedGood;
                $fg->fg_code = $code;
                $fg->source = $actor->recordSource();
                $fg->created_by_user_id = $actor->userId;
                $fg->created_by_name = $actor->name;
                $fg->is_active = true;
                $fg->is_verified = false;
            } elseif ($fg->trashed()) {
                $fg->restore();
            }

            foreach (['name', 'brand_customer', 'product_type'] as $field) {
                if (array_key_exists($field, $data)) {
                    $value = trim((string) $data[$field]);
                    $fg->{$field} = $value === '' && $field !== 'name' ? null : $value;
                }
            }
            if (array_key_exists('is_active', $data)) {
                $fg->is_active = (bool) $data['is_active'];
            }

            // Verified = this code is on the official iERP list (a human import).
            if (! $fg->is_verified && FgMapping::query()->where('fg_code', $code)->exists()) {
                $fg->is_verified = true;
                $fg->verified_at = Carbon::now();
            }

            $fg->save();

            // Incremental bulk edits (IPC add/remove one bulk) resolve against the current links.
            if (! array_key_exists('bulk_codes', $data) && (isset($data['add_bulk_codes']) || isset($data['remove_bulk_codes']))) {
                $current = DB::table('md_fg_bulks')->where('fg_code', $code)->orderBy('bulk_code')->pluck('is_primary', 'bulk_code');
                $remove = collect((array) ($data['remove_bulk_codes'] ?? []))->map(fn ($c) => MasterCode::normalize((string) $c));
                $merged = $current->keys()->map(fn ($k) => (string) $k)->merge(collect((array) ($data['add_bulk_codes'] ?? []))->map(fn ($c) => MasterCode::normalize((string) $c)))
                    ->reject(fn ($c) => $remove->contains($c))->unique()->values()->all();
                $data['bulk_codes'] = $merged;
                if (! isset($data['primary_bulk_code'])) {
                    $keptPrimary = $current->filter(fn ($p) => (bool) $p)->keys()->first();
                    $data['primary_bulk_code'] = $keptPrimary !== null && in_array($keptPrimary, $merged, true) ? $keptPrimary : null;
                }
            }

            if (! empty($data['bom_items'])) {
                $this->createFromBom((array) $data['bom_items'], $actor);
            }
            if (array_key_exists('bulk_codes', $data)) {
                $this->syncBulks($code, (array) $data['bulk_codes'], isset($data['primary_bulk_code']) ? (string) $data['primary_bulk_code'] : null, $actor);
            }
            if (array_key_exists('pm_codes', $data)) {
                $this->syncPackagingMaterials($code, (array) $data['pm_codes']);
            }

            $new = $this->snapshot($fg);
            if ($old === $new) {
                return ['fg' => $fg, 'action' => 'unchanged'];
            }

            $action = $isNew ? 'create' : 'update';
            MasterDataLog::record(MasterDataLog::FINISHED_GOOD, $code, $action, $old, $new, $actor);

            return ['fg' => $fg, 'action' => $action];
        });
    }

    /** @return array<string, mixed> */
    private function snapshot(MdFinishedGood $fg): array
    {
        $bulks = DB::table('md_fg_bulks')->where('fg_code', $fg->fg_code)->orderBy('bulk_code')->pluck('is_primary', 'bulk_code');
        $pms = DB::table('md_fg_packaging_materials')->where('fg_code', $fg->fg_code)->orderBy('pm_code')->pluck('pm_code');

        return [
            'name' => $fg->name,
            'brand_customer' => $fg->brand_customer,
            'product_type' => $fg->product_type,
            'is_active' => (bool) $fg->is_active,
            'is_verified' => (bool) $fg->is_verified,
            'bulks' => $bulks->map(fn ($p) => (bool) $p)->all(),
            'pm_codes' => $pms->all(),
        ];
    }

    /**
     * Piloting feedback #4: a BOM pasted from iERP brings the material names,
     * so Bulk / PM codes not in the master yet are created with them (a PM's
     * name keeps the iERP "#component" suffix). Existing rows only get a name
     * when they have none; nothing else is overwritten.
     *
     * @param  array<int, mixed>  $items
     */
    private function createFromBom(array $items, MasterActor $actor): void
    {
        foreach ($items as $item) {
            $code = MasterCode::normalize((string) ($item['code'] ?? ''));
            if (! MasterCode::isValid($code)) {
                continue;
            }
            $name = trim((string) ($item['name'] ?? ''));
            $component = trim((string) ($item['component'] ?? ''));

            if (($item['kind'] ?? '') === 'bulk') {
                $bulk = MdBulk::withTrashed()->where('bulk_code', $code)->first();
                if ($bulk === null) {
                    MdBulk::create([
                        'bulk_code' => $code, 'name' => $name !== '' ? $name : null, 'is_active' => true,
                        'source' => $actor->recordSource(), 'created_by_user_id' => $actor->userId, 'created_by_name' => $actor->name,
                    ]);
                    MasterDataLog::record(MasterDataLog::BULK, $code, 'create', null, ['is_active' => true, 'name' => $name], $actor);
                } elseif (($bulk->name === null || $bulk->name === '') && $name !== '') {
                    $bulk->name = $name;
                    $bulk->save();
                }

                continue;
            }

            $pmName = trim($name.($component !== '' ? ' #'.$component : ''));
            $pm = MdPackagingMaterial::withTrashed()->where('pm_code', $code)->first();
            if ($pm === null) {
                MdPackagingMaterial::create([
                    'pm_code' => $code, 'name' => $pmName !== '' ? mb_substr($pmName, 0, 255) : $code, 'is_active' => true,
                    'source' => $actor->recordSource(), 'created_by_user_id' => $actor->userId, 'created_by_name' => $actor->name,
                ]);
                MasterDataLog::record(MasterDataLog::PACKAGING_MATERIAL, $code, 'create', null, ['is_active' => true, 'name' => $pmName], $actor);
            } elseif ($pm->trashed()) {
                $pm->restore();
            }
        }
    }

    /** @param  array<int|string, mixed>  $codes */
    private function syncBulks(string $fgCode, array $codes, ?string $primary, MasterActor $actor): void
    {
        $desired = collect($codes)
            ->map(fn ($c) => MasterCode::normalize((string) $c))
            ->filter(fn ($c) => MasterCode::isValid($c))
            ->unique()->values();

        $primaryCode = $primary !== null && $primary !== '' ? MasterCode::normalize($primary) : null;
        if ($primaryCode === null || ! $desired->contains($primaryCode)) {
            $primaryCode = $desired->first();
        }

        foreach ($desired as $bulkCode) {
            $bulk = MdBulk::withTrashed()->where('bulk_code', $bulkCode)->first();
            if ($bulk === null) {
                MdBulk::create([
                    'bulk_code' => $bulkCode, 'is_active' => true, 'source' => $actor->recordSource(),
                    'created_by_user_id' => $actor->userId, 'created_by_name' => $actor->name,
                ]);
                MasterDataLog::record(MasterDataLog::BULK, $bulkCode, 'create', null, ['is_active' => true], $actor);
            } elseif ($bulk->trashed()) {
                $bulk->restore();
            }
        }

        DB::table('md_fg_bulks')->where('fg_code', $fgCode)->whereNotIn('bulk_code', $desired->all())->delete();

        $existing = DB::table('md_fg_bulks')->where('fg_code', $fgCode)->pluck('is_primary', 'bulk_code');
        $now = Carbon::now();
        foreach ($desired as $bulkCode) {
            $isPrimary = $bulkCode === $primaryCode;
            if (! $existing->has($bulkCode)) {
                DB::table('md_fg_bulks')->insert([
                    'fg_code' => $fgCode, 'bulk_code' => $bulkCode, 'is_primary' => $isPrimary,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            } elseif ((bool) $existing[$bulkCode] !== $isPrimary) {
                DB::table('md_fg_bulks')->where('fg_code', $fgCode)->where('bulk_code', $bulkCode)
                    ->update(['is_primary' => $isPrimary, 'updated_at' => $now]);
            }
        }
    }

    /** @param  array<int|string, mixed>  $codes */
    private function syncPackagingMaterials(string $fgCode, array $codes): void
    {
        $desired = collect($codes)
            ->map(fn ($c) => MasterCode::normalize((string) $c))
            ->filter(fn ($c) => MasterCode::isValid($c))
            ->unique()
            // Only PM codes that exist in the master can be linked.
            ->filter(fn ($c) => MdPackagingMaterial::query()->where('pm_code', $c)->exists())
            ->values();

        DB::table('md_fg_packaging_materials')->where('fg_code', $fgCode)->whereNotIn('pm_code', $desired->all())->delete();

        $existing = DB::table('md_fg_packaging_materials')->where('fg_code', $fgCode)->pluck('pm_code');
        $now = Carbon::now();
        foreach ($desired->diff($existing) as $pmCode) {
            DB::table('md_fg_packaging_materials')->insert([
                'fg_code' => $fgCode, 'pm_code' => $pmCode, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }
}
