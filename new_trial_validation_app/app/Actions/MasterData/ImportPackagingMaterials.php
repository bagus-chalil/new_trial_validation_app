<?php

namespace App\Actions\MasterData;

use App\Models\MdFinishedGood;
use App\Models\MdPackagingMaterial;
use App\Services\MasterData\MasterActor;
use App\Services\MasterData\MasterCode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Imports Packaging Materials from a CSV / XLSX. Proposed columns (the real
 * iERP export format is not known yet, so unknown columns are ignored and the
 * header names are forgiving): pm_code, name, pm_type, supplier, uom,
 * description and an optional fg_code that also links the PM to that FG.
 * Idempotent by pm_code, never deletes.
 */
class ImportPackagingMaterials
{
    public function __construct(private readonly SavePackagingMaterial $savePackagingMaterial) {}

    /**
     * @return array{read: int, created: int, updated: int, unchanged: int, skipped: int, links_added: int, links_unknown_fg: int}
     */
    public function __invoke(string $path, MasterActor $actor, bool $dryRun = false): array
    {
        $stats = ['read' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'links_added' => 0, 'links_unknown_fg' => 0];
        $rows = $this->readRows($path);

        $run = function () use ($rows, $actor, &$stats): void {
            foreach ($rows as $row) {
                $stats['read']++;
                $code = MasterCode::normalize((string) ($row['pm_code'] ?? ''));
                $name = trim((string) ($row['name'] ?? ''));
                if (! MasterCode::isValid($code) || $name === '') {
                    $stats['skipped']++;

                    continue;
                }

                $data = ['pm_code' => $code, 'name' => $name];
                foreach (['supplier', 'uom', 'description'] as $field) {
                    if (isset($row[$field]) && trim((string) $row[$field]) !== '') {
                        $data[$field] = $row[$field];
                    }
                }
                $type = strtolower(trim((string) ($row['pm_type'] ?? '')));
                if (in_array($type, MdPackagingMaterial::TYPES, true)) {
                    $data['pm_type'] = $type;
                }

                $result = ($this->savePackagingMaterial)($data, $actor);
                $stats[$result['action'] === 'create' ? 'created' : ($result['action'] === 'update' ? 'updated' : 'unchanged')]++;

                $fg = MasterCode::normalize((string) ($row['fg_code'] ?? ''));
                if ($fg !== '') {
                    if (! MdFinishedGood::query()->where('fg_code', $fg)->exists()) {
                        $stats['links_unknown_fg']++;

                        continue;
                    }
                    $added = DB::table('md_fg_packaging_materials')->insertOrIgnore([
                        'fg_code' => $fg, 'pm_code' => $code, 'created_at' => Carbon::now(), 'updated_at' => Carbon::now(),
                    ]);
                    $stats['links_added'] += $added;
                }
            }
        };

        if ($dryRun) {
            DB::beginTransaction();
            try {
                $run();
            } finally {
                DB::rollBack();
            }
        } else {
            DB::transaction($run);
        }

        return $stats;
    }

    /** @return list<array<string, mixed>> */
    private function readRows(string $path): array
    {
        $data = IOFactory::load($path)->getActiveSheet()->toArray(null, true, false, false);
        if ($data === []) {
            return [];
        }

        $aliases = ['code' => 'pm_code', 'material_code' => 'pm_code', 'pm' => 'pm_code', 'pm_name' => 'name', 'material_name' => 'name', 'type' => 'pm_type', 'unit' => 'uom', 'spec' => 'description', 'specification' => 'description', 'vendor' => 'supplier'];
        $header = array_map(function ($h) use ($aliases) {
            $key = strtolower(trim(str_replace([' ', '-'], '_', (string) $h)));

            return $aliases[$key] ?? $key;
        }, array_shift($data));

        $rows = [];
        foreach ($data as $line) {
            $row = [];
            foreach ($header as $i => $key) {
                if ($key !== '') {
                    $row[$key] = $line[$i] ?? null;
                }
            }
            $rows[] = $row;
        }

        return $rows;
    }
}
