<?php

namespace App\Console\Commands;

use App\Services\MasterData\IpcMasterSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('master:seed-from-ipc {--apply : Write to the master (default is a dry run that rolls back)} {--report= : CSV path for the name-conflict report}')]
#[Description('Seed the central FG / Bulk master (md_*) from IPC master_products. Reads ipc_system read-only, idempotent, reports name conflicts instead of guessing.')]
class MasterSeedFromIpc extends Command
{
    public function handle(IpcMasterSeeder $seeder): int
    {
        $apply = (bool) $this->option('apply');
        $result = $seeder->run(! $apply);

        $this->table(['stat', 'value'], collect($result['stats'])->map(fn ($v, $k) => [$k, $v])->values()->all());

        $conflicts = $result['conflicts'];
        if ($conflicts !== []) {
            $path = (string) ($this->option('report') ?: storage_path('app/master-seed-conflicts-'.now()->format('Ymd-His').'.csv'));
            $dir = dirname($path);
            if (! is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            $fh = fopen($path, 'w');
            if ($fh !== false) {
                fputcsv($fh, ['fg_code', 'compared_with', 'ipc_name', 'other_name']);
                foreach ($conflicts as $c) {
                    fputcsv($fh, [$c['fg_code'], $c['source'], $c['ipc_name'], $c['other_name']]);
                }
                fclose($fh);
                $this->warn(count($conflicts)." name difference(s) written to {$path} (review, nothing was changed because of them).");
            }
        }

        $this->info($apply ? 'Seed applied.' : 'Dry run: nothing was written. Use --apply to write.');

        return self::SUCCESS;
    }
}
