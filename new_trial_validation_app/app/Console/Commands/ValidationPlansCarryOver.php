<?php

namespace App\Console\Commands;

use App\Actions\Validation\CarryOverValidationPlans;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class ValidationPlansCarryOver extends Command
{
    protected $signature = 'validation:plans-carry-over {--dry-run : Only count, write nothing}';

    protected $description = 'Carry weekly Validation Plans that were not executed over to the current week';

    public function handle(CarryOverValidationPlans $carry): int
    {
        if (! Schema::hasColumn('vd_validation_plans', 'carried_over_at')) {
            $this->warn('Carry-over columns do not exist yet; run the migration first.');

            return self::SUCCESS;
        }

        $n = $carry(null, (bool) $this->option('dry-run'));
        $this->info(($this->option('dry-run') ? 'Would carry over ' : 'Carried over ').$n.' plan(s).');

        return self::SUCCESS;
    }
}
