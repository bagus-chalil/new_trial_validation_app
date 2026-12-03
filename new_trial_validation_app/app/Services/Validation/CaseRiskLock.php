<?php

namespace App\Services\Validation;

use App\Models\Trial;
use App\Models\ValidationCaseLink;

/**
 * Risk is set by PIE/Admin from the validation meeting and may not change once
 * the first trial of the Case has been submitted (D9 revised 2026-12-01).
 */
final class CaseRiskLock
{
    public static function isLocked(int $caseId): bool
    {
        $ids = ValidationCaseLink::query()->where('case_id', $caseId)->where('kind', 'trial')->pluck('ref_id')->filter()->all();

        if ($ids === []) {
            return false;
        }

        return Trial::query()
            ->whereNull('deleted_at')
            ->whereIn('id', $ids)
            ->where('progress_status', '!=', 'Draft')
            ->exists();
    }
}
