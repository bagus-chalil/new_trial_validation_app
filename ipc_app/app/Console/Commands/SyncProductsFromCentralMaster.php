<?php

namespace App\Console\Commands;

use App\Services\CentralMaster\SyncCentralMasterProducts;
use Illuminate\Console\Command;

class SyncProductsFromCentralMaster extends Command
{
    protected $signature = 'products:sync-central-master {--apply : Write the changes (default is a dry run)}';

    protected $description = 'Sync master_products + bulk codes from the central FG/Bulk master (new_trial_validation_app). Never hard-deletes; shelf life and coding formula stay IPC-owned.';

    public function handle(SyncCentralMasterProducts $sync): int
    {
        $plan = $sync->plan();
        if (! $plan['available']) {
            $this->error('Central master unreachable or not migrated yet (md_* tables). Nothing changed.');

            return self::FAILURE;
        }

        $pending = array_values(array_filter($plan['rows'], fn ($r) => ! in_array($r['action'], ['ok', 'skip'], true)));
        $this->table(['Action', 'FG code', 'Name', 'Changes'], array_map(
            fn ($r) => [$r['action'], $r['fg_code'], mb_strimwidth($r['name'], 0, 50, '...'), implode(', ', array_slice($r['changes'], 0, 6))],
            array_slice($pending, 0, 200),
        ));
        if (count($pending) > 200) {
            $this->line('... '.(count($pending) - 200).' more rows not shown.');
        }
        $this->line(collect(array_count_values(array_column($plan['rows'], 'action')))->map(fn ($n, $a) => "$a: $n")->implode(', '));
        $skipped = array_filter($plan['rows'], fn ($r) => $r['action'] === 'skip');
        if ($skipped !== []) {
            $this->line('Not created in IPC (centre only): '.collect(array_count_values(array_map(fn ($r) => $r['changes'][0] ?? '?', $skipped)))
                ->sortDesc()->map(fn ($n, $why) => "$why: $n")->implode(', '));
        }

        if (! $this->option('apply')) {
            $this->info('Dry run: nothing written. Use --apply to save.');

            return self::SUCCESS;
        }

        $r = $sync->apply();
        $this->info("Applied: {$r['created']} created, {$r['updated']} updated; {$r['skipped']} centre-only FGs not created; {$r['orphans']} local-only products left alone.");

        return self::SUCCESS;
    }
}
