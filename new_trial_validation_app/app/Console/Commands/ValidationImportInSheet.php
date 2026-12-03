<?php

namespace App\Console\Commands;

use App\Services\Validation\InSheetAnalyzer;
use Illuminate\Console\Command;

class ValidationImportInSheet extends Command
{
    protected $signature = 'validation:import-in-sheet {file : DB Validation.xlsx} {--sheet=IN} {--dry-run : Required. Analyse only; nothing is written to the database} {--report= : Write the per-row result to this CSV file}';

    protected $description = 'Dry-run analysis of the IN sheet (NPD tracker) against the central FG master; the real import is not built yet';

    public function handle(InSheetAnalyzer $analyzer): int
    {
        if (! $this->option('dry-run')) {
            $this->error('Only --dry-run exists for now: the real import needs the owner\'s approval of the verdict rules first.');

            return self::FAILURE;
        }

        $file = (string) $this->argument('file');
        if (! is_file($file)) {
            $this->error("File not found: {$file}");

            return self::FAILURE;
        }

        $result = $analyzer->analyze($file, (string) $this->option('sheet'));
        $this->table(['metric', 'count'], collect($result['summary'])->map(fn ($v, $k) => [$k, $v])->values()->all());

        if ($this->option('report')) {
            $handle = fopen((string) $this->option('report'), 'w');
            if ($handle === false) {
                $this->error('Cannot write the report file.');

                return self::FAILURE;
            }

            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['row', 'client', 'product_name', 'status', 'sales_month', 'risk', 'packaging_type', 'qty_po', 'receive_date', 'fg_exact', 'fg_suggested', 'fg_score', 'product_id', 'verdict', 'blocking', 'info']);
            foreach ($result['rows'] as $r) {
                fputcsv($handle, [$r['row'], $r['client'], $r['product_name'], $r['status'], $r['sales_month'], $r['risk'], $r['packaging_type'], $r['qty_po'], $r['receive_date'], $r['fg_exact'], $r['fg_suggested'], $r['fg_score'], $r['product_id'], $r['verdict'], implode('|', $r['blocking']), implode('|', $r['info'])]);
            }
            fclose($handle);
            $this->info('Report written to '.$this->option('report'));
        }

        $this->info('Dry run: nothing was written.');

        return self::SUCCESS;
    }
}
