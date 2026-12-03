<?php

namespace App\Services\CentralMaster;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Read-only view of the central FG / Bulk master (`md_*`, owned by
 * new_trial_validation_app, v2.0 Tahap M). Uses the same read-only
 * `machine_master` connection as the Master Line sync. Unreadable or not yet
 * migrated = null, so the sync changes nothing.
 */
class CentralMasterDirectory
{
    /**
     * @return array<string, array{code: string, name: string, active: bool, bulks: list<string>}>|null keyed by upper-case FG code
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

            $result = [];
            foreach ($connection->table('md_finished_goods')->whereNull('deleted_at')->get(['fg_code', 'name', 'is_active']) as $fg) {
                $code = mb_strtoupper((string) $fg->fg_code);
                $result[$code] = [
                    'code' => (string) $fg->fg_code,
                    'name' => (string) $fg->name,
                    'active' => (bool) $fg->is_active,
                    'bulks' => array_values($bulks->get($fg->fg_code, [])),
                ];
            }

            return $result;
        } catch (Throwable) {
            return null;
        }
    }
}
