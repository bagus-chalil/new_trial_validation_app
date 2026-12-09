<?php

namespace App\Console\Commands;

use App\Models\MasterOption;
use Illuminate\Console\Command;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Loads the product categories (master_options type product_category) from the
 * "Product" sheet of the Beauty Sync tracker workbook (column B). Idempotent:
 * a category is matched by name; nothing is ever deleted or deactivated.
 */
class MasterImportProductCategories extends Command
{
    protected $signature = 'master:import-product-categories
        {file=docs/Beautysycn_issue_tracke.xlsx : Workbook with a "Product" sheet}
        {--sheet=Product}
        {--dry-run : Show what would be added; write nothing}';

    protected $description = 'Import product categories (Make up, Skin Care, ...) from the Product sheet';

    public function handle(): int
    {
        $path = collect([(string) $this->argument('file'), base_path((string) $this->argument('file')), base_path('../'.$this->argument('file'))])
            ->first(fn (string $p) => is_file($p));
        if ($path === null) {
            $this->error('File not found: '.$this->argument('file'));

            return self::FAILURE;
        }

        $sheet = IOFactory::load($path)->getSheetByName((string) $this->option('sheet'));
        if ($sheet === null) {
            $this->error('Sheet not found: '.$this->option('sheet'));

            return self::FAILURE;
        }

        $names = collect(array_slice($sheet->toArray(null, true, false, false), 1))
            ->map(fn (array $r) => mb_substr(trim((string) ($r[1] ?? '')), 0, 100))
            ->filter()->unique()->values();

        $dry = (bool) $this->option('dry-run');
        $added = 0;
        foreach ($names as $i => $name) {
            if (MasterOption::query()->where('type', 'product_category')->where('name', $name)->exists()) {
                continue;
            }
            $added++;
            if (! $dry) {
                MasterOption::query()->create(['type' => 'product_category', 'name' => $name, 'sort_order' => $i + 1, 'is_active' => 1]);
            }
        }

        $this->info(sprintf('%d categories in the sheet, %d %s.', $names->count(), $added, $dry ? 'would be added (dry run)' : 'added'));

        return self::SUCCESS;
    }
}
