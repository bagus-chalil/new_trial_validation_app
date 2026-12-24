<?php

namespace App\Services\Ai\Bot;

use App\Models\AiBotInteraction;
use App\Models\User;
use App\Services\Ai\Anonymizer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Writes one row per question so unanswered/downvoted questions can drive the
 * next round of intents. The user is stored as a pseudonym; the question text
 * itself is kept as typed (free text is not scrubbed, same caveat as the AI
 * export), which is why the table is pruned and admin-only.
 */
class BotInteractionLogger
{
    /** @param  array<string, mixed>|null  $plan  params behind the answer (for the nightly learner) */
    public function record(User $user, string $question, ?string $intent, ?string $answerSummary, string $locale, ?int $fromId = null, ?string $routedIntent = null, ?array $plan = null): AiBotInteraction
    {
        $userRef = Anonymizer::make()->person($user->email);
        $question = Str::limit(trim($question), 500, '');

        // Duplicate guard: a double-click / retry of the same question within
        // 10 seconds is one interaction, not two (keeps the backlog honest).
        $recent = AiBotInteraction::query()
            ->where('user_ref', $userRef)
            ->where('question', $question)
            ->where('created_at', '>=', Carbon::now()->subSeconds(10))
            ->latest('id')
            ->first();
        if ($recent !== null) {
            return $recent;
        }

        $row = [
            'from_id' => $this->validSource($userRef, $fromId),
            'user_ref' => $userRef,
            'locale' => in_array($locale, ['id', 'en', 'ko'], true) ? $locale : 'id',
            'question' => $question,
            'intent' => $intent,
            'matched' => $intent !== null,
            'routed_intent' => $routedIntent,
            'answer_summary' => $answerSummary === null ? null : Str::limit($answerSummary, 500, ''),
        ];
        if ($plan !== null && $this->storesPlans()) {
            $row['plan'] = $plan;
        }

        return AiBotInteraction::create($row);
    }

    /** False until the additive `plan` column exists, so the bot keeps answering in between. */
    private function storesPlans(): bool
    {
        return Schema::hasColumn('ai_bot_interactions', 'plan');
    }

    /**
     * A "did you mean" click only counts when it points at the asker's own
     * unanswered question; anything else is dropped rather than trusted.
     */
    private function validSource(string $userRef, ?int $fromId): ?int
    {
        if ($fromId === null) {
            return null;
        }

        $source = AiBotInteraction::query()->find($fromId);

        return $source !== null && $source->user_ref === $userRef && ! $source->matched ? $source->id : null;
    }

    /** Whether this interaction row was asked by the given user. */
    public function owns(User $user, AiBotInteraction $interaction): bool
    {
        return $interaction->user_ref === Anonymizer::make()->person($user->email);
    }

    /** Thumbs up (1) / down (-1) — only the person who asked may rate their own row. */
    public function rate(User $user, AiBotInteraction $interaction, int $feedback): bool
    {
        if ($interaction->user_ref !== Anonymizer::make()->person($user->email) || ! in_array($feedback, [1, -1], true)) {
            return false;
        }

        $interaction->feedback = $feedback;
        $interaction->feedback_at = Carbon::now();
        $interaction->save();

        return true;
    }
}
