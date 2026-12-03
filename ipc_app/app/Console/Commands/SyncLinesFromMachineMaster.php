<?php

namespace App\Console\Commands;

use App\Services\MachineMaster\MachineLineDirectory;
use App\Services\MachineMaster\SyncMasterLines;
use Illuminate\Console\Command;

class SyncLinesFromMachineMaster extends Command
{
    protected $signature = 'lines:sync-machine-master {--apply : Write the changes (default is a dry run)}';

    protected $description = 'Sync master_lines from the Machine Master (new_trial_validation_app): create, link, update and deactivate IPC lines. Never deletes.';

    public function handle(SyncMasterLines $sync): int
    {
        $plan = $sync->plan();
        if (! $plan['available']) {
            $this->error('Machine Master unreachable or not upgraded (connection '.MachineLineDirectory::connectionName().', column mc_lines.ipc_category). Nothing changed.');

            return self::FAILURE;
        }

        $this->table(['Action', 'IPC id', 'IPC code', 'Master line', 'Name', 'Changes'], array_map(fn ($r) => [
            $r['action'], $r['ipc_id'] ?? '-', $r['ipc_code'] ?? '-', $r['line_code'] ?? '-', $r['name'],
            collect($r['changes'])->map(fn ($c, $f) => $f.': '.var_export($c[0], true).' -> '.var_export($c[1], true))->implode('; '),
        ], array_values(array_filter($plan['rows'], fn ($r) => $r['action'] !== 'ok'))));

        $count = array_count_values(array_column($plan['rows'], 'action'));
        $this->line(collect($count)->map(fn ($n, $a) => "$a: $n")->implode(', '));

        if (! $this->option('apply')) {
            $this->info('Dry run: nothing written. Use --apply to save.');

            return self::SUCCESS;
        }

        $result = $sync->apply();
        $this->info("Applied: {$result['created']} created, {$result['linked']} linked, {$result['updated']} updated, {$result['deactivated']} deactivated; {$result['unlinked']} still unlinked.");

        return self::SUCCESS;
    }
}
