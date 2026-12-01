<?php

namespace App\Actions\Trials;

use App\Models\Trial;
use App\Models\TrialLineConfigurationReport;
use App\Support\ValidationCaseType;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Tahap 8b: when an NPD trial report is submitted for review, an empty draft
 * Line Configuration Report is planted for it ("Report on progress"), so PROD
 * sees it in the Line Configuration list without opening the trial report.
 * Never breaks the trial flow and never touches an existing report.
 */
class EnsureLineConfigurationDraft
{
    public function __invoke(Trial $trial): ?TrialLineConfigurationReport
    {
        try {
            if (! Schema::hasTable('trial_line_configuration_reports') || ! Schema::hasTable('vd_case_links')) {
                return null;
            }

            $isNpd = DB::table('vd_case_links as l')
                ->join('vd_cases as c', 'c.id', '=', 'l.case_id')
                ->where('l.kind', 'trial')->where('l.ref_id', $trial->id)
                ->where('c.case_type', ValidationCaseType::NPD)
                ->exists();
            if (! $isNpd) {
                return null;
            }

            if (TrialLineConfigurationReport::where('trial_id', $trial->id)->exists()) {
                return null;
            }

            return TrialLineConfigurationReport::create([
                'trial_id' => $trial->id,
                'version' => 1,
                'report_date' => Carbon::today(),
                'validation_name' => mb_substr((string) $trial->product_name, 0, 150),
            ]);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }
}
