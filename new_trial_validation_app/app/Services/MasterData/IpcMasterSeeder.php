<?php

namespace App\Services\MasterData;

use App\Actions\MasterData\SaveFinishedGood;
use App\Models\FgMapping;
use App\Models\MdBulk;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Seeds the central FG / Bulk master from IPC's `master_products` and
 * `master_product_bulk_codes` (the richest source: ~8.6k FG). READ-ONLY on
 * `ipc_system`. Idempotent by fg_code. Names are taken from IPC; any
 * difference against the Trial `products` table or the official iERP list
 * (`vd_fg_mappings`) is reported for a human to review, never resolved by a
 * guess. Dummy FG codes (FG-0001) are not seeded.
 */
class IpcMasterSeeder
{
    public const CONNECTION = 'ipc_system';

    public function __construct(private readonly SaveFinishedGood $saveFinishedGood) {}

    /**
     * @return array{stats: array<string, int>, conflicts: list<array<string, string>>}
     */
    public function run(bool $dryRun, string $connection = self::CONNECTION): array
    {
        $ipc = DB::connection($connection);

        $bulksByProduct = $ipc->table('master_product_bulk_codes')
            ->whereNull('deleted_at')->where('is_active', 1)
            ->orderBy('id')->get(['master_product_id', 'bulk_code'])
            ->groupBy('master_product_id');

        $products = $ipc->table('master_products')->whereNull('deleted_at')->orderBy('id')
            ->get(['id', 'fg_code', 'product_name', 'is_active']);

        // Product type lives on the trials, not on `products`: use it only when every
        // trial of that product has the same one.
        $typeByProduct = DB::table('trials_header')->whereNull('deleted_at')->whereNotNull('product_id')
            ->whereNotNull('product_type')->where('product_type', '!=', '')
            ->groupBy('product_id')->havingRaw('count(distinct product_type) = 1')
            ->selectRaw('product_id, min(product_type) as product_type')->pluck('product_type', 'product_id');

        $trialProducts = Product::query()->whereNull('deleted_at')
            ->get(['id', 'product_name', 'finish_good_code'])
            ->groupBy(fn (Product $p) => MasterCode::normalize($p->finish_good_code));
        $ierp = FgMapping::query()->pluck('item_name', 'fg_code')
            ->mapWithKeys(fn ($name, $code) => [MasterCode::normalize((string) $code) => $name]);

        $stats = [
            'ipc_fg_rows' => $products->count(), 'skipped_dummy' => 0, 'skipped_invalid' => 0, 'skipped_duplicate' => 0,
            'created' => 0, 'updated' => 0, 'unchanged' => 0,
            'bulks_before' => MdBulk::query()->count(), 'bulks_after' => 0,
            'fg_multi_bulk' => 0, 'product_type_filled' => 0,
            'conflict_vs_trial_products' => 0, 'conflict_vs_ierp' => 0, 'ierp_matched' => 0,
        ];
        $conflicts = [];
        $seen = [];

        $run = function () use ($products, $bulksByProduct, $trialProducts, $typeByProduct, $ierp, &$stats, &$conflicts, &$seen): void {
            foreach ($products as $row) {
                // A few IPC codes were typed with a hidden U+2060 prefix.
                $code = MasterCode::normalize((string) preg_replace('/[\x{200B}-\x{200D}\x{2060}\x{FEFF}]/u', '', (string) $row->fg_code));
                if (MasterCode::isDummyFg($code)) {
                    $stats['skipped_dummy']++;

                    continue;
                }
                if (! MasterCode::isValid($code)) {
                    $stats['skipped_invalid']++;

                    continue;
                }
                if (isset($seen[$code])) {
                    $stats['skipped_duplicate']++;

                    continue;
                }
                $seen[$code] = true;

                $name = trim((string) $row->product_name);
                $bulkCodes = $bulksByProduct->get($row->id, collect())->pluck('bulk_code')->all();
                if (count($bulkCodes) > 1) {
                    $stats['fg_multi_bulk']++;
                }

                $data = ['fg_code' => $code, 'name' => $name, 'is_active' => (bool) $row->is_active, 'bulk_codes' => $bulkCodes];

                $trial = $trialProducts->get($code);
                if ($trial !== null) {
                    $types = $trial->map(fn (Product $p) => $typeByProduct->get($p->id))->filter()->unique();
                    if ($types->count() === 1) {
                        $data['product_type'] = (string) $types->first();
                        $stats['product_type_filled']++;
                    }
                    $other = $trial->first(fn (Product $p) => $this->nameKey($p->product_name) !== $this->nameKey($name));
                    if ($other !== null) {
                        $stats['conflict_vs_trial_products']++;
                        $conflicts[] = ['fg_code' => $code, 'source' => 'trial products', 'ipc_name' => $name, 'other_name' => (string) $other->product_name];
                    }
                }

                if ($ierp->has($code)) {
                    $stats['ierp_matched']++;
                    if ($this->nameKey((string) $ierp[$code]) !== $this->nameKey($name)) {
                        $stats['conflict_vs_ierp']++;
                        $conflicts[] = ['fg_code' => $code, 'source' => 'iERP', 'ipc_name' => $name, 'other_name' => (string) $ierp[$code]];
                    }
                }

                $result = ($this->saveFinishedGood)($data, new MasterActor(null, 'Seeder IPC', 'trial', 'ipc_seed'));
                $stats[$result['action'] === 'create' ? 'created' : ($result['action'] === 'update' ? 'updated' : 'unchanged')]++;
            }
            $stats['bulks_after'] = MdBulk::query()->count();
        };

        // Existing FGs are re-saved here; that must not create thousands of legacy `products` mirror rows.
        if ($dryRun) {
            DB::beginTransaction();
            try {
                FgProductMirror::withoutMirroring($run);
            } finally {
                DB::rollBack();
            }
        } else {
            DB::transaction(fn () => FgProductMirror::withoutMirroring($run));
        }

        return ['stats' => $stats, 'conflicts' => $conflicts];
    }

    private function nameKey(?string $name): string
    {
        return (string) Str::of((string) $name)->squish()->lower();
    }
}
