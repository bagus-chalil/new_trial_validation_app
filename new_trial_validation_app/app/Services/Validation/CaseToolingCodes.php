<?php

namespace App\Services\Validation;

use App\Models\Tooling;
use App\Models\ValidationCaseLink;
use Illuminate\Support\Facades\Schema;

/**
 * Check Tooling codes (FR.PRNI.002.00, the npd_no / TLG-* number) of the
 * Case a trial sits under, shown to reviewers on the review screens.
 */
final class CaseToolingCodes
{
    /**
     * @return list<string>
     */
    public static function forTrial(int $trialId): array
    {
        if (! Schema::hasTable('vd_case_links') || ! Schema::hasTable('pm_toolings')) {
            return [];
        }

        $caseIds = ValidationCaseLink::query()->where('kind', 'trial')->where('ref_id', $trialId)->pluck('case_id');
        if ($caseIds->isEmpty()) {
            return [];
        }

        $toolingIds = ValidationCaseLink::query()->whereIn('case_id', $caseIds)->where('kind', 'tooling')->pluck('ref_id');

        return array_values(Tooling::query()->whereNull('deleted_at')->whereIn('id', $toolingIds)
            ->whereNotNull('npd_no')->where('npd_no', '!=', '')
            ->orderBy('npd_no')->pluck('npd_no')->map(fn ($c) => (string) $c)->all());
    }
}
