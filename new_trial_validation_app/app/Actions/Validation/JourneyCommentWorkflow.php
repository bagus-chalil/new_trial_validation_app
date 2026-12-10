<?php

namespace App\Actions\Validation;

use App\Actions\Notifications\CreateNotification;
use App\Models\ActivityLog;
use App\Models\JourneyComment;
use App\Models\RiskAssessment;
use App\Models\RiskAssessmentChange;
use App\Models\User;
use App\Models\ValidationCase;
use App\Services\Validation\ValidationRoles;

/**
 * Product Journey phase 5: cross-department comments, merged with the recorded
 * Risk Assessment changes into one thread. A comment may be tied to one of the
 * six strip stages and may mention departments, which get a notification.
 * Notifications never block the flow (CreateNotification never throws).
 */
class JourneyCommentWorkflow
{
    public const DEPTS = ['PRNI', 'RNI', 'PIE', 'QA', 'PPIC'];

    /** Notification department codes per mentioned department. */
    public const NOTIFY = ['PRNI' => ['PRNI'], 'RNI' => ['RNI'], 'PIE' => ['PI'], 'QA' => ['QA', 'QAC'], 'PPIC' => ['PPIC']];

    /** Viewers read only. */
    public static function canComment(User $user): bool
    {
        return ! $user->isViewer();
    }

    public static function authorDept(User $user): ?string
    {
        return match (true) {
            ValidationRoles::isPrni($user) && ! $user->isAdmin() => 'PRNI',
            ValidationRoles::isRni($user) && ! $user->isAdmin() => 'RNI',
            ValidationRoles::isPie($user) && ! $user->isAdmin() => 'PIE',
            ValidationRoles::isQa($user) && ! $user->isAdmin() => 'QA',
            ValidationRoles::isPpic($user) && ! $user->isAdmin() => 'PPIC',
            default => null,
        };
    }

    /** @param  list<string>  $mentions */
    public function add(ValidationCase $case, User $user, string $body, ?int $stage, array $mentions): JourneyComment
    {
        $mentions = array_values(array_intersect(self::DEPTS, $mentions));

        $comment = JourneyComment::create([
            'case_id' => $case->id,
            'user_id' => $user->id,
            'author_dept' => self::authorDept($user),
            'stage' => $stage,
            'body' => trim($body),
            'mentioned_depts' => $mentions === [] ? null : $mentions,
        ]);

        ActivityLog::create([
            'user_id' => $user->id,
            'user_name' => $user->name,
            'user_role' => $user->role,
            'action' => 'COMMENT',
            'module' => 'JOURNEY',
            'record_id' => (string) $case->id,
            'record_label' => $case->displayNo(),
            'old_data' => null,
            'new_data' => json_encode(['stage' => $stage, 'mentions' => $mentions]),
        ]);

        foreach ($mentions as $dept) {
            foreach (self::NOTIFY[$dept] as $code) {
                app(CreateNotification::class)([
                    'department_target' => $code,
                    'title' => 'Journey Comment',
                    'message' => $case->displayNo().' - '.$case->product_name.': '.mb_strimwidth(trim($body), 0, 120, '…'),
                    'type' => 'journey_comment',
                ]);
            }
        }

        return $comment;
    }

    /**
     * Thread entries newest first: comments plus recorded Risk Assessment changes.
     *
     * @return list<array<string, mixed>>
     */
    public function thread(ValidationCase $case): array
    {
        $comments = JourneyComment::query()->where('case_id', $case->id)->orderByDesc('id')->limit(100)->get();
        $ra = RiskAssessment::query()->where('case_id', $case->id)->first();
        $changes = $ra === null ? collect() : RiskAssessmentChange::query()->where('risk_assessment_id', $ra->id)->get();

        $names = User::query()
            ->whereIn('id', $comments->pluck('user_id')->merge($changes->pluck('recorded_by'))->filter()->unique())
            ->pluck('name', 'id');

        $entries = [];
        foreach ($comments as $c) {
            $entries[] = [
                'key' => 'c'.$c->id,
                'kind' => 'comment',
                'at' => $c->created_at->toDateTimeString(),
                'by' => $c->user_id === null ? null : ($names[$c->user_id] ?? null),
                'dept' => $c->author_dept,
                'stage' => $c->stage,
                'body' => $c->body,
                'mentions' => $c->mentioned_depts ?? [],
                'change_type' => null,
            ];
        }
        foreach ($changes as $ch) {
            $entries[] = [
                'key' => 'x'.$ch->id,
                'kind' => 'change',
                'at' => $ch->recorded_at->toDateTimeString(),
                'by' => $ch->recorded_by === null ? null : ($names[$ch->recorded_by] ?? null),
                'dept' => null,
                'stage' => 1,
                'body' => $ch->note,
                'mentions' => [],
                'change_type' => $ch->change_type,
            ];
        }

        usort($entries, fn ($a, $b) => strcmp($b['at'], $a['at']));

        return array_slice($entries, 0, 100);
    }
}
