<?php

namespace App\Services\MasterData;

use App\Http\Controllers\MasterDataController;
use App\Support\IerpSupplyType;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Reads the iERP item export and splits the master data by supply type
 * (decision 2026-12-11): every item of a kept type (App\Support\IerpSupplyType)
 * is copied to md_ierp_items; FG (1), Bulk (3) and PM (7) also get a row in
 * their own master. Existing master rows are only tagged with their iERP type
 * and status: names curated in the app, BOM links and activation are kept, and
 * nothing is deleted. Written with the query builder (no model events), so
 * importing thousands of FGs does not create legacy `products` mirror rows:
 * those are still made only when an FG is actually picked.
 */
class IerpItemImporter
{
    /** @var array<string, array{table: non-empty-string, key: non-empty-string, type: string, verifies: bool}> */
    private const MASTERS = [
        'fg' => ['table' => 'md_finished_goods', 'key' => 'fg_code', 'type' => IerpSupplyType::FG, 'verifies' => true],
        'bulk' => ['table' => 'md_bulks', 'key' => 'bulk_code', 'type' => IerpSupplyType::BULK, 'verifies' => false],
        'pm' => ['table' => 'md_packaging_materials', 'key' => 'pm_code', 'type' => IerpSupplyType::PACKAGING_MATERIAL, 'verifies' => true],
    ];

    private const CHUNK = 500;

    /**
     * @return array{rows: int, kept: int, skipped: int, by_type: array<string, int>, masters: array<string, array{created: int, tagged: int, mismatched: int, not_in_ierp: int, deactivated: int}>, mismatch_samples: array<string, list<string>>}
     */
    public function import(string $file, bool $dry, bool $deactivateMismatched = false): array
    {
        [$items, $rows, $skipped] = $this->read($file);

        $byType = [];
        foreach ($items as $item) {
            $byType[$item['supply_type']] = ($byType[$item['supply_type']] ?? 0) + 1;
        }
        ksort($byType);

        $now = now()->toDateTimeString();
        if (! $dry) {
            $this->writeItems($items, $now);
        }

        $masters = [];
        $samples = [];
        foreach (self::MASTERS as $name => $master) {
            [$masters[$name], $samples[$name]] = $this->syncMaster($master, $items, $dry, $deactivateMismatched, $now);
        }

        if (! $dry) {
            Cache::forget(MasterDataController::COUNTS_CACHE_KEY);
        }

        return [
            'rows' => $rows,
            'kept' => count($items),
            'skipped' => $skipped,
            'by_type' => $byType,
            'masters' => $masters,
            'mismatch_samples' => $samples,
        ];
    }

