<?php

namespace App\Console\Commands;

use App\Actions\Validation\ImportInSheetAssessments;
use App\Models\User;
use App\Services\Validation\InSheetAnalyzer;
use Illuminate\Console\Command;

class ValidationImportInSheet extends Command
{
    protected $signature = 'validation:import-in-sheet
        {file? : DB Validation.xlsx (not needed for --rollback)}
        {--sheet=IN}
        {--dry-run : Analyse only; nothing is written to the database}
        {--apply : Create the Assessments (and their Cases)}
        {--user= : E-mail of the user recorded as creator (required with --apply)}
        {--include-no-trial : Also import rows the sheet marks "tidak perlu trial" (skipped by default)}
        {--rollback : Remove what an earlier --apply created (found by the [IN-sheet r..] note marker)}
        {--report= : Write the per-row analysis to this CSV file}';

    protected $description = 'Import the IN sheet (NPD tracker) as Validation Assessments: dry-run, apply, or rollback';

    public function handle(InSheetAnalyzer $analyzer, ImportInSheetAssessments $import): int
    {
        if ($this->option('rollback')) {
            $result = $import->rollback();
            $this->table(array_keys($result), [array_values($result)]);
            $this->info('Rollback done.');

            return self::SUCCESS;
        }

        if (! $this->option('dry-run') && ! $this->option('apply')) {
            $this->error('Choose --dry-run, --apply or --rollback.');

            return self::FAILURE;
        }

        $user = null;
        if ($this->option('apply')) {
            $user = User::query()->where('email', (string) $this->option('user'))->whereNull('deleted_at')->first();
            if ($user === null) {
                $this->error('--apply needs --user=<e-mail of an existing active user>.');

                return self::FAILURE;
            }
        }

        $file = (string) $this->argument('file');
        if (! is_file($file)) {
            $this->error("File not found: {$file}");

            return self::FAILURE;
        }

        $result = $analyzer->analyze($file, (string) $this->option('sheet'));
        $this->table(['metric', 'count'], collect($result['summary'])->map(fn ($v, $k) => [$k, $v])->values()->all());

        $stats = $import($result['rows'], $user, (bool) $this->option('include-no-trial'), (bool) $this->option('apply'));
        $this->table(['import', 'count'], collect($stats)->map(fn ($v, $k) => [$k, $v])->values()->all());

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

        $this->info($this->option('apply') ? 'Import done.' : 'Dry run: nothing was written.');

        return self::SUCCESS;
    }
}
