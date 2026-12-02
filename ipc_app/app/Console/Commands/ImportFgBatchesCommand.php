<?php

namespace App\Console\Commands;

use App\Actions\Batches\ImportFgBatches;
use Illuminate\Console\Command;
use InvalidArgumentException;

/** `php artisan fg-batches:import {file.csv} [--apply]` — iERP FG Batch Number import (dry run by default). */
class ImportFgBatchesCommand extends Command
{
    protected $signature = 'fg-batches:import {file : CSV export dari iERP} {--apply : Simpan (tanpa ini hanya dry run)}';

    protected $description = 'Impor FG Batch Number dari CSV iERP (dry run by default)';

    public function handle(ImportFgBatches $import): int
    {
        try {
            $result = $import->handle((string) $this->argument('file'), null, ! $this->option('apply'));
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(($this->option('apply') ? 'Diimpor' : 'DRY RUN').": baru {$result['created']}, diperbarui {$result['updated']}, dilewati {$result['skipped']}, batch IPC tertaut {$result['linked']}");
        foreach (array_slice($result['errors'], 0, 20) as $error) {
            $this->warn($error);
        }

        return self::SUCCESS;
    }
}
