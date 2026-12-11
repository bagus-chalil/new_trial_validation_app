<?php

namespace App\Services\CentralMaster;

use App\Models\MasterProduct;
use App\Models\MasterProductBulkCode;
use Illuminate\Support\Facades\DB;

/**
 * Trial Validation v2.0 Tahap M part 2: IPC's `master_products` +
 * `master_product_bulk_codes` are a synced copy of the central FG / Bulk master
 * (`md_*`). The centre wins for identity: FG code, name, active flag and the
 * bulk list. IPC keeps `shelf_life_months` and `coding_formula` (never sent,
 * never overwritten here).
 *
 *  - FG missing locally: created. Name / active differ: updated.
 *  - Soft-deleted locally but active in the centre: restored.
 *  - Bulk missing locally: created (or restored); local bulk not in the centre: soft-deleted.
 *  - Local FG not in the centre: left alone, only reported ("orphan").
 *
 * Full sync (the 10-minute cron) is conservative since the iERP import put
 * ~12k FGs in the centre that IPC never runs (2026-12-11):
 *  - a new FG is only created when it is active, not iERP status Z, not a WIP
 *    item, filed as FG (supply type 1) in iERP when known, and either used in Trial Validation or entered by hand / from IPC
 *    (not a bulk iERP load); the rest is reported as "skip";
 *  - a centre FG that has no bulk at all never strips IPC's bulks (the centre
 *    just doesn't know them yet);
 *  - names that came from the old trial `products` list never overwrite IPC's.
 * A single-FG apply (right after an IPC write-through) keeps the full rules:
 * that FG was just written by an IPC user on purpose.
 * Codes are matched without invisible characters (hidden U+2060 prefixes).
 *
 * Never hard-deletes, never touches ipc_batches. Centre unreadable = plan()
 * reports `available = false` and nothing changes.
 */
class SyncCentralMasterProducts
{
    /**
     * @return array{available: bool, rows: list<array{action: string, fg_code: string, name: string, changes: list<string>}>}
     */
    public function plan(?string $onlyFgCode = null): array
    {
        $central = CentralMasterDirectory::finishedGoods();
        if ($central === null) {
            return ['available' => false, 'rows' => []];
        }

        $only = $onlyFgCode !== null ? CentralMasterDirectory::key($onlyFgCode) : null;
        $full = $only === null;
        $local = MasterProduct::withTrashed()->get()->keyBy(fn (MasterProduct $p) => CentralMasterDirectory::key($p->fg_code));
        $bulksByProduct = MasterProductBulkCode::withTrashed()->get()->groupBy('master_product_id');
        $rows = [];

        foreach ($central as $key => $fg) {
            // Numeric FG codes become int array keys in PHP: compare as strings.
            $key = (string) $key;
            if ($only !== null && $key !== $only) {
                continue;
            }
            $product = $local->get($key);
            if ($product === null) {
                $skip = $full ? self::skipReason($fg) : null;
                $rows[] = $skip !== null
                    ? $this->row('skip', $fg, [$skip])
                    : $this->row('create', $fg, ['new FG', count($fg['bulks']).' bulk']);

                continue;
            }

            $changes = [];
            if ($product->product_name !== $fg['name'] && self::takesName($fg, $full)) {
                $changes[] = 'name';
            }
            if ($product->trashed() && $fg['active']) {
                $changes[] = 'restore';
            } elseif (! $product->trashed() && (bool) $product->is_active !== $fg['active']) {
                $changes[] = 'active';
            }

            $have = ($bulksByProduct->get($product->id) ?? collect())->keyBy(fn (MasterProductBulkCode $b) => mb_strtoupper($b->bulk_code));
            $want = collect($fg['bulks'])->mapWithKeys(fn ($c) => [mb_strtoupper($c) => $c]);
            foreach ($want as $k => $code) {
                $b = $have->get($k);
                if ($b === null) {
                    $changes[] = "+bulk $code";
                } elseif ($b->trashed()) {
                    $changes[] = "restore bulk $code";
                }
            }
            if (self::stripsBulks($fg, $full)) {
                foreach ($have as $k => $b) {
                    if (! $b->trashed() && ! $want->has($k)) {
                        $changes[] = "-bulk {$b->bulk_code}";
                    }
                }
            }

            $rows[] = $this->row($changes === [] ? 'ok' : 'update', $fg, $changes);
        }

        if ($full) {
            foreach ($local as $key => $product) {
                if (! isset($central[$key]) && ! $product->trashed()) {
                    $rows[] = ['action' => 'orphan', 'fg_code' => $product->fg_code, 'name' => $product->product_name, 'changes' => []];
                }
            }
        }

        return ['available' => true, 'rows' => $rows];
    }