    /**
     * @return array{0: array<string, array<string, mixed>>, 1: int, 2: int}
     */
    private function read(string $file): array
    {
        $handle = fopen($file, 'r');
        if ($handle === false) {
            throw new RuntimeException("Cannot open {$file}.");
        }

        $first = fgetcsv($handle, 0, ',', '"', '');
        $header = array_flip(array_map(fn ($h) => trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $h)), (array) $first));
        foreach (['item_code', 'item_name', 'supply_type'] as $col) {
            if (! isset($header[$col])) {
                fclose($handle);
                throw new RuntimeException("Column {$col} not found in the file.");
            }
        }

        $get = fn (array $r, string $col): string => isset($header[$col]) ? trim((string) ($r[$header[$col]] ?? '')) : '';
        $items = [];
        $rows = 0;
        $skipped = 0;
        while (($r = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            if ($r === [null]) {
                continue;
            }
            $rows++;
            $code = $get($r, 'item_code');
            $type = $get($r, 'supply_type');
            $name = $get($r, 'item_name');
            if ($code === '' || $name === '' || ! IerpSupplyType::isKept($type) || mb_strlen($code) > 40) {
                $skipped++;

                continue;
            }
            $items[$code] = [
                'item_code' => $code,
                'supply_type' => $type,
                'name' => mb_substr($name, 0, 255),
                'management_type' => $this->nullable(mb_substr($get($r, 'management_type_name'), 0, 150)),
                'management_type_code' => $this->nullable(mb_substr($get($r, 'management_type'), 0, 20)),
                'unit' => $this->nullable(mb_substr($get($r, 'unit'), 0, 20)),
                'status' => $this->nullable(mb_substr($get($r, 'status'), 0, 2)),
                'is_partial' => strtolower($get($r, 'is_partial')) === 'true',
                'ierp_id' => $this->nullable(mb_substr($get($r, 'id'), 0, 40)),
                'ierp_created_at' => $this->timestamp($get($r, 'created_at')),
                'ierp_updated_at' => $this->timestamp($get($r, 'updated_at')),
            ];
        }
        fclose($handle);

        return [$items, $rows, $skipped];
    }

    /** @param array<string, array<string, mixed>> $items */
    private function writeItems(array $items, string $now): void
    {
        $update = ['supply_type', 'name', 'management_type', 'management_type_code', 'unit', 'status', 'is_partial', 'ierp_id', 'ierp_created_at', 'ierp_updated_at', 'updated_at'];
        foreach (array_chunk(array_values($items), self::CHUNK) as $chunk) {
            DB::table('md_ierp_items')->upsert(
                array_map(fn ($i) => $i + ['created_at' => $now, 'updated_at' => $now], $chunk),
                ['item_code'],
                $update,
            );
        }
    }

    /**
     * @param  array{table: non-empty-string, key: non-empty-string, type: string, verifies: bool}  $master
     * @param  array<string, array<string, mixed>>  $items
     * @return array{0: array{created: int, tagged: int, mismatched: int, not_in_ierp: int, deactivated: int}, 1: list<string>}
     */
    private function syncMaster(array $master, array $items, bool $dry, bool $deactivateMismatched, string $now): array
    {
        $table = $master['table'];
        $key = $master['key'];
        $stats = ['created' => 0, 'tagged' => 0, 'mismatched' => 0, 'not_in_ierp' => 0, 'deactivated' => 0];
        $samples = [];

        if (! Schema::hasTable($table)) {
            return [$stats, $samples];
        }

        /** @var array<string, object{name: string|null, source: string|null, is_active: int|bool}> $existing */
        $existing = DB::table($table)->get([$key, 'name', 'source', 'is_active'])->keyBy($key)->all();

        $create = [];
        $tag = [];
        $tagWithName = [];
        $mismatch = [];
        $absent = [];
        foreach ($items as $code => $item) {
            if ($item['supply_type'] !== $master['type']) {
                continue;
            }
            $ierp = $this->ierpColumns($item, $now);
            if (! isset($existing[$code])) {
                $row = [$key => $code, 'name' => $item['name'], 'is_active' => $item['status'] !== IerpSupplyType::STATUS_DISCONTINUED,
                    'source' => 'ierp', 'created_by_name' => 'Import iERP', 'created_at' => $now, 'updated_at' => $now] + $ierp;
                if ($master['verifies']) {
                    $row += ['is_verified' => true, 'verified_at' => $now];
                }
                if ($table === 'md_packaging_materials') {
                    $row['uom'] = $item['unit'];
                }
                $create[] = $row;

                continue;
            }
            $row = [$key => $code, 'name' => (string) ($existing[$code]->name ?? $item['name'])] + $ierp;
            if ($master['verifies']) {
                $row += ['is_verified' => true, 'verified_at' => $now];
            }
            if (($existing[$code]->source ?? null) === 'ierp') {
                $row['name'] = $item['name'];
                $tagWithName[] = $row;
            } else {
                $tag[] = $row;
            }
        }

        foreach ($existing as $code => $row) {
            $code = (string) $code;
            $item = $items[$code] ?? null;
            if ($item === null) {
                $absent[] = $code;
            } elseif ($item['supply_type'] !== $master['type']) {
                $mismatch[] = [$key => $code, 'name' => (string) ($row->name ?? $item['name'])] + $this->ierpColumns($item, $now);
                if (count($samples) < 10) {
                    $samples[] = $code.' (iERP '.$item['supply_type'].')';
                }
                if ($deactivateMismatched && (bool) $row->is_active) {
                    $stats['deactivated']++;
                }
            }
        }

        $stats['created'] = count($create);
        $stats['tagged'] = count($tag) + count($tagWithName);
        $stats['mismatched'] = count($mismatch);
        $stats['not_in_ierp'] = count($absent);

        if ($dry) {
            return [$stats, $samples];
        }

        $ierpCols = ['ierp_supply_type', 'ierp_status', 'ierp_item_type', 'ierp_synced_at'];
        $verifyCols = $master['verifies'] ? ['is_verified', 'verified_at'] : [];
        foreach (array_chunk($create, self::CHUNK) as $chunk) {
            DB::table($table)->insert($chunk);
        }
        foreach (array_chunk($tag, self::CHUNK) as $chunk) {
            DB::table($table)->upsert($chunk, [$key], [...$ierpCols, ...$verifyCols]);
        }
        foreach (array_chunk($tagWithName, self::CHUNK) as $chunk) {
            DB::table($table)->upsert($chunk, [$key], ['name', ...$ierpCols, ...$verifyCols]);
        }
        foreach (array_chunk($mismatch, self::CHUNK) as $chunk) {
            DB::table($table)->upsert($chunk, [$key], $ierpCols);
            if ($deactivateMismatched) {
                DB::table($table)->whereIn($key, array_column($chunk, $key))->where('is_active', true)
                    ->update(['is_active' => false, 'updated_at' => $now]);
            }
        }
        foreach (array_chunk($absent, self::CHUNK) as $chunk) {
            DB::table($table)->whereIn($key, $chunk)->whereNotNull('ierp_supply_type')
                ->update(['ierp_supply_type' => null, 'ierp_status' => null, 'ierp_synced_at' => $now]);
        }

        return [$stats, $samples];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{ierp_supply_type: string, ierp_status: mixed, ierp_item_type: mixed, ierp_synced_at: string}
     */
    private function ierpColumns(array $item, string $now): array
    {
        return [
            'ierp_supply_type' => (string) $item['supply_type'],
            'ierp_status' => $item['status'],
            'ierp_item_type' => $item['management_type'],
            'ierp_synced_at' => $now,
        ];
    }

    private function nullable(string $value): ?string
    {
        return $value === '' ? null : $value;
    }

    private function timestamp(string $value): ?string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}/', $value) === 1 ? substr($value, 0, 19) : null;
    }
}
