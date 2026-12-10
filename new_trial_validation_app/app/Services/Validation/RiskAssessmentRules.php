<?php

namespace App\Services\Validation;

use App\Models\RiskAssessment;
use App\Models\RiskAssessmentDept;
use App\Models\User;

/**
 * Who fills which Risk Assessment card, which fields each card has, and the
 * "Meeting by Exception" agenda state. Pure rules, no writes.
 */
final class RiskAssessmentRules
{
    public const DEPTS = ['prni', 'rni_formulator', 'rni_ct', 'pie'];

    public const LEVELS = ['Low', 'Medium', 'High'];

    public const CT_CONCLUSIONS = ['COMPATIBLE', 'COMPATIBLE WITH NOTE', 'NOT COMPATIBLE'];

    public const TOOLING_RESULTS = ['NEED INVEST', 'NO NEED INVEST'];

    /** Department-specific keys kept in `details`. */
    public const DETAIL_KEYS = [
        'prni' => ['material_source', 'material_source_note'],
        'rni_formulator' => ['spec_sg', 'spec_viscosity', 'bulk_handling'],
        'rni_ct' => ['ct_conclusion', 'ct_summary', 'ct_report_ref'],
        'pie' => ['tooling_result', 'tooling_note'],
    ];

    /** Notification target department per card. */
    public const NOTIFY_DEPARTMENT = ['prni' => 'PRNI', 'rni_formulator' => 'RNI', 'rni_ct' => 'RNI', 'pie' => 'PI'];

    /**
     * Phase 8: the PIE card's tooling result comes from the linked Check Tooling
     * instead of a question. Any linked tooling that needs investment wins; when
     * every linked tooling answered NO the result is NO NEED INVEST; a tooling
     * that has not reached the PIE check yet leaves it pending (null).
     *
     * @param  iterable<array{need_invest?: string|null}>  $toolings
     */
    public static function toolingOutcome(iterable $toolings): ?string
    {
        $values = [];
        foreach ($toolings as $t) {
            $values[] = strtoupper(trim((string) ($t['need_invest'] ?? '')));
        }
        if ($values === []) {
            return null;
        }
        if (in_array('YES', $values, true)) {
            return 'NEED INVEST';
        }

        return count(array_filter($values, fn ($v) => $v === 'NO')) === count($values) ? 'NO NEED INVEST' : null;
    }

    /**
     * First non-empty Need invest note among the linked Check Tooling requests.
     *
     * @param  iterable<array{need_invest_note?: string|null}>  $toolings
     */
    public static function toolingNote(iterable $toolings): ?string
    {
        foreach ($toolings as $t) {
            $note = trim((string) ($t['need_invest_note'] ?? ''));
            if ($note !== '') {
                return $note;
            }
        }

        return null;
    }

    public const CHANGE_TYPES = ['formula', 'pm', 'tooling'];

    /**
     * Cards sent back for review per change type. A formula or PM change also
     * means the Compatibility Test must be repeated (CT runs on the actual
     * formula and PM), so the CT card is always included except for tooling.
     */
    public const CHANGE_IMPACT = [
        'formula' => ['rni_formulator', 'rni_ct'],
        'pm' => ['prni', 'rni_ct'],
        'tooling' => ['pie'],
    ];

    /** Department that owns each change type (PIE and Admin may record any). */
    public static function canRecordChange(User $user, string $type): bool
    {
        if (ValidationRoles::isPie($user)) {
            return true;
        }

        return match ($type) {
            'formula' => ValidationRoles::isRni($user),
            'pm' => ValidationRoles::isPrni($user),
            default => false,
        };
    }

    public static function canRecordAnyChange(User $user): bool
    {
        foreach (self::CHANGE_TYPES as $type) {
            if (self::canRecordChange($user, $type)) {
                return true;
            }
        }

        return false;
    }