    /**
     * Applies the plan in one transaction. $onlyFgCode limits it to one FG (used right after a write-through).
     *
     * @return array{available: bool, created: int, updated: int, orphans: int, skipped: int}
     */
    public function apply(?string $onlyFgCode = null): array
    {
        $central = CentralMasterDirectory::finishedGoods();
        $count = ['available' => $central !== null, 'created' => 0, 'updated' => 0, 'orphans' => 0, 'skipped' => 0];
        if ($central === null) {
            return $count;
        }

        $full = $onlyFgCode === null;
        $plan = $this->plan($onlyFgCode);
        $local = MasterProduct::withTrashed()->get()->keyBy(fn (MasterProduct $p) => CentralMasterDirectory::key($p->fg_code));
        DB::transaction(function () use ($plan, $central, $local, $full, &$count) {
            foreach ($plan['rows'] as $row) {
                if ($row['action'] === 'orphan') {
                    $count['orphans']++;

                    continue;
                }
                if ($row['action'] === 'skip') {
                    $count['skipped']++;

                    continue;
                }
                if ($row['action'] === 'ok') {
                    continue;
                }
                $key = CentralMasterDirectory::key($row['fg_code']);
                $this->write($central[$key], $local->get($key), $full);
                $count[$row['action'] === 'create' ? 'created' : 'updated']++;
            }
        });

        return $count;
    }

    /** @param  array{code: string, name: string, active: bool, bulks: list<string>, source?: ?string}  $fg */
    private function write(array $fg, ?MasterProduct $product, bool $full): void
    {
        // An existing product keeps its own fg_code spelling (batches point at it).
        $product ??= new MasterProduct(['fg_code' => $fg['code']]);
        if ($product->trashed() && $fg['active']) {
            $product->deleted_at = null;
            $product->deleted_by = null;
        }
        if (! $product->exists || self::takesName($fg, $full)) {
            $product->product_name = $fg['name'];
        }
        $product->is_active = $fg['active'];
        $product->save();

        $want = collect($fg['bulks'])->mapWithKeys(fn ($c) => [mb_strtoupper($c) => $c]);
        $have = MasterProductBulkCode::withTrashed()->where('master_product_id', $product->id)->get()->keyBy(fn (MasterProductBulkCode $b) => mb_strtoupper($b->bulk_code));

        foreach ($want as $k => $code) {
            $b = $have->get($k);
            if ($b === null) {
                MasterProductBulkCode::create(['master_product_id' => $product->id, 'bulk_code' => $code, 'is_active' => true]);
            } elseif ($b->trashed()) {
                $b->deleted_at = null;
                $b->deleted_by = null;
                $b->save();
            }
        }
        if (self::stripsBulks($fg, $full)) {
            foreach ($have as $k => $b) {
                if (! $b->trashed() && ! $want->has($k)) {
                    $b->delete();
                }
            }
        }
    }

    /**
     * Why a centre FG that IPC doesn't have yet is not created by the full sync (null = create it).
     *
     * @param  array{code: string, name: string, active: bool, source?: ?string, ierp_status?: ?string, ierp_supply_type?: ?string, referenced?: bool}  $fg
     */
    public static function skipReason(array $fg): ?string
    {
        if (! $fg['active']) {
            return 'inactive';
        }
        if (strtoupper((string) ($fg['ierp_status'] ?? '')) === 'Z') {
            return 'iERP status Z';
        }
        $type = (string) ($fg['ierp_supply_type'] ?? '');
        if ($type !== '' && $type !== '1') {
            return 'iERP type '.$type.' (not FG)';
        }
        if (self::isWip($fg['code'], $fg['name'])) {
            return 'WIP item';
        }
        $source = $fg['source'] ?? null;
        if (($fg['referenced'] ?? false) || $source === null || in_array($source, ['manual', 'ipc_app', 'ipc_seed'], true)) {
            return null;
        }

        return 'not used in Trial Validation (source '.$source.')';
    }

    /** WIP / semi-finished item: "(WIP" in the name, or a 12-digit code (9-digit FG + 101/201 suffix). */
    public static function isWip(string $code, string $name): bool
    {
        return stripos($name, '(WIP') !== false
            || preg_match('/^\d{9}[12]01$/', CentralMasterDirectory::key($code)) === 1;
    }

    /** @param  array{source?: ?string}  $fg */
    private static function takesName(array $fg, bool $full): bool
    {
        return ! $full || ($fg['source'] ?? null) !== 'legacy_product';
    }

    /** @param  array{bulks: list<string>}  $fg */
    private static function stripsBulks(array $fg, bool $full): bool
    {
        return ! $full || $fg['bulks'] !== [];
    }

    /**
     * @param  array{code: string, name: string, active: bool, bulks: list<string>}  $fg
     * @param  list<string>  $changes
     * @return array{action: string, fg_code: string, name: string, changes: list<string>}
     */
    private function row(string $action, array $fg, array $changes): array
    {
        return ['action' => $action, 'fg_code' => $fg['code'], 'name' => $fg['name'], 'changes' => $changes];
    }
}
