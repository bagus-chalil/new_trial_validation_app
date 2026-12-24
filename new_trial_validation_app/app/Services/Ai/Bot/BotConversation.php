<?php

namespace App\Services\Ai\Bot;

/**
 * Light conversation memory. The chat widget remembers the last trial / FG it showed (client side, never in
 * the database) and sends it back as `context`; a follow-up like "kenapa itu NOT OK?" then gets that code
 * appended to the question text, so the normal rules and tools handle it. The code is re-validated here and
 * every tool still applies the asking user's own visibility, so context can never widen what a user sees.
 */
class BotConversation
{
    private const TRIAL_CODE = '/^TRIAL-\d{8}-\d{6}(?:-[A-Z0-9]+)?$/';

    private const FG_CODE = '/^\d{6,12}$/';

    /** Demonstratives that point back at "the thing we just talked about" (id / en / ko). */
    private const REFERENCE = '/(?<![\p{L}\p{N}])(itu|tadi|tersebut|trial\s+ini|that|those|it|this\s+trial|the\s+same|그|해당|이\s*트라이얼)(?![\p{L}\p{N}])/iu';

    /** Asks for the items behind an answer instead of the numbers (id / en / ko). */
    private const DETAIL = '/(?<![\p{L}\p{N}])(det[ae]?il(?:nya|s)?|rinci(?:an)?(?:nya)?|(?:apa|mana)\s*(?:aja|saja)|sebut(?:kan|in)|(?:daftar|list)nya|which\s+ones|list\s+them|show\s+them)(?![\p{L}\p{N}])|상세|자세히|목록/iu';

    /** Words that add no subject of their own next to DETAIL ("coba lihat detailnya dong"). */
    private const DETAIL_FILLER = '/(?<![\p{L}\p{N}])(apa|aja|saja|yang|yg|mana|itu|tadi|tersebut|dong|donk|ya|coba|tolong|minta|lihat|liat|tampilkan|kasih|tau|tahu|semua|semuanya|lebih|lengkap|lengkapnya|trial|trialnya|tugasnya|pekerjaannya|kerjaannya|please|show|give|me|the|more|what|are|is|of|them|those|it|can|i|see)(?![\p{L}\p{N}])|보여\s*줘|보여\s*주세요|알려\s*줘|알려\s*주세요|내용|좀/iu';

    /** Answers that only count, and can be opened up by a bare "detailnya?". */
    private const LISTS = [IntentRecognizer::INTENT_MY_QUEUE];

    private const FG_WORDS = '/(fg|kesiapan|readiness|ready|준비)/iu';

    /**
     * @param  array<mixed>  $context
     * @return array{trial_code?: string, fg_code?: string, data_question?: string, guide?: string, guide_question?: string, list?: string}
     */
    public static function cleanContext(array $context): array
    {
        $clean = [];
        $trial = is_string($context['trial_code'] ?? null) ? strtoupper(trim($context['trial_code'])) : '';
        $fg = is_string($context['fg_code'] ?? null) ? trim($context['fg_code']) : '';
        if (preg_match(self::TRIAL_CODE, $trial) === 1) {
            $clean['trial_code'] = $trial;
        }
        if (preg_match(self::FG_CODE, $fg) === 1) {
            $clean['fg_code'] = $fg;
        }

        $data = is_string($context['data_question'] ?? null) ? trim($context['data_question']) : '';
        if ($data !== '') {
            $clean['data_question'] = mb_substr($data, 0, 250);
        }

        $guide = $context['guide'] ?? null;
        $asked = is_string($context['guide_question'] ?? null) ? trim($context['guide_question']) : '';
        if (is_string($guide) && preg_match('/^[a-z_]{2,60}$/', $guide) === 1 && $asked !== '') {
            $clean['guide'] = $guide;
            $clean['guide_question'] = mb_substr($asked, 0, 250);
        }

        if (in_array($context['list'] ?? null, self::LISTS, true)) {
            $clean['list'] = $context['list'];
        }

        return $clean;
    }

    /** "Apa saja pekerjaan saya", "detail tugas saya": the items are wanted, not only how many there are. */
    public static function asksDetail(string $question): bool
    {
        return preg_match(self::DETAIL, $question) === 1;
    }

    /**
     * The counting answer a bare "apa aja detailnya?" is about, or null when the question names a subject of
     * its own ("detail customer X") or the last answer had nothing to open up.
     *
     * @param  array{trial_code?: string, fg_code?: string, data_question?: string, guide?: string, guide_question?: string, list?: string}  $context  output of cleanContext()
     */
    public static function detailOf(string $question, array $context): ?string
    {
        return isset($context['list']) && self::isBareDetail($question) ? $context['list'] : null;
    }

    /** "Apa aja detailnya dong?": asks for details without saying of what. */
    public static function isBareDetail(string $question): bool
    {
        $rest = preg_replace([self::DETAIL, self::DETAIL_FILLER], ' ', $question) ?? $question;

        return self::asksDetail($question) && preg_match('/[\p{L}\p{N}]/u', $rest) !== 1;
    }

    /**
     * The question to recognize, or the original when no reference can be resolved.
     *
     * @param  array{trial_code?: string, fg_code?: string, data_question?: string, guide?: string, guide_question?: string, list?: string}  $context  output of cleanContext()
     */
    public function resolve(string $question, array $context): string
    {
        if ((! isset($context['trial_code']) && ! isset($context['fg_code'])) || ! preg_match(self::REFERENCE, $question)) {
            return $question;
        }

        // A question that already names a trial or FG code is self-contained.
        if (preg_match('/TRIAL-\d{8}-\d{6}/i', $question) || preg_match('/(?<!\d)\d{6,12}(?!\d)/', $question)) {
            return $question;
        }

        if (isset($context['fg_code']) && (preg_match(self::FG_WORDS, $question) || ! isset($context['trial_code']))) {
            return $question.' '.$context['fg_code'];
        }

        return isset($context['trial_code']) ? $question.' '.$context['trial_code'] : $question;
    }

    /** Whether a recognized intent is one a resolved context may legitimately turn the question into. */
    public static function adopts(string $intent): bool
    {
        return in_array($intent, [
            IntentRecognizer::INTENT_TRIAL_STATUS,
            IntentRecognizer::INTENT_TRIAL_NOT_OK,
            IntentRecognizer::INTENT_TRIAL_REVIEWS,
            IntentRecognizer::INTENT_FG_READINESS,
        ], true);
    }
}
