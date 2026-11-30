<?php

namespace App\Services\Machines;

use App\Models\MachineLine;
use App\Services\Validation\IpcBatchLookup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Trial Validation v2.0 Tahap 7a: makes the Machine Master the one place where
 * IPC lines are maintained. Reads ipc_app's `master_lines` READ-ONLY (connection
 * `ipc_system`) and, per active IPC line:
 *
 *  - finds its Machine Master line (the IPC link `machine_line_code`, else the
 *    normalised IPC code: "SC 01" -> SC-01, "LC 1" -> LC-01, HP/LP/Eyeliner);
 *  - fills that line's `ipc_category` (Filling / Fillpack / Packing) when it is
 *    still empty, never overwrites a different value (reported as conflict);
 *  - adopts a line the master doesn't have yet (e.g. Packing "MU 01") as a new
 *    `mc_lines` row with status "To be verified";
 *  - leaves codes that can't be normalised safely (the mascara lines, "MC
 *    (auto)") for a manual choice.
 *
 * "MU-nn" codes are only matched against a master line that is already an IPC
 * line of the same IPC category: before adoption the master had no MU lines,
 * so a bare MU match could point at an unrelated line.
 *
 * Never writes to ipc_system. plan() writes nothing at all.
 */
class IpcLineAdoption
{
    public const CONNECTION = IpcBatchLookup::CONNECTION;

    /** IPC code (upper case) -> master line code, for codes without a number. */
    private const FIXED = ['HP' => 'HP-01', 'LP' => 'LP-01', 'EYELINER' => 'EL-01'];

    /** IPC "area" -> Machine Master category, for adopted lines. */
    private const AREA_TO_CATEGORY = ['SKINCARE' => 'Skincare', 'MAKE UP' => 'Make Up', 'MAKEUP' => 'Make Up', 'FRAGRANCE' => 'Fragrance'];

    /**
     * Normalises an IPC line code to a Machine Master code, or null when there
     * is no safe normalisation.
     */
    public static function normalise(string $ipcCode): ?string
    {
        $key = strtoupper(trim($ipcCode));
        if (isset(self::FIXED[$key])) {
            return self::FIXED[$key];
        }
        if (preg_match('/^([A-Z]{2})[\s-]*0*(\d{1,2})$/', $key, $m)) {
            return $m[1].'-'.str_pad($m[2], 2, '0', STR_PAD_LEFT);
        }

        return null;
    }

    /**
     * @return list<array{ipc_id: int, ipc_code: string, ipc_category: string, name: string, action: string, line_code: string|null, note: string}>
     */
    public function plan(): array
    {
        $ipcLines = $this->ipcLines();
        $master = MachineLine::query()->get()->keyBy('line_code');
        $plannedNew = [];
        $rows = [];

        foreach ($ipcLines as $ipc) {
            $row = ['ipc_id' => $ipc['id'], 'ipc_code' => $ipc['code'], 'ipc_category' => $ipc['category'], 'name' => $ipc['name']];

            if (! in_array($ipc['category'], MachineLine::IPC_CATEGORIES, true)) {
                $rows[] = $row + ['action' => 'manual', 'line_code' => null, 'note' => 'unknown IPC category'];

                continue;
            }

            $linked = $ipc['machine_line_code'];
            $candidate = $linked ?: self::normalise($ipc['code']);
            if ($candidate === null) {
                $rows[] = $row + ['action' => 'manual', 'line_code' => null, 'note' => 'code cannot be matched safely'];

                continue;
            }

            $line = $master->get($candidate);
            if ($line && ! $linked && str_starts_with($candidate, 'MU-') && $line->ipc_category !== $ipc['category']) {
                $rows[] = $row + ['action' => 'manual', 'line_code' => $candidate, 'note' => 'MU code exists but is not this IPC line'];

                continue;
            }

            if ($line) {
                $action = match (true) {
                    $line->ipc_category === null => 'set_role',
                    $line->ipc_category === $ipc['category'] => 'ok',
                    default => 'conflict',
                };
                $note = $action === 'conflict' ? 'master says '.$line->ipc_category : '';
                $rows[] = $row + ['action' => $action, 'line_code' => $candidate, 'note' => $note];

                continue;
            }

            if ($linked) {
                $rows[] = $row + ['action' => 'manual', 'line_code' => $linked, 'note' => 'linked code not in the master'];

                continue;
            }

            $category = self::AREA_TO_CATEGORY[strtoupper(trim($ipc['area']))] ?? null;
            if ($category === null || isset($plannedNew[$candidate])) {
                $rows[] = $row + ['action' => 'manual', 'line_code' => $candidate, 'note' => $category === null ? 'unknown area '.$ipc['area'] : 'duplicate IPC code'];

                continue;
            }

            $plannedNew[$candidate] = true;
            $rows[] = $row + ['action' => 'create', 'line_code' => $candidate, 'note' => $category];
        }

        return $rows;
    }

    /**
     * Applies a plan in one transaction on this app's own DB.
     *
     * @param  list<array{ipc_id: int, ipc_code: string, ipc_category: string, name: string, action: string, line_code: string|null, note: string}>  $plan
     * @return array{created: int, roles: int}
     */
    public function apply(array $plan): array
    {
        $created = 0;
        $roles = 0;

        DB::transaction(function () use ($plan, &$created, &$roles) {
            foreach ($plan as $row) {
                if ($row['action'] === 'set_role') {
                    $roles += MachineLine::query()->where('line_code', $row['line_code'])->whereNull('ipc_category')
                        ->update(['ipc_category' => $row['ipc_category']]);
                } elseif ($row['action'] === 'create' && ! MachineLine::withTrashed()->where('line_code', $row['line_code'])->exists()) {
                    MachineLine::create([
                        'line_code' => $row['line_code'],
                        'category' => $row['note'],
                        'ipc_category' => $row['ipc_category'],
                        'name' => $row['name'],
                        'status' => 'To be verified',
                        'is_active' => true,
                        'remarks' => 'Diadopsi dari Master Line IPC (kode IPC: '.$row['ipc_code'].').',
                    ]);
                    $created++;
                }
            }
        });

        return ['created' => $created, 'roles' => $roles];
    }

    /** @return list<array{id: int, category: string, area: string, code: string, name: string, machine_line_code: string|null}> */
    private function ipcLines(): array
    {
        $schema = Schema::connection(self::CONNECTION);
        $columns = ['id', 'category', 'area', 'code', 'name'];
        if ($schema->hasColumn('master_lines', 'machine_line_code')) {
            $columns[] = 'machine_line_code';
        }

        $rows = DB::connection(self::CONNECTION)->table('master_lines')
            ->whereNull('deleted_at')->where('is_active', 1)
            ->orderBy('category')->orderBy('code')
            ->get($columns);

        $lines = [];
        foreach ($rows as $r) {
            $link = data_get($r, 'machine_line_code');
            $lines[] = [
                'id' => (int) data_get($r, 'id'),
                'category' => (string) data_get($r, 'category'),
                'area' => (string) data_get($r, 'area'),
                'code' => (string) data_get($r, 'code'),
                'name' => (string) data_get($r, 'name'),
                'machine_line_code' => is_string($link) && $link !== '' ? $link : null,
            ];
        }

        return $lines;
    }
}
