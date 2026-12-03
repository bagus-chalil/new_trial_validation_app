<?php

namespace App\Console\Commands;

use App\Actions\MasterData\ImportPackagingMaterials;
use App\Services\MasterData\MasterActor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('master:import-pm {file : CSV or XLSX (pm_code, name, pm_type, supplier, uom, description, optional fg_code)} {--dry-run : Run everything, then roll back (writes nothing)}')]
#[Description('Import Packaging Materials into the central master (idempotent, never deletes). Optional fg_code column also links the PM to that FG.')]
class MasterImportPm extends Command
{
    public function handle(ImportPackagingMaterials $import): int
    {
        $file = (string) $this->argument('file');
        if (! is_file($file)) {
            $this->error("File not found: {$file}");

            return self::FAILURE;
        }

        $stats = $import($file, new MasterActor(null, 'Import PM', 'trial', 'manual'), (bool) $this->option('dry-run'));
        $this->table(array_keys($stats), [array_values($stats)]);
        $this->info($this->option('dry-run') ? 'Dry run: nothing was written.' : 'Import done.');

        return self::SUCCESS;
    }
}
