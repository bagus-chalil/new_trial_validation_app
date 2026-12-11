<?php

namespace App\Console\Commands;

use App\Services\MasterData\IerpItemImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

#[Signature('master:import-ierp-items
    {file : iERP item export CSV (id, item_code, item_name, supply_type, management_type_name, status, unit, ...)}
    {--dry-run : Report only, write nothing}
    {--deactivate-mismatched : Also switch off FG / Bulk / PM rows whose code iERP files under another supply type}')]
#[Description('Split the master data by iERP supply type (1 FG, 2 WIP, 3 Bulk, 6 Raw Material, 7 PM): copy the items to md_ierp_items and add / tag FG, Bulk and PM master rows. Never deletes.')]
class MasterImportIerpItems extends Command
{
    public function handle(IerpItemImporter $importer): int
    {
        $file = (string) $this->argument('file');
        if (! is_file($file)) {
            $this->error("File not found: {$file}");

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        if (! $dry && (! Schema::hasTable('md_ierp_items') || ! Schema::hasColumn('md_bulks', 'ierp_supply_type'))) {
            $this->error('md_ierp_items / ierp_* columns are missing: run migration 2026_12_31_000001 first.');

            return self::FAILURE;
        }

        try {
            $report = $importer->import($file, $dry, (bool) $this->option('deactivate-mismatched'));
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->line('Rows read: '.$report['rows'].'  kept: '.$report['kept'].'  skipped (other supply type / blank): '.$report['skipped']);
        $this->table(['supply_type', 'items'], collect($report['by_type'])->map(fn ($n, $t) => [$t, $n])->values()->all());
        $this->table(
            ['Master', 'New rows', 'Tagged existing', 'Other iERP type', 'Not in iERP', 'Deactivated'],
            collect($report['masters'])->map(fn ($m, $k) => [$k, $m['created'], $m['tagged'], $m['mismatched'], $m['not_in_ierp'], $m['deactivated']])->values()->all(),
        );
        foreach ($report['mismatch_samples'] as $master => $samples) {
            if ($samples !== []) {
                $this->line("Examples in {$master} that iERP files under another type: ".implode(', ', $samples));
            }
        }
        $this->info($dry ? 'Dry run: nothing was written.' : 'Import done.');

        return self::SUCCESS;
    }
}
