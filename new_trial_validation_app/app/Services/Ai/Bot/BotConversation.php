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

    private const FG_WORDS = '/(fg|kesiapan|readiness|ready|준비)/iu';

    /**
     * @param  array<mixed>  $context
     * @return array{trial_code?: string, fg_code?: string, data_question?: string, guide?: string, guide_question?: string}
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

        return $clean;
    }

    /**
     * The question to recognize, or the original when no reference can be resolved.
     *
     * @param  array{trial_code?: string, fg_code?: string, data_question?: string, guide?: string, guide_question?: string}  $context  output of cleanContext()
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
