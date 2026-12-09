<?php

namespace App\Console\Commands;

use App\Models\MdFinishedGood;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

#[Signature('master:import-ierp-items {file : iERP item export CSV (item_code, management_type_name, ...)} {--dry-run : Report only, write nothing}')]
#[Description('Fill md_finished_goods.ierp_item_type (iERP management type) for FG codes that already exist in the master. Never creates or deletes rows.')]
class MasterImportIerpItems extends Command
{
    public function handle(): int
    {
        $file = (string) $this->argument('file');
        if (! is_file($file)) {
            $this->error("File not found: {$file}");

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        if (! $dry && ! Schema::hasColumn('md_finished_goods', 'ierp_item_type')) {
            $this->error('Column ierp_item_type is missing: run migration 2026_12_22_000001 first.');

            return self::FAILURE;
        }

        $current = MdFinishedGood::query()->whereNull('deleted_at')->pluck('fg_code')->flip();
        $handle = fopen($file, 'r');
        $header = array_flip((array) fgetcsv($handle, 0, ',', '"', ''));
        foreach (['item_code', 'management_type_name'] as $col) {
            if (! isset($header[$col])) {
                $this->error("Column {$col} not found in the file.");

                return self::FAILURE;
            }
        }

        $stats = ['rows' => 0, 'fg_in_master' => 0, 'updated' => 0, 'no_type' => 0];
        while (($r = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $stats['rows']++;
            $code = trim((string) ($r[$header['item_code']] ?? ''));
            if (! isset($current[$code])) {
                continue;
            }
            $stats['fg_in_master']++;
            $type = trim((string) ($r[$header['management_type_name']] ?? ''));
            if ($type === '') {
                $stats['no_type']++;

                continue;
            }
            if (! $dry) {
                MdFinishedGood::query()->where('fg_code', $code)->update(['ierp_item_type' => mb_substr($type, 0, 150)]);
            }
            $stats['updated']++;
        }
        fclose($handle);

        $this->table(array_keys($stats), [array_values($stats)]);
        $this->info($dry ? 'Dry run: nothing was written.' : 'Import done.');

        return self::SUCCESS;
    }
}
