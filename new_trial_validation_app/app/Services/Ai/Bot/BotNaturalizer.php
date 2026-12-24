<?php

namespace App\Services\Ai\Bot;

use App\Models\User;
use App\Services\Ai\InsightClient;
use App\Services\Ai\TextFidelity;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * "Jelaskan lebih natural": hands the facts of an already-computed, already-scoped bot answer to the
 * Vision Service (kind `bot_answer`) and returns a conversational paragraph. The model only rewords;
 * the rule-based answer stays on screen and is the fallback whenever this returns an error.
 *
 * Person names found in the data and any e-mail address are masked before leaving the app.
 */
class BotNaturalizer
{
    /** Intents whose answer is data (not a canned help text), so rewording adds nothing risky. */
    public const EXPLAINABLE = [
        IntentRecognizer::INTENT_MY_QUEUE, IntentRecognizer::INTENT_TRIALS_BY_STATUS, IntentRecognizer::INTENT_LATEST_TRIALS,
        IntentRecognizer::INTENT_SUMMARY, IntentRecognizer::INTENT_MY_TRIALS, IntentRecognizer::INTENT_SEARCH_TRIALS,
        IntentRecognizer::INTENT_TRIAL_STATUS, IntentRecognizer::INTENT_TRIAL_NOT_OK, IntentRecognizer::INTENT_TRIAL_REVIEWS,
        IntentRecognizer::INTENT_STEP_DURATION, IntentRecognizer::INTENT_STUCK_TRIALS, IntentRecognizer::INTENT_NOT_OK_HOTSPOTS,
        IntentRecognizer::INTENT_WEIGHING_NORM, IntentRecognizer::INTENT_QUALITY_OVERVIEW, IntentRecognizer::INTENT_IPC_WITHOUT_IM,
        IntentRecognizer::INTENT_FG_READINESS, IntentRecognizer::INTENT_PROCESS_WATCH, IntentRecognizer::INTENT_IM_NOT_EFFECTIVE, IntentRecognizer::INTENT_JOURNEY_STATUS,
        IntentRecognizer::INTENT_DATA_QUERY,
    ];

    public function __construct(private readonly InsightClient $insights) {}

    public function enabled(): bool
    {
        return (bool) config('ai.insights.enabled') && (bool) config('ai.bot_natural.enabled');
    }

    public static function explainable(?string $intent): bool
    {
        return $intent !== null && in_array($intent, self::EXPLAINABLE, true);
    }

    /**
     * @param  list<string>  $people  person names that must not leave the app
     * @param  string  $kind  bot_answer (reword a ready answer) or table_answer (answer the question from found rows) or guide_answer (from the manual)
     * @return array{ok: true, text: string, cached: bool}|array{ok: false, code: string}
     */
    public function rewrite(User $user, string $text, array $people, string $locale, string $kind = InsightClient::KIND_BOT_ANSWER): array
    {
        if (! $this->enabled()) {
            return ['ok' => false, 'code' => 'disabled'];
        }

        $facts = $this->facts($text, $people);
        if ($facts === []) {
            return ['ok' => false, 'code' => 'empty'];
        }

        $locale = in_array($locale, ['id', 'en', 'ko'], true) ? $locale : 'id';
        $cacheKey = 'bot-natural:'.sha1($kind.$locale."\n".implode("\n", $facts));
        if (is_string($cached = Cache::get($cacheKey))) {
            return ['ok' => true, 'text' => $cached, 'cached' => true];
        }

        $limiterKey = 'bot-natural:user:'.$user->id;
        if (RateLimiter::tooManyAttempts($limiterKey, (int) config('ai.bot_natural.per_minute'))) {
            return ['ok' => false, 'code' => 'throttled'];
        }
        RateLimiter::hit($limiterKey, 60);

        // The Ollama server is serial: wait briefly for a running request, then give up quietly.
        $lock = Cache::lock('vision-ollama-bot-natural', (int) config('ai.bot_natural.timeout') + 10);
        try {
            $lock->block((int) config('ai.bot_natural.lock_wait_seconds'));
        } catch (LockTimeoutException) {
            return ['ok' => false, 'code' => 'busy'];
        }

        try {
            $result = $this->insights->summarize($kind, $facts, $locale, (int) config('ai.bot_natural.timeout'));
        } finally {
            $lock->release();
        }

        if (! $result['ok']) {
            return ['ok' => false, 'code' => $result['code']];
        }

        // Bold marks and "1." in front of list lines are layout, not facts.
        // In a manual answer the numbers are the order of the steps, so there they stay on screen.
        $plain = trim(preg_replace(['/\*\*|__/', '/^\h*(?:\d{1,2}[.)]|[*•])\h+/mu'], ['', '- '], $result['text']) ?? $result['text']);
        $result['text'] = $kind === InsightClient::KIND_GUIDE_ANSWER ? trim(str_replace(['**', '__'], '', $result['text'])) : $plain;

        // A number that is not in the facts means the model invented or recalculated something.
        if (! TextFidelity::addsNoNumbers(implode("\n", $facts), $plain)) {
            return ['ok' => false, 'code' => 'unfaithful'];
        }

        Cache::put($cacheKey, $result['text'], (int) config('ai.bot_natural.cache_seconds'));

        return ['ok' => true, 'text' => $result['text'], 'cached' => false];
    }

    /**
     * One fact per non-empty line (list bullets dropped), e-mails and listed names masked, sizes capped
     * to what the Vision Service accepts.
     *
     * @param  list<string>  $people
     * @return list<string>
     */
    public function facts(string $text, array $people): array
    {
        $people = array_values(array_filter(array_map('trim', $people), fn (string $p) => mb_strlen($p) >= 2));
        usort($people, fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));

        $facts = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim(preg_replace('/^\s*[-•*]\s*/u', '', $line) ?? $line);
            if ($line === '') {
                continue;
            }
            $line = preg_replace('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', '[orang]', $line) ?? $line;
            foreach ($people as $name) {
                $line = preg_replace('/'.preg_quote($name, '/').'/iu', '[orang]', $line) ?? $line;
            }
            $facts[] = mb_substr($line, 0, 580);
        }

        return array_slice($facts, 0, 30);
    }
}
