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

    /**
     * Check Tooling forms (id + npd_no) per trial, for several trials at
     * once (My Work cards link each trial to its Check Tooling form).
     * Trials without a Case or without a linked tooling are left out.
     *
     * @param  list<int>  $trialIds
     * @return array<int, list<array{id: int, npd_no: string}>>
     */
    public static function linksForTrials(array $trialIds): array
    {
        if ($trialIds === [] || ! Schema::hasTable('vd_case_links') || ! Schema::hasTable('pm_toolings')) {
            return [];
        }

        $trialCases = ValidationCaseLink::query()->where('kind', 'trial')->whereIn('ref_id', $trialIds)
            ->get(['case_id', 'ref_id']);
        if ($trialCases->isEmpty()) {
            return [];
        }

        $caseToolings = ValidationCaseLink::query()->whereIn('case_id', $trialCases->pluck('case_id')->unique())
            ->where('kind', 'tooling')->get(['case_id', 'ref_id']);
        if ($caseToolings->isEmpty()) {
            return [];
        }

        $toolings = Tooling::query()->whereNull('deleted_at')->whereIn('id', $caseToolings->pluck('ref_id')->unique())
            ->get(['id', 'npd_no'])->keyBy('id');

        $result = [];
        foreach ($trialCases as $tc) {
            foreach ($caseToolings->where('case_id', $tc->case_id) as $ct) {
                $tooling = $toolings->get($ct->ref_id);
                if ($tooling === null) {
                    continue;
                }
                $result[(int) $tc->ref_id][(int) $tooling->id] = ['id' => (int) $tooling->id, 'npd_no' => (string) ($tooling->npd_no ?? '')];
            }
        }

        return array_map(fn (array $rows) => array_values($rows), $result);
    }
}
