<?php

namespace App\Services\CentralMaster;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Read-only view of the central FG / Bulk master (`md_*`, owned by
 * new_trial_validation_app, v2.0 Tahap M). Uses the same read-only
 * `machine_master` connection as the Master Line sync. Unreadable or not yet
 * migrated = null, so the sync changes nothing.
 *
 * Since the iERP import (2026-12-11) the centre also holds ~12k FGs that IPC
 * never runs (WIP, discontinued). Each FG therefore carries `source`,
 * `ierp_status`, `ierp_supply_type` and `referenced` (used anywhere in Trial Validation), so the
 * sync can decide what is worth creating in IPC. Missing columns/tables (a
 * centre not yet migrated) read as null / false.
 */
class CentralMasterDirectory
{
    /** Tables in the Trial Validation DB that point at an FG code. */
    private const REFERENCES = [
        'trials_header' => 'finish_good_code',
        'vd_assessment_extras' => 'fg_code',
        'vd_fg_mappings' => 'fg_code',
        'vd_im_masters' => 'fg_code',
        'vd_qco_forms' => 'fg_code',
        'vd_feedback_loops' => 'fg_code',
    ];

    /**
     * @return array<string, array{code: string, name: string, active: bool, bulks: list<string>, source: ?string, ierp_status: ?string, ierp_supply_type: ?string, referenced: bool}>|null keyed by normalised FG code
     */
    public static function finishedGoods(): ?array
    {
        try {
            $connection = DB::connection((string) config('database.machine_master_connection', 'machine_master'));
            $schema = $connection->getSchemaBuilder();
            if (! $schema->hasTable('md_finished_goods') || ! $schema->hasTable('md_fg_bulks')) {
                return null;
            }

            $bulks = $connection->table('md_fg_bulks')
                ->join('md_bulks', 'md_bulks.bulk_code', '=', 'md_fg_bulks.bulk_code')
                ->whereNull('md_bulks.deleted_at')
                ->orderBy('md_fg_bulks.bulk_code')
                ->get(['md_fg_bulks.fg_code', 'md_fg_bulks.bulk_code'])
                ->groupBy('fg_code')
                ->map(fn ($rows) => $rows->pluck('bulk_code')->all());

            $columns = ['fg_code', 'name', 'is_active'];
            foreach (['source', 'ierp_status', 'ierp_supply_type'] as $optional) {
                if ($schema->hasColumn('md_finished_goods', $optional)) {
                    $columns[] = $optional;
                }
            }
            $referenced = self::referencedCodes($connection);

            $result = [];
            foreach ($connection->table('md_finished_goods')->whereNull('deleted_at')->get($columns) as $fg) {
                $code = self::key((string) $fg->fg_code);
                $result[$code] = [
                    'code' => (string) $fg->fg_code,
                    'name' => (string) $fg->name,
                    'active' => (bool) $fg->is_active,
                    'bulks' => array_values($bulks->get($fg->fg_code, [])),
                    'source' => isset($fg->source) ? (string) $fg->source : null,
                    'ierp_status' => isset($fg->ierp_status) ? (string) $fg->ierp_status : null,
                    'ierp_supply_type' => isset($fg->ierp_supply_type) ? (string) $fg->ierp_supply_type : null,
                    'referenced' => isset($referenced[$code]),
                ];
            }

            return $result;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Comparison key for an FG code: upper case, trimmed, without invisible
     * characters (IPC holds a few codes typed with a hidden U+2060 prefix).
     */
    public static function key(string $code): string
    {
        return mb_strtoupper(trim((string) preg_replace('/[\x{200B}-\x{200D}\x{2060}\x{FEFF}]/u', '', $code)));
    }

    /** @return array<string, true> */
    private static function referencedCodes(Connection $connection): array
    {
        $schema = $connection->getSchemaBuilder();
        $codes = [];
        foreach (self::REFERENCES as $table => $column) {
            // A table the read-only account can't see (no GRANT yet) only loses its references.
            try {
                if (! $schema->hasTable($table) || ! $schema->hasColumn($table, $column)) {
                    continue;
                }
                $connection->table($table)->whereNotNull($column)->where($column, '!=', '')
                    ->distinct()->pluck($column)
                    ->each(function ($code) use (&$codes) {
                        $codes[self::key((string) $code)] = true;
                    });
            } catch (Throwable) {
                continue;
            }
        }

        return $codes;
    }
}
