<?php

namespace App\Console\Commands;

use App\Models\ValidationCase;
use App\Services\Validation\CaseNumbering;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Gives older Cases their formal Product Journey number (PJ-NPD-2612-001).
 * Dry-run by default; --apply writes only the new journey_no column and keeps
 * case_no (the alias) untouched. Idempotent: Cases that have one are skipped.
 */
class ValidationBackfillJourneyNumbers extends Command
{
    protected $signature = 'validation:backfill-journey-numbers {--apply : Write the numbers (default is a dry run)}';

    protected $description = 'Fill journey_no on older Cases (dry-run unless --apply).';

    public function handle(CaseNumbering $numbering): int
    {
        if (! Schema::hasColumn('vd_cases', 'journey_no')) {
            $this->error('vd_cases.journey_no does not exist yet; run the migration first.');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $done = 0;

        ValidationCase::query()->whereNull('journey_no')->orderBy('id')->each(function (ValidationCase $case) use ($numbering, $apply, &$done) {
            $number = $numbering->formatJourney($case->case_type, $case->period, (int) $case->seq);

            $this->line(sprintf('%s -> %s', $case->case_no, $number));

            if ($apply) {
                $case->journey_no = $number;
                $case->save();
            }

            $done++;
        });

        $this->info(($apply ? 'Updated ' : 'Would update ').$done.' Case(s).');

        return self::SUCCESS;
    }
}
