<?php

namespace App\Services\Ai\Bot\Data;

use App\Models\User;
use App\Services\Ai\Bot\BotLlmRouter;
use App\Services\Ai\Bot\BotMemory;
use App\Services\Ai\InsightClient;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Question -> validated data plan, through the Vision Service (`POST /api/insights/query`). The AI gets the
 * masked question, the catalog's names and a few remembered examples; it never gets data. Null = "could not
 * place it", and the caller falls back to the rules.
 *
 * @phpstan-import-type Plan from DataPlan
 */
class DataQueryPlanner
{
    public function __construct(
        private readonly InsightClient $insights,
        private readonly DataCatalog $catalog,
        private readonly DataPlan $plans,
        private readonly BotMemory $memory,
    ) {}

    public function enabled(): bool
    {
        return (bool) config('ai.insights.enabled') && (bool) config('ai.bot_data.enabled');
    }

    /** @return Plan|null */
    public function plan(User $user, string $question, ?string $previous = null): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        $question = BotLlmRouter::mask($question);
        if ($previous !== null) {
            $question = 'Pertanyaan sebelumnya: "'.BotLlmRouter::mask($previous).'". Lanjutannya (ubah hanya yang disebut, sisanya tetap): '.$question;
        }
        $question = mb_substr($question, 0, 500);

        $cacheKey = 'bot-data-plan:'.Carbon::now()->toDateString().':'.sha1(mb_strtolower($question));
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $this->plans->clean($cached);
        }

        $limiterKey = 'bot-data:user:'.$user->id;
        if (RateLimiter::tooManyAttempts($limiterKey, (int) config('ai.bot_data.per_minute'))) {
            return null;
        }
        RateLimiter::hit($limiterKey, 60);

        // The Ollama server is serial: wait briefly for a running request, then give up quietly.
        $lock = Cache::lock('vision-ollama-bot-route', (int) config('ai.bot_data.timeout') + 10);
        try {
            $lock->block((int) config('ai.bot_data.lock_wait_seconds'));
        } catch (LockTimeoutException) {
            return null;
        }

        try {
            $plan = $this->ask($question, (float) config('ai.bot_data.min_confidence'));
        } finally {
            $lock->release();
        }

        if ($plan !== null) {
            Cache::put($cacheKey, $plan, (int) config('ai.bot_data.cache_seconds'));
        }

        return $plan;
    }

    /**
     * One raw AI attempt without throttle or cache (also used by the nightly learner).
     *
     * @return Plan|null
     */
    public function ask(string $question, float $minConfidence): ?array
    {
        $result = $this->insights->query(
            BotLlmRouter::mask($question),
            $this->catalog->forPrompt(),
            Carbon::now()->toDateString(),
            $this->memory->examples($question, true),
            (int) config('ai.bot_data.timeout'),
        );

        if (! $result['ok'] || (float) ($result['plan']['confidence'] ?? 0) < $minConfidence) {
            return null;
        }

        return $this->plans->clean($result['plan']);
    }
}
