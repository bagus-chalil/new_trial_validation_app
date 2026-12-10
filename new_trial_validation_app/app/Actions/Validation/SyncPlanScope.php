<?php

namespace App\Actions\Validation;

use App\Actions\Notifications\CreateNotification;
use App\Models\ActivityLog;
use App\Models\User;
use App\Models\ValidationCase;
use App\Models\ValidationPlan;

/**
 * Product Journey phase 7: keeps the Validation Plan notes in step with the
 * Risk Assessment trial scope once it is confirmed, without overwriting work.
 *
 * - Requested plan whose notes are still the auto-filled scope: refreshed.
 * - Requested plan edited by hand, or a Confirmed plan: never touched; PPIC and
 *   PIE are told the scope changed (once per change).
 * - Cancelled / deleted plans are ignored. No plan is ever created here.
 * Notifications never block the flow (CreateNotification never throws).
 */
class SyncPlanScope
{
    /** @return int number of plans refreshed or flagged */
    public function __invoke(ValidationCase $case, User $user): int
    {
        $draft = RiskAssessmentWorkflow::scopeDraft($case);
        if ($draft === null) {
            return 0;
        }

        $touched = 0;
        $plans = ValidationPlan::query()
            ->where('case_id', $case->id)->whereNull('deleted_at')
            ->whereIn('status', ['Requested', 'Confirmed'])->get();

        foreach ($plans as $plan) {
            $notes = trim((string) $plan->notes);
            $synced = trim((string) $plan->notes_scope);

            if ($draft === $notes || $draft === $synced) {
                continue;
            }

            $auto = $synced !== '' && $synced === $notes;
            if ($auto && $plan->status === 'Requested') {
                $plan->fill(['notes' => $draft, 'notes_scope' => $draft])->save();
                $this->log($user, 'SCOPE_SYNC', $plan, $case);
                $this->notify($case, $plan, 'Validation Plan Scope Updated', ['PPIC']);
            } else {
                $plan->fill(['notes_scope' => $draft])->save();
                $this->log($user, 'SCOPE_CHANGED', $plan, $case);
                $this->notify($case, $plan, 'Validation Plan Scope Changed, Review Notes', ['PPIC', 'PI']);
            }
            $touched++;
        }

        return $touched;
    }

    /** @param  list<string>  $departments */
    private function notify(ValidationCase $case, ValidationPlan $plan, string $title, array $departments): void
    {
        foreach ($departments as $department) {
            app(CreateNotification::class)([
                'department_target' => $department,
                'title' => $title,
                'message' => $case->displayNo().' - '.$plan->product_name.' - '.$plan->week_start->format('Y-m-d'),
                'type' => 'validation_plan',
            ]);
        }
    }

    private function log(User $user, string $action, ValidationPlan $plan, ValidationCase $case): void
    {
        ActivityLog::create([
            'user_id' => $user->id,
            'user_name' => $user->name,
            'user_role' => $user->role,
            'action' => $action,
            'module' => 'VALIDATION_PLAN',
            'record_id' => (string) $plan->id,
            'record_label' => $case->displayNo(),
            'old_data' => null,
            'new_data' => json_encode(['week' => $plan->week_start->toDateString(), 'status' => $plan->status]),
        ]);
    }
}
