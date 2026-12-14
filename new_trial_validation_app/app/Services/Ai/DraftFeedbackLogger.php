<?php

namespace App\Services\Ai;

use App\Models\AiDraftFeedback;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Keeps every AI draft that was shown, and the thumbs up/down + short correction a person gives it.
 * The same facts + locale + text within one day reuse one row (cached drafts are not new drafts).
 */
class DraftFeedbackLogger
{
    /**
     * @param  list<string>  $facts
     */
    public function recordDraft(User $user, string $kind, ?string $subjectType, ?int $subjectId, string $locale, array $facts, string $text): AiDraftFeedback
    {
        $hash = sha1($locale."\n".implode("\n", $facts));

        $existing = AiDraftFeedback::query()
            ->where('kind', $kind)
            ->where('facts_hash', $hash)
            ->where('draft_text', $text)
            ->where('created_at', '>=', now()->subDay())
            ->latest('id')
            ->first();
        if ($existing !== null) {
            return $existing;
        }

        return AiDraftFeedback::create([
            'kind' => $kind,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'locale' => in_array($locale, ['id', 'en', 'ko'], true) ? $locale : 'id',
            'facts_hash' => $hash,
            'facts' => array_values($facts),
            'draft_text' => $text,
            'user_ref' => Anonymizer::make()->person($user->email),
        ]);
    }

    public function rate(AiDraftFeedback $draft, User $user, int $rating, ?string $correction): AiDraftFeedback
    {
        $correction = $correction === null ? null : trim($correction);

        $draft->rating = $rating;
        $draft->correction = $correction === '' || $correction === null ? null : Str::limit($correction, 1000, '');
        $draft->rated_by_ref = Anonymizer::make()->person($user->email);
        $draft->rater_role = $user->role;
        $draft->rater_department = $user->department;
        $draft->rated_at = now();
        $draft->save();

        return $draft;
    }
}
