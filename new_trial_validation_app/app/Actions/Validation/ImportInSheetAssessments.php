<?php

namespace App\Actions\Validation;

use App\Models\ActivityLog;
use App\Models\User;
use App\Models\ValidationAssessment;
use App\Models\ValidationAssessmentExtra;
use App\Models\ValidationAssessmentItem;
use App\Models\ValidationCase;
use App\Models\ValidationCaseLink;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Imports the NPD tracker (sheet `IN` of DB Validation.xlsx) as Validation
 * Assessments, one Case each, through SaveValidationAssessment (so numbering,
 * product derivation and logging are identical to the form). It does NOT go
 * through the form rules, because the sheet cannot satisfy them (no scope, no
 * FG for many rows); decisions taken instead, all visible in the notes:
 *
 *  - only rows the analyzer calls `importable_*` (not Drop, not duplicate, not
 *    already assessed); rows noted "tidak perlu trial" are skipped unless
 *    $includeNoTrial;
 *  - FG only when the name matches exactly one master FG; near matches are
 *    written into the notes as a suggestion, never applied;
 *  - scope stays empty, packaging keeps the sheet's text, blank risk = Medium;
 *  - every note starts with `[IN-sheet r<row>]`, which is also what rollback()
 *    uses to find (and only find) what this import created.
 */
class ImportInSheetAssessments
{
    public const MARKER = '[IN-sheet r';

    public function __construct(private readonly SaveValidationAssessment $save) {}

    /**
     * @param  list<array<string, mixed>>  $rows  InSheetAnalyzer rows
     * @return array<string, int>
     */
    public function __invoke(array $rows, ?User $user, bool $includeNoTrial, bool $apply): array
    {
        $stats = ['to_create' => 0, 'created' => 0, 'with_fg' => 0, 'with_fg_suggestion' => 0, 'skipped_not_importable' => 0, 'skipped_no_trial_needed' => 0, 'failed' => 0];

        foreach ($rows as $row) {
            if (! str_starts_with((string) $row['verdict'], 'importable')) {
                $stats['skipped_not_importable']++;

                continue;
            }
            if (! $includeNoTrial && in_array('no_trial_needed', $row['info'], true)) {
                $stats['skipped_no_trial_needed']++;

                continue;
            }

            $stats['to_create']++;
            if ($row['fg_exact'] !== null) {
                $stats['with_fg']++;
            } elseif ($row['fg_suggested'] !== null) {
                $stats['with_fg_suggestion']++;
            }

            if (! $apply || $user === null) {
                continue;
            }

            try {
                ($this->save)(null, $this->payload($row), $user);
                $stats['created']++;
            } catch (\Throwable $e) {
                $stats['failed']++;
                report($e);
            }
        }

        return $stats;
    }

    /**
     * Removes what an earlier import created (found by the note marker). A Case
     * that gained any other link meanwhile (trial, tooling, ...) is kept and
     * counted as `kept`. Counters are restored from the remaining Cases.
     *
     * @return array{removed: int, kept: int}
     */
    public function rollback(): array
    {
        $removed = 0;
        $kept = 0;

        DB::transaction(function () use (&$removed, &$kept) {
            $periods = [];
            $assessments = ValidationAssessment::query()->where('notes', 'like', self::MARKER.'%')->get();

            foreach ($assessments as $assessment) {
                $case = ValidationCase::query()->find($assessment->case_id);
                $hasLinks = $case !== null && ValidationCaseLink::query()->where('case_id', $case->id)->exists();
                if ($hasLinks) {
                    $kept++;

                    continue;
                }

                ValidationAssessmentItem::query()->where('assessment_id', $assessment->id)->delete();
                ValidationAssessmentExtra::query()->where('assessment_id', $assessment->id)->delete();
                ActivityLog::query()->where('module', 'VALIDATION_ASSESSMENT')->where('record_id', (string) $assessment->id)->delete();
                $assessment->delete();

                if ($case !== null) {
                    foreach (['vd_case_statuses', 'vd_case_classifications'] as $table) {
                        if (Schema::hasTable($table)) {
                            DB::table($table)->where('case_id', $case->id)->delete();
                        }
                    }
                    $periods[$case->case_type.'|'.$case->period] = [$case->case_type, $case->period];
                    $case->delete();
                }
                $removed++;
            }

            foreach ($periods as [$type, $period]) {
                $max = (int) ValidationCase::query()->where('case_type', $type)->where('period', $period)->max('seq');
                DB::table('vd_case_counters')->where('case_type', $type)->where('period', $period)->update(['last_seq' => $max]);
            }
        });

        return ['removed' => $removed, 'kept' => $kept];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function payload(array $row): array
    {
        $notes = [self::MARKER.$row['row'].'] Impor sheet IN (NPD tracker), validation scope tidak ada di sumber.'];
        foreach (['status' => 'Status/target sales', 'source' => 'Sumber', 'qco_link' => 'QCO', 'note' => 'Catatan sheet', 'trial_category' => 'Trial category'] as $key => $label) {
            if (($row[$key] ?? '') !== '' && $row[$key] !== 'N/A') {
                $notes[] = $label.': '.$row[$key];
            }
        }
        // vd_cases / vd_assessments.product_name is 255 characters; keep the full name in the notes.
        $name = (string) $row['product_name'];
        if (mb_strlen($name) > 255) {
            $notes[] = 'Nama lengkap di sheet: '.$name;
        }
        if ($row['fg_exact'] === null && $row['fg_suggested'] !== null) {
            $notes[] = 'Saran FG (kemiripan nama '.$row['fg_score'].', BELUM diterapkan, perlu verifikasi): '.$row['fg_suggested'];
        }
        if (in_array('no_trial_needed', $row['info'], true)) {
            $notes[] = 'Sheet menyebut tidak perlu trial.';
        }

        return [
            'case_type' => 'NPD',
            'product_id' => $row['product_id'],
            'sku_name' => mb_substr((string) $row['product_name'], 0, 255),
            'fg_code' => $row['fg_exact'],
            'receive_date' => $row['receive_date'],
            'client' => $row['client'],
            'sales_date' => $row['sales_date'] ?? null,
            'sales_month' => $row['sales_month'],
            'qty_po' => $row['qty_po'],
            'packaging_type' => $row['packaging_type'],
            'validation_scope' => [],
            'recommended_machine' => '',
            'risk_level' => $row['risk'] ?? 'Medium',
            'notes' => mb_substr(implode("\n", $notes), 0, 1900),
        ];
    }
}
