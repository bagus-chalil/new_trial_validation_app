<?php

namespace App\Console\Commands;

use App\Models\MdFinishedGood;
use App\Models\ValidationAssessment;
use App\Models\ValidationAssessmentExtra;
use App\Models\ValidationCase;
use App\Services\MasterData\FgProductMirror;
use Illuminate\Console\Command;

/**
 * Assessments saved with an FG that had no legacy `products` mirror row kept
 * product_id empty, so their Journey showed no FG code. This creates the
 * mirror (only when missing, like a real FG pick) and sets product_id on the
 * Assessment and its Case. Dry-run by default; idempotent.
 */
class ValidationBackfillAssessmentProducts extends Command
{
    protected $signature = 'validation:backfill-assessment-products {--apply : Write the changes (default is a dry run)}';

    protected $description = 'Link Assessments saved with an FG but no product row to that FG (dry-run unless --apply).';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $linked = 0;
        $skipped = 0;

        ValidationAssessment::query()->whereNull('deleted_at')->whereNull('product_id')->orderBy('id')->each(function (ValidationAssessment $a) use ($apply, &$linked, &$skipped) {
            $code = trim((string) ValidationAssessmentExtra::query()->where('assessment_id', $a->id)->value('fg_code'));
            $fg = $code === '' ? null : MdFinishedGood::query()->where('fg_code', $code)->where('is_active', true)->whereNull('deleted_at')->first();

            if ($fg === null) {
                $skipped++;

                return;
            }

            $this->line(sprintf('Assessment %d (%s) -> FG %s', $a->id, $a->product_name, $code));
            $linked++;

            if ($apply) {
                $product = FgProductMirror::ensure($fg);
                if ($product === null) {
                    return;
                }
                $a->product_id = $product->id;
                $a->save();
                ValidationCase::query()->whereKey($a->case_id)->whereNull('product_id')->update(['product_id' => $product->id]);
            }
        });

        $this->info(($apply ? 'Linked ' : 'Would link ').$linked.' Assessment(s); '.$skipped.' without a usable FG left alone.');

        return self::SUCCESS;
    }
}
