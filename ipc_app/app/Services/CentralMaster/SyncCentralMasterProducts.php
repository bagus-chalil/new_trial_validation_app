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

        $only = $onlyFgCode !== null ? mb_strtoupper(trim($onlyFgCode)) : null;
        $local = MasterProduct::withTrashed()->get()->keyBy(fn (MasterProduct $p) => mb_strtoupper($p->fg_code));
        $bulksByProduct = MasterProductBulkCode::withTrashed()->get()->groupBy('master_product_id');
        $rows = [];

        foreach ($central as $key => $fg) {
            if ($only !== null && $key !== $only) {
                continue;
            }
            $product = $local->get($key);
            if ($product === null) {
                $rows[] = $this->row('create', $fg, ['new FG', count($fg['bulks']).' bulk']);

                continue;
            }

            $changes = [];
            if ($product->product_name !== $fg['name']) {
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
            foreach ($have as $k => $b) {
                if (! $b->trashed() && ! $want->has($k)) {
                    $changes[] = "-bulk {$b->bulk_code}";
                }
            }

            $rows[] = $this->row($changes === [] ? 'ok' : 'update', $fg, $changes);
        }

        if ($only === null) {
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
     * @return array{available: bool, created: int, updated: int, orphans: int}
     */
    public function apply(?string $onlyFgCode = null): array
    {
        $central = CentralMasterDirectory::finishedGoods();
        $count = ['available' => $central !== null, 'created' => 0, 'updated' => 0, 'orphans' => 0];
        if ($central === null) {
            return $count;
        }

        $plan = $this->plan($onlyFgCode);
        DB::transaction(function () use ($plan, $central, &$count) {
            foreach ($plan['rows'] as $row) {
                if ($row['action'] === 'orphan') {
                    $count['orphans']++;

                    continue;
                }
                if ($row['action'] === 'ok') {
                    continue;
                }
                $this->write($central[mb_strtoupper($row['fg_code'])]);
                $count[$row['action'] === 'create' ? 'created' : 'updated']++;
            }
        });

        return $count;
    }

    /** @param  array{code: string, name: string, active: bool, bulks: list<string>}  $fg */
    private function write(array $fg): void
    {
        $product = MasterProduct::withTrashed()->where('fg_code', $fg['code'])->first() ?? new MasterProduct(['fg_code' => $fg['code']]);
        if ($product->trashed() && $fg['active']) {
            $product->deleted_at = null;
            $product->deleted_by = null;
        }
        $product->product_name = $fg['name'];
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
        foreach ($have as $k => $b) {
            if (! $b->trashed() && ! $want->has($k)) {
                $b->delete();
            }
        }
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
