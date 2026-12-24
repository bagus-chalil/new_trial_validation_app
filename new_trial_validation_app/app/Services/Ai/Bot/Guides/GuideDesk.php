<?php

namespace App\Services\Ai\Bot\Guides;

use App\Models\User;
use App\Services\Ai\Bot\BotConversation;
use App\Services\Ai\Bot\BotMemory;
use App\Services\Ai\Bot\Data\DataQuestionDetector;
use App\Services\Ai\Bot\IntentRecognizer;

/**
 * Decides whether a question is for the manual ("how do I", "what does it mean", "who may") or for the data.
 *
 * @phpstan-type Match array{slugs: list<string>, by_ai: bool, score: float, previous: ?string, near: list<string>}
 */
class GuideDesk
{
    /** Rule intents loose enough that a clearly fitting guide is the better reading of "kenapa ...", "di mana ...". */
    private const LOOSE = [
        IntentRecognizer::INTENT_UNKNOWN, IntentRecognizer::INTENT_HELP, IntentRecognizer::INTENT_SEARCH_TRIALS,
        IntentRecognizer::INTENT_TRIALS_BY_STATUS, IntentRecognizer::INTENT_MY_TRIALS, IntentRecognizer::INTENT_LATEST_TRIALS,
    ];

    /** Asking for a list or a number, never for the manual. */
    private const LISTING = '/(?<![\p{L}\p{N}])(daftar|list|berapa|brp|jumlah|total|semua|tampilkan|show|how many|count|cari|carikan|terbaru|latest)(?![\p{L}\p{N}])|몇|목록|개수/iu';

    /** "Kenapa dia tidak bisa konek?" points back at the topic of the guide before. */
    private const POINTS_BACK = '/(?<![\p{L}\p{N}])(dia|itu|tadi|tersebut|it|that)(?![\p{L}\p{N}])/iu';

    /** Fewer words than this after "who may?" only make sense together with the question before. */
    private const SHORT = 2;

    private const SHORT_POINTING_BACK = 5;

    public function __construct(private readonly GuideFinder $finder, private readonly GuideLibrary $library, private readonly BotMemory $memory) {}

    /**
     * @param  array{guide?: string, guide_question?: string}  $context
     * @return Match|null null = not a question for the manual; empty slugs = it is, but no guide fits
     */
    public function match(User $user, string $question, string $intent, array $context): ?array
    {
        $kind = GuideFinder::kind($question);
        $isHow = $kind === 'how' || $intent === IntentRecognizer::INTENT_HOW_TO;

        $before = $context['guide'] ?? null;
        $previous = $before === null ? null : ($context['guide_question'] ?? null);
        if ($previous !== null && $this->continues($question, $kind)) {
            // The topic is named too: the question before may itself have been a bare "terus?".
            $topic = GuideLibrary::in($this->library->find($before)['title'] ?? [], app()->getLocale(), '');
            $found = $this->finder->find($user, $question, trim("$topic: $previous", ': '));
            if ($found !== null || $kind !== null || BotConversation::isBareDetail($question)) {
                // The guide before stays at hand. "Siapa yang boleh?" is about that very guide, "kalau ...?" may move on.
                $slugs = $kind !== null && ! DataQuestionDetector::isFollowUp($question)
                    ? [$before, ...($found['slugs'] ?? [])]
                    : [...($found['slugs'] ?? []), $before];

                return $this->result(array_slice(array_values(array_unique($slugs)), 0, 3), $found !== null, 0.0, $previous);
            }
        }

        if ($isHow) {
            $learned = $this->memory->recall($question, []);
            if ($learned !== null && $learned['intent'] === IntentRecognizer::INTENT_HOW_TO) {
                return $this->result([(string) $learned['params']['topic']]);
            }

            return $this->pick($user, $question) ?? $this->result([], near: $this->finder->near($question));
        }

        if (! in_array($intent, self::LOOSE, true) || preg_match(self::LISTING, $question) === 1 || DataQuestionDetector::prefersData($question, $intent)) {
            return null;
        }
        $ranked = $this->library->rank($question);
        if ($kind === null) {
            // Without a question word ("ganti password") only nearly the words of the manual count.
            $winner = $intent === IntentRecognizer::INTENT_UNKNOWN ? GuideLibrary::winner($ranked) : null;

            return $winner === null ? null : $this->result([$winner], score: $ranked[$winner]);
        }

        // "Kenapa trial saya tidak bisa diedit" sounds like data; the AI may still find it in the manual.
        return ($ranked === [] ? 0.0 : max($ranked)) >= GuideLibrary::NEAR ? $this->pick($user, $question) : null;
    }

    /** @return Match|null the guide for a question already known to be about using the app */
    public function pick(User $user, string $question): ?array
    {
        $found = $this->finder->find($user, $question);

        return $found === null ? null : $this->result($found['slugs'], $found['by_ai'], $found['score']);
    }

    /** @return Match|null a question nothing could answer, but close to the manual: offer those guides instead of the general examples */
    public function closest(string $question): ?array
    {
        $near = $this->finder->near($question);

        return $near === [] ? null : $this->result([], near: $near);
    }

    /** @return Match|null */
    public function known(?string $slug, float $score = 0.0): ?array
    {
        return $this->library->find($slug) === null ? null : $this->result([(string) $slug], score: $score);
    }

    private function continues(string $question, ?string $kind): bool
    {
        if (preg_match(self::LISTING, $question) === 1) {
            return false;
        }

        $short = preg_match(self::POINTS_BACK, $question) === 1 ? self::SHORT_POINTING_BACK : self::SHORT;

        return DataQuestionDetector::isFollowUp($question) || BotConversation::isBareDetail($question)
            || ($kind !== null && count(GuideLibrary::tokens($question)) <= $short && GuideLibrary::winner($this->library->rank($question)) === null);
    }

    /**
     * @param  list<string>  $slugs
     * @param  list<string>  $near
     * @return Match
     */
    private function result(array $slugs, bool $byAi = false, float $score = 0.0, ?string $previous = null, array $near = []): array
    {
        return ['slugs' => $slugs, 'by_ai' => $byAi, 'score' => $score, 'previous' => $previous, 'near' => $near];
    }
}
