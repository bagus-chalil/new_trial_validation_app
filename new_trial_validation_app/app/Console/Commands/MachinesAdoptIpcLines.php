<?php

namespace App\Console\Commands;

use App\Services\Machines\IpcLineAdoption;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('machines:adopt-ipc-lines {--apply : Write to mc_lines (default is a dry run)}')]
#[Description('Make the Machine Master the source of IPC lines: set ipc_category on matching lines and adopt IPC lines the master lacks. Reads ipc_system read-only, never writes there.')]
class MachinesAdoptIpcLines extends Command
{
    public function handle(IpcLineAdoption $adoption): int
    {
        try {
            $plan = $adoption->plan();
        } catch (Throwable $e) {
            $this->error('Cannot read IPC master_lines (connection '.IpcLineAdoption::CONNECTION.'): '.$e->getMessage());

            return self::FAILURE;
        }

        $this->table(
            ['IPC id', 'IPC code', 'IPC category', 'Name', 'Action', 'Master line', 'Note'],
            array_map(fn ($r) => [$r['ipc_id'], $r['ipc_code'], $r['ipc_category'], $r['name'], $r['action'], $r['line_code'] ?? '-', $r['note']], $plan),
        );

        $count = array_count_values(array_column($plan, 'action'));
        $this->line(sprintf(
            '%d already OK, %d get an IPC role, %d new master lines, %d conflicts, %d need a manual choice.',
            $count['ok'] ?? 0, $count['set_role'] ?? 0, $count['create'] ?? 0, $count['conflict'] ?? 0, $count['manual'] ?? 0,
        ));

        if (! $this->option('apply')) {
            $this->info('Dry run: nothing written. Use --apply to save.');

            return self::SUCCESS;
        }

        $result = $adoption->apply($plan);
        $this->info("Applied: {$result['roles']} roles set, {$result['created']} lines created. Then run `php artisan lines:sync-machine-master --apply` in ipc_app.");

        return self::SUCCESS;
    }
}
