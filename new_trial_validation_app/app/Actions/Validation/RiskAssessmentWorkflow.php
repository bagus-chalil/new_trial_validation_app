<?php

namespace App\Actions\Validation;

use App\Actions\Notifications\CreateNotification;
use App\Models\ActivityLog;
use App\Models\RiskAssessment;
use App\Models\RiskAssessmentChange;
use App\Models\RiskAssessmentDept;
use App\Models\Tooling;
use App\Models\User;
use App\Models\ValidationCase;
use App\Models\ValidationCaseLink;
use App\Services\Validation\RiskAssessmentRules as Rules;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Risk Assessment (QCO Light) of a Journey: start, fill one department card
 * (draft or close with Low/Medium/High), confirm the final conclusion and
 * reopen. Notifications never block the flow (CreateNotification never throws).
 */
class RiskAssessmentWorkflow
{
    public function start(ValidationCase $case, User $user, bool $notify = true): RiskAssessment
    {
        $existing = RiskAssessment::query()->where('case_id', $case->id)->first();
        if ($existing !== null) {
            return $existing;
        }

        $ra = RiskAssessment::create(['case_id' => $case->id, 'status' => 'open', 'created_by' => $user->id]);
        $this->log($user, 'CREATE', $case, null);

        if ($notify) {
            foreach (array_unique(Rules::NOTIFY_DEPARTMENT) as $department) {
                app(CreateNotification::class)([
                    'department_target' => $department,
                    'title' => 'Risk Assessment Requested',
                    'message' => $case->displayNo().' - '.$case->product_name,
                    'type' => 'risk_assessment',
                ]);
            }
        }

        return $ra;
    }

    /**
     * @param  array<string, mixed>  $data  validated input (see RiskAssessmentController)
     */
    public function saveDept(ValidationCase $case, string $dept, array $data, bool $close, User $user): RiskAssessmentDept
    {
        $ra = $this->start($case, $user);

        if ($ra->isFinal()) {
            throw ValidationException::withMessages(['dept' => __('risk.errors.final')]);
        }

        // Phase 8: with a Check Tooling linked, the PIE card is not asked for the result.
        $toolings = $dept === 'pie' ? self::linkedToolings($case) : [];

        if ($close) {
            $this->assertCloseable($dept, $data, $toolings !== []);
        }

        return DB::transaction(function () use ($ra, $case, $dept, $data, $close, $user, $toolings) {
            $details = [];
            foreach (Rules::DETAIL_KEYS[$dept] as $key) {
                $value = isset($data[$key]) ? trim((string) $data[$key]) : '';
                if ($value !== '') {
                    $details[$key] = $value;
                }
            }

            if ($toolings !== []) {
                $outcome = Rules::toolingOutcome($toolings);
                unset($details['tooling_result'], $details['tooling_note']);
                if ($outcome !== null) {
                    $details['tooling_result'] = $outcome;
                }
                $note = Rules::toolingNote($toolings);
                if ($note !== null) {
                    $details['tooling_note'] = $note;
                }
            }

            $card = RiskAssessmentDept::query()->firstOrNew(['risk_assessment_id' => $ra->id, 'dept' => $dept]);
            $same = array_key_exists('same_as_existing', $data) && $data['same_as_existing'] !== null && $data['same_as_existing'] !== ''
                ? filter_var($data['same_as_existing'], FILTER_VALIDATE_BOOLEAN)
                : null;

            $card->fill([
                'same_as_existing' => in_array($dept, ['prni', 'rni_formulator'], true) ? $same : null,
                'existing_sku' => $same === true ? (trim((string) ($data['existing_sku'] ?? '')) ?: null) : null,
                'description' => $same === false ? (trim((string) ($data['description'] ?? '')) ?: null) : null,
                'details' => $details === [] ? null : $details,
                'trial_recommendation' => trim((string) ($data['trial_recommendation'] ?? '')) ?: null,
                'risk' => in_array($data['risk'] ?? null, Rules::LEVELS, true) ? $data['risk'] : null,
                'closed_at' => $close ? Carbon::now() : null,
                'closed_by' => $close ? $user->id : null,
                'updated_by' => $user->id,
            ])->save();

            $this->log($user, $close ? 'CLOSE_'.strtoupper($dept) : 'SAVE_'.strtoupper($dept), $case, $card->risk);

            if ($close && $this->allClosed($ra)) {
                app(CreateNotification::class)([
                    'department_target' => 'PI',
                    'title' => 'Risk Assessment Ready To Confirm',
                    'message' => $case->displayNo().' - '.$case->product_name,
                    'type' => 'risk_assessment',
                ]);
            }

            return $card;
        });
    }

