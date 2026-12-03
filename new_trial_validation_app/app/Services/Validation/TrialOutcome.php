<?php

namespace App\Services\Validation;

use App\Models\Trial;

/**
 * "One trial" and its two result axes (TRIAL_VALIDATION_V2_PLAN.md section 3,
 * decisions D4 and D15, revised 2026-12-01).
 *
 * A trial counts as an attempt once it has been submitted for review: not a
 * Draft and not soft-deleted. Rejected attempts count too, they were really
 * performed.
 *
 * Axis 1, report status (from the approver, never derived from results):
 * in_review, awaiting_approval, done, revision_required, reject.
 *
 * Axis 2, trial result (derived, never stored), only for an Approved trial:
 * - Pass: no internal NOT OK parameter.
 * - Pass with Client Approval: internal NOT OK and the client said OK (STD,
 *   approval or statement letter attached). Counts as Pass on the Dashboard
 *   and is listed for "improve next batch".
 * - Waiting Client: internal NOT OK and the client has not answered yet.
 * - Fail: internal NOT OK and the client said NOT OK.
 * A Rejected or Need Revision trial has no result: Reject stays Reject.
 */
class TrialOutcome
{
    public const PASS = 'Pass';

    public const PASS_CLIENT = 'Pass with Client Approval';

    public const WAITING_CLIENT = 'Waiting Client';

    public const FAIL = 'Fail';

    public const PENDING = 'Pending';

    public const CLIENT_OK = 'OK';

    public const CLIENT_NOT_OK = 'NOT OK';

    public static function isAttempt(Trial $trial): bool
    {
        return $trial->deleted_at === null && $trial->progress_status !== 'Draft';
    }

    /** Axis 1: what the approver chain says about the report. */
    public static function reportStatus(Trial $trial): string
    {
        if ($trial->progress_status === 'Rejected' || $trial->final_decision === 'Rejected') {
            return 'reject';
        }

        return match ($trial->progress_status) {
            'Approved' => 'done',
            'Need Revision' => 'revision_required',
            'Ready for Approval' => 'awaiting_approval',
            'In Review' => 'in_review',
            default => 'draft',
        };
    }

    /**
     * Axis 2: the trial result.
     *
     * @param  string|null  $clientDecision  `OK`, `NOT OK` or null (not answered)
     */
    public static function result(Trial $trial, bool $hasNotOk, ?string $clientDecision): string
    {
        if (self::reportStatus($trial) !== 'done') {
            return self::PENDING;
        }

        if (! $hasNotOk) {
            return self::PASS;
        }

        return match ($clientDecision) {
            self::CLIENT_OK => self::PASS_CLIENT,
            self::CLIENT_NOT_OK => self::FAIL,
            default => self::WAITING_CLIENT,
        };
    }

    /** The Dashboard counts "Pass with Client Approval" as a Pass. */
    public static function countsAsPass(string $result): bool
    {
        return $result === self::PASS || $result === self::PASS_CLIENT;
    }
}
