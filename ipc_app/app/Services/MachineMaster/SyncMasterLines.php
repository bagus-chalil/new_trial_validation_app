<?php

namespace App\Services\MachineMaster;

use App\Models\MasterLine;
use Illuminate\Support\Facades\DB;

/**
 * Trial Validation v2.0 Tahap 7a: IPC's `master_lines` is a synced copy of the
 * Machine Master (`mc_lines`, maintained in new_trial_validation_app). A master
 * line with `ipc_category` set is an IPC line:
 *
 *  - linked IPC line (`machine_line_code`): category <- ipc_category, area <-
 *    master category, active <- master active; the IPC name is kept. A master
 *    line that is deleted, inactive or no longer an IPC line deactivates it;
 *  - unlinked IPC line whose normalised code matches an IPC master line: link
 *    it (an "MU-nn" code only when the IPC categories agree);
 *  - IPC master line without any IPC row: create one (code = line code, name =
 *    master name, new QR token).
 *
 * Never deletes, never changes an existing IPC `code` (it is on printed
 * reports), never touches unlinked lines it can't match. Reads the master
 * read-only; when the master is unreachable plan() reports it and changes
 * nothing.
 */
class SyncMasterLines
{
    /**
     * @return array{available: bool, rows: list<array{action: string, ipc_id: int|null, ipc_code: string|null, line_code: string|null, name: string, changes: array<string, array{0: mixed, 1: mixed}>}>}
     */
    public function plan(): array
    {
        $master = MachineLineDirectory::allLinesForSync();
        if ($master === null) {
            return ['available' => false, 'rows' => []];
        }

        $rows = [];
        $taken = [];
        $lines = MasterLine::query()->orderBy('category')->orderBy('code')->get();

        foreach ($lines->whereNotNull('machine_line_code') as $line) {
            $taken[$line->machine_line_code] = true;
            $m = $master[$line->machine_line_code] ?? null;
            if ($m === null) {
                $rows[] = $this->row('unknown', $line, $line->machine_line_code, $line->name);

                continue;
            }
            $changes = $this->diff($line, $m);
            $action = $changes === [] ? 'ok' : (isset($changes['is_active']) && $changes['is_active'][1] === false ? 'deactivate' : 'update');
            $rows[] = $this->row($action, $line, $m['code'], $line->name, $changes);
        }

        foreach ($lines->whereNull('machine_line_code') as $line) {
            $code = MachineLineDirectory::normalise((string) $line->code);
            $m = $code !== null ? ($master[$code] ?? null) : null;
            $usable = $m && $m['ipc_category'] && $m['active'] && ! isset($taken[$code])
                && (! str_starts_with($code, 'MU-') || $m['ipc_category'] === $line->category);
            if (! $usable) {
                $rows[] = $this->row('unlinked', $line, null, $line->name);

                continue;
            }
            $taken[$code] = true;
            $rows[] = $this->row('link', $line, $code, $line->name, ['machine_line_code' => [null, $code]] + $this->diff($line, $m));
        }

        $trashedLinks = MasterLine::onlyTrashed()->whereNotNull('machine_line_code')->pluck('machine_line_code')->flip();
        foreach ($master as $code => $m) {
            if (! $m['ipc_category'] || ! $m['active'] || isset($taken[$code])) {
                continue;
            }
            $rows[] = [
                'action' => isset($trashedLinks[$code]) ? 'deleted_in_ipc' : 'create',
                'ipc_id' => null, 'ipc_code' => null, 'line_code' => $code, 'name' => $m['name'],
                'changes' => ['category' => [null, $m['ipc_category']], 'area' => [null, $m['category']]],
            ];
        }

        return ['available' => true, 'rows' => $rows];
    }

    /**
     * Applies plan() in one transaction.
     *
     * @return array{available: bool, created: int, linked: int, updated: int, deactivated: int, unlinked: int}
     */
    public function apply(): array
    {
        $plan = $this->plan();
        $count = ['available' => $plan['available'], 'created' => 0, 'linked' => 0, 'updated' => 0, 'deactivated' => 0, 'unlinked' => 0];
        if (! $plan['available']) {
            return $count;
        }

        DB::transaction(function () use ($plan, &$count) {
            foreach ($plan['rows'] as $row) {
                switch ($row['action']) {
                    case 'create':
                        MasterLine::create([
                            'code' => $row['line_code'], 'machine_line_code' => $row['line_code'], 'name' => $row['name'],
                            'category' => $row['changes']['category'][1], 'area' => $row['changes']['area'][1], 'is_active' => true,
                        ]);
                        $count['created']++;
                        break;
                    case 'link':
                    case 'update':
                    case 'deactivate':
                        $line = MasterLine::findOrFail($row['ipc_id']);
                        foreach ($row['changes'] as $field => [, $new]) {
                            $line->{$field} = $new;
                        }
                        $line->save();
                        $count[$row['action'] === 'link' ? 'linked' : ($row['action'] === 'update' ? 'updated' : 'deactivated')]++;
                        break;
                    case 'unlinked':
                        $count['unlinked']++;
                        break;
                }
            }
        });

        return $count;
    }

    /**
     * @param  array{code: string, name: string, category: string, ipc_category: string|null, active: bool}  $m
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    private function diff(MasterLine $line, array $m): array
    {
        // The IPC name is kept on purpose (user decision 2026-11-30): operators know
        // "Skincare 17", several master lines share one name ("Manual/Piston").
        $isIpcLine = $m['active'] && $m['ipc_category'];
        $want = $isIpcLine
            ? ['category' => $m['ipc_category'], 'area' => $m['category'], 'is_active' => true]
            : ['is_active' => false];

        $changes = [];
        foreach ($want as $field => $value) {
            if ($line->{$field} !== $value) {
                $changes[$field] = [$line->{$field}, $value];
            }
        }

        return $changes;
    }

    /**
     * @param  array<string, array{0: mixed, 1: mixed}>  $changes
     * @return array{action: string, ipc_id: int, ipc_code: string, line_code: string|null, name: string, changes: array<string, array{0: mixed, 1: mixed}>}
     */
    private function row(string $action, MasterLine $line, ?string $code, string $name, array $changes = []): array
    {
        return ['action' => $action, 'ipc_id' => $line->id, 'ipc_code' => $line->code, 'line_code' => $code, 'name' => $name, 'changes' => $changes];
    }
}