    public function confirm(ValidationCase $case, ?string $risk, ?string $scope, ?string $note, bool $viaMeeting, User $user): RiskAssessment
    {
        $ra = RiskAssessment::query()->where('case_id', $case->id)->firstOrFail();
        $depts = $ra->depts()->get();

        if (! $this->allClosed($ra)) {
            throw ValidationException::withMessages(['risk' => __('risk.errors.not_all_closed')]);
        }

        $risk = in_array($risk, Rules::LEVELS, true) ? $risk : Rules::highest($depts->pluck('risk'));
        $scope = trim((string) $scope);

        if (in_array($risk, ['Medium', 'High'], true) && $scope === '') {
            throw ValidationException::withMessages(['final_trial_scope' => __('risk.errors.scope_required')]);
        }

        $ra->fill([
            'status' => 'final',
            'final_risk' => $risk,
            'final_trial_scope' => $scope !== '' ? $scope : null,
            'final_note' => trim((string) $note) ?: null,
            'confirmed_via' => $viaMeeting ? 'meeting' : 'direct',
            'confirmed_by' => $user->id,
            'confirmed_at' => Carbon::now(),
        ])->save();

        $this->log($user, 'CONFIRM', $case, $risk);

        // Phase 7: open Validation Plans follow the confirmed scope (never overwriting edited notes).
        app(SyncPlanScope::class)($case, $user);

        return $ra;
    }

    /**
     * Meeting mode: PIE adjusts one department's trial recommendation without
     * reopening its card (the risk level and closure stay as the department set them).
     */
    public function adjustRecommendation(ValidationCase $case, string $dept, string $text, User $user): RiskAssessmentDept
    {
        $ra = RiskAssessment::query()->where('case_id', $case->id)->firstOrFail();
        if ($ra->isFinal()) {
            throw ValidationException::withMessages(['dept' => __('risk.errors.final')]);
        }

        $text = trim($text);
        if ($text === '') {
            throw ValidationException::withMessages(['trial_recommendation' => __('risk.errors.recommendation_required')]);
        }

        $card = RiskAssessmentDept::query()
            ->where('risk_assessment_id', $ra->id)->where('dept', $dept)->whereNotNull('closed_at')->firstOrFail();
        $card->fill(['trial_recommendation' => $text, 'updated_by' => $user->id])->save();
        $this->log($user, 'ADJUST_'.strtoupper($dept), $case, $card->risk);

        return $card;
    }

    public function reopen(ValidationCase $case, User $user): void
    {
        $ra = RiskAssessment::query()->where('case_id', $case->id)->firstOrFail();
        $ra->fill(['status' => 'open', 'confirmed_via' => null, 'confirmed_by' => null, 'confirmed_at' => null])->save();
        $this->log($user, 'REOPEN', $case, null);
    }

    /**
     * Phase 4: a formula / PM / tooling change after the assessment was final.
     * Reopens the assessment, sends the impacted department cards back for review
     * (their closed state is cleared, their last answers stay as the starting
     * point) and records who changed what. A formula or PM change puts the CT card
     * back too, so the agenda returns to "waiting for CT".
     */
    public function recordChange(ValidationCase $case, string $type, string $note, User $user): RiskAssessmentChange
    {
        $ra = RiskAssessment::query()->where('case_id', $case->id)->firstOrFail();
        if (! $ra->isFinal()) {
            throw ValidationException::withMessages(['change_type' => __('risk.errors.change_not_final')]);
        }
        if (! in_array($type, Rules::CHANGE_TYPES, true) || ! Rules::canRecordChange($user, $type)) {
            throw ValidationException::withMessages(['change_type' => __('risk.errors.change_forbidden')]);
        }
        $note = trim($note);
        if ($note === '') {
            throw ValidationException::withMessages(['note' => __('risk.errors.change_note_required')]);
        }

        $impacted = Rules::CHANGE_IMPACT[$type];

        $change = DB::transaction(function () use ($ra, $case, $type, $note, $user, $impacted) {
            $change = RiskAssessmentChange::create([
                'risk_assessment_id' => $ra->id,
                'case_id' => $case->id,
                'change_type' => $type,
                'note' => $note,
                'impacted_depts' => $impacted,
                'previous_final_risk' => $ra->final_risk,
                'recorded_by' => $user->id,
                'recorded_at' => Carbon::now(),
            ]);

            RiskAssessmentDept::query()
                ->where('risk_assessment_id', $ra->id)->whereIn('dept', $impacted)
                ->update(['closed_at' => null, 'closed_by' => null]);

            $ra->fill(['status' => 'open', 'confirmed_via' => null, 'confirmed_by' => null, 'confirmed_at' => null])->save();

            return $change;
        });

        $this->log($user, 'CHANGE_'.strtoupper($type), $case, $ra->final_risk);

        foreach (array_unique(array_map(fn ($d) => Rules::NOTIFY_DEPARTMENT[$d], $impacted)) as $department) {
            app(CreateNotification::class)([
                'department_target' => $department,
                'title' => 'Risk Assessment Needs Review',
                'message' => $case->displayNo().' - '.$case->product_name.' ('.$type.')',
                'type' => 'risk_assessment',
            ]);
        }

        return $change;
    }