    public static function canFill(User $user, string $dept): bool
    {
        return match ($dept) {
            'prni' => ValidationRoles::isPrni($user),
            'rni_formulator', 'rni_ct' => ValidationRoles::isRni($user),
            'pie' => ValidationRoles::isPie($user),
            default => false,
        };
    }

    /** PIE (and Admin) confirm the final conclusion. */
    public static function canConfirm(User $user): bool
    {
        return ValidationRoles::isPie($user);
    }

    /** @param  iterable<int, string|null>  $risks */
    public static function highest(iterable $risks): ?string
    {
        $best = null;
        foreach ($risks as $risk) {
            $rank = array_search($risk, self::LEVELS, true);
            if ($rank !== false && ($best === null || $rank > array_search($best, self::LEVELS, true))) {
                $best = $risk;
            }
        }

        return $best;
    }

    /**
     * Agenda state: `incomplete` (cards still open), `waiting_ct` (CT not
     * closed: not on the meeting agenda, comes back next meeting), `meeting`
     * (High risk, CT not compatible or opinions differ) or `direct` (all closed,
     * same level, not High: confirm in the app, no meeting needed).
     *
     * @param  iterable<RiskAssessmentDept>  $depts
     */
    public static function agendaState(RiskAssessment $ra, iterable $depts): string
    {
        if ($ra->isFinal()) {
            return 'final';
        }

        $by = [];
        foreach ($depts as $d) {
            $by[$d->dept] = $d;
        }

        if (! isset($by['rni_ct']) || ! $by['rni_ct']->isClosed()) {
            return 'waiting_ct';
        }

        $risks = [];
        foreach (self::DEPTS as $dept) {
            if (! isset($by[$dept]) || ! $by[$dept]->isClosed()) {
                return 'incomplete';
            }
            $risks[] = $by[$dept]->risk;
        }

        $ct = $by['rni_ct']->details['ct_conclusion'] ?? null;
        if (count(array_unique($risks)) > 1 || in_array('High', $risks, true) || $ct === 'NOT COMPATIBLE') {
            return 'meeting';
        }

        return 'direct';
    }

    /**
     * Why a Journey is on the meeting agenda: `high` (any card High),
     * `not_compatible` (CT not compatible) and/or `differ` (opinions differ).
     *
     * @param  iterable<RiskAssessmentDept>  $depts
     * @return list<string>
     */
    public static function meetingReasons(iterable $depts): array
    {
        $risks = [];
        $ct = null;
        foreach ($depts as $d) {
            $risks[] = $d->risk;
            if ($d->dept === 'rni_ct') {
                $ct = $d->details['ct_conclusion'] ?? null;
            }
        }

        $reasons = [];
        if (in_array('High', $risks, true)) {
            $reasons[] = 'high';
        }
        if ($ct === 'NOT COMPATIBLE') {
            $reasons[] = 'not_compatible';
        }
        if (count(array_unique($risks)) > 1) {
            $reasons[] = 'differ';
        }

        return $reasons;
    }

    /**
     * What this user still has to do on an open Risk Assessment: the department
     * cards they may fill that are not closed yet, plus `confirm` for PIE once
     * every card is closed (agenda `direct` or `meeting`).
     *
     * @param  iterable<RiskAssessmentDept>  $depts
     * @return list<string>
     */
    public static function waitingFor(User $user, RiskAssessment $ra, iterable $depts): array
    {
        if ($ra->isFinal()) {
            return [];
        }

        $closed = [];
        foreach ($depts as $d) {
            if ($d->isClosed()) {
                $closed[] = $d->dept;
            }
        }

        $waiting = [];
        foreach (self::DEPTS as $dept) {
            if (! in_array($dept, $closed, true) && self::canFill($user, $dept)) {
                $waiting[] = $dept;
            }
        }

        if (self::canConfirm($user) && in_array(self::agendaState($ra, $depts), ['direct', 'meeting'], true)) {
            $waiting[] = 'confirm';
        }

        return $waiting;
    }
}