    /**
     * Department cards that still wait for review because of a recorded change:
     * the card is not closed again since the change was recorded.
     *
     * @param  iterable<RiskAssessmentDept>  $depts
     * @param  iterable<RiskAssessmentChange>  $changes
     * @return list<string>
     */
    public static function pendingReview(iterable $depts, iterable $changes): array
    {
        $closedAt = [];
        foreach ($depts as $d) {
            $closedAt[$d->dept] = $d->closed_at;
        }

        $pending = [];
        foreach ($changes as $c) {
            foreach ($c->impacted_depts as $dept) {
                $closed = $closedAt[$dept] ?? null;
                if ($closed === null || $closed->lt($c->recorded_at)) {
                    $pending[$dept] = true;
                }
            }
        }

        return array_keys($pending);
    }

    /** Trial scope draft for the Validation Plan: the confirmed scope, else the departments' recommendations. */
    public static function scopeDraft(ValidationCase $case): ?string
    {
        $ra = RiskAssessment::query()->where('case_id', $case->id)->first();
        if ($ra === null) {
            return null;
        }
        if (trim((string) $ra->final_trial_scope) !== '') {
            return trim((string) $ra->final_trial_scope);
        }

        $lines = [];
        foreach ($ra->depts()->get() as $d) {
            if (trim((string) $d->trial_recommendation) !== '') {
                $lines[] = strtoupper($d->dept).': '.trim((string) $d->trial_recommendation);
            }
        }

        return $lines === [] ? null : implode("\n", $lines);
    }

    /**
     * Check Tooling requests linked to the Case (id, need_invest, note).
     *
     * @return array<int, array{id: int, need_invest: string, need_invest_note: string|null}>
     */
    public static function linkedToolings(ValidationCase $case): array
    {
        $ids = ValidationCaseLink::query()->where('case_id', $case->id)->where('kind', 'tooling')->pluck('ref_id');
        if ($ids->isEmpty()) {
            return [];
        }

        return Tooling::query()->whereNull('deleted_at')->whereIn('id', $ids)->get(['id', 'need_invest', 'need_invest_note'])
            ->map(fn (Tooling $t) => ['id' => $t->id, 'need_invest' => $t->need_invest, 'need_invest_note' => $t->need_invest_note])
            ->values()->all();
    }

    private function allClosed(RiskAssessment $ra): bool
    {
        $closed = $ra->depts()->whereNotNull('closed_at')->pluck('dept')->all();

        return count(array_intersect(Rules::DEPTS, $closed)) === count(Rules::DEPTS);
    }

    /** @param  array<string, mixed>  $data */
    private function assertCloseable(string $dept, array $data, bool $hasTooling = false): void
    {
        $errors = [];
        if (! in_array($data['risk'] ?? null, Rules::LEVELS, true)) {
            $errors['risk'] = __('risk.errors.risk_required');
        }
        if (trim((string) ($data['trial_recommendation'] ?? '')) === '') {
            $errors['trial_recommendation'] = __('risk.errors.recommendation_required');
        }
        if (in_array($dept, ['prni', 'rni_formulator'], true)) {
            $same = $data['same_as_existing'] ?? null;
            if ($same === null || $same === '') {
                $errors['same_as_existing'] = __('risk.errors.same_required');
            } elseif (filter_var($same, FILTER_VALIDATE_BOOLEAN) && trim((string) ($data['existing_sku'] ?? '')) === '') {
                $errors['existing_sku'] = __('risk.errors.sku_required');
            } elseif (! filter_var($same, FILTER_VALIDATE_BOOLEAN) && trim((string) ($data['description'] ?? '')) === '') {
                $errors['description'] = __('risk.errors.description_required');
            }
        }
        if ($dept === 'rni_ct' && ! in_array($data['ct_conclusion'] ?? null, Rules::CT_CONCLUSIONS, true)) {
            $errors['ct_conclusion'] = __('risk.errors.ct_required');
        }
        if ($dept === 'pie' && ! $hasTooling && ! in_array($data['tooling_result'] ?? null, Rules::TOOLING_RESULTS, true)) {
            $errors['tooling_result'] = __('risk.errors.tooling_required');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function log(User $user, string $action, ValidationCase $case, ?string $detail): void
    {
        ActivityLog::create([
            'user_id' => $user->id,
            'user_name' => $user->name,
            'user_role' => $user->role,
            'action' => $action,
            'module' => 'RISK_ASSESSMENT',
            'record_id' => (string) $case->id,
            'record_label' => $case->displayNo(),
            'old_data' => null,
            'new_data' => json_encode(['detail' => $detail]),
        ]);
    }
}
