<?php

namespace App\Services\Ai\Bot\Guides;

use App\Models\User;
use App\Services\Ai\Bot\BotLlmRouter;
use App\Services\Ai\InsightClient;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Which guide answers a question about using the app. Wording first (instant); when that leaves doubt the AI
 * reads the table of contents and picks. Only guide titles and the question are sent, never data.
 */
class GuideFinder
{
    /** "How do I ...": always about using the app. */
    private const HOW = '/(?<![\p{L}\p{N}])(cara|caranya|langkah|langkah2|tutorial|panduan|petunjuk|manual book|buku manual|how to|how do|how can|how should)(?![\p{L}\p{N}])|방법/iu';

    /** Meaning, place, person or obstacle: may also be a data question, so it needs a clearly fitting guide. */
    private const ABOUT = '/(?<![\p{L}\p{N}])(gimana|gmn|gmna|gimna|bagaimana|bgmn|itu apa|apaan|apa itu|apa sih|apa arti|artinya|apa maksud|maksudnya|bedanya|perbedaan|fungsi|kegunaan|alur(?:nya)?|flow(?:nya)?|workflow|tahapan(?:nya)?|jelasin|jelaskan|di ?mana|dmn|menu apa|siapa (?:yang|yg|saja|aja)|siapa sih|kenapa|knp|mengapa|kok|(?:tidak|gak|ga|nggak|gk|tdk|ngga) (?:bisa|muncul|ada|ketemu)|boleh|harus|wajib|syarat|what is|what are|what does|difference|where|who can|who may|why|can i|can\'t|cannot|must i)(?![\p{L}\p{N}])|어떻게|무엇|뭐|어디|누가|왜|차이|안 ?돼|안 ?보/iu';

    /** A question about one record is never a manual question. */
    private const RECORD = '/TRIAL-[A-Z0-9]{4,}|(?:PJ|VAL|MIX|QCO|IMP|TLG)-[A-Z0-9]*-?\d{4}|(?<!\d)\d{6,12}(?!\d)/i';

    public function __construct(private readonly GuideLibrary $library, private readonly InsightClient $insights) {}

    /** 'how', 'about' or null. */
    public static function kind(string $question): ?string
    {
        return match (true) {
            preg_match(self::RECORD, $question) === 1 => null,
            preg_match(self::HOW, $question) === 1 => 'how',
            preg_match(self::ABOUT, $question) === 1 => 'about',
            default => null,
        };
    }

    /**
     * @param  string|null  $previous  the manual question before this one, for "terus habis itu?"
     * @return array{slugs: list<string>, by_ai: bool, score: float}|null null = no guide fits
     */
    public function find(User $user, string $question, ?string $previous = null): ?array
    {
        $ranked = $this->library->rank($question);
        $winner = $previous === null ? GuideLibrary::winner($ranked) : null;
        if ($winner !== null) {
            // The runners-up travel along as reading material for the AI's answer.
            $also = array_filter($ranked, fn (float $score, string $slug) => $slug !== $winner && $score >= GuideLibrary::NEAR, ARRAY_FILTER_USE_BOTH);

            return ['slugs' => [$winner, ...array_slice(array_keys($also), 0, 2)], 'by_ai' => false, 'score' => $ranked[$winner]];
        }

        $picked = $this->ask($question, $previous, $user);
        if ($picked === null && $previous === null && ($winner = GuideLibrary::winner($ranked, GuideLibrary::FALLBACK)) !== null) {
            return ['slugs' => [$winner], 'by_ai' => false, 'score' => $ranked[$winner]];
        }

        return $picked === null || $picked === [] ? null : ['slugs' => $picked, 'by_ai' => true, 'score' => 0.0];
    }

    /**
     * Guides close to the question, to offer as "did you mean".
     *
     * @return list<string>
     */
    public function near(string $question, int $limit = 5): array
    {
        return array_slice(array_keys(array_filter($this->library->rank($question), fn (float $s) => $s >= GuideLibrary::NEAR)), 0, $limit);
    }

    /**
     * @param  User|null  $user  null for the nightly self-study (no per-user limit)
     * @return list<string>|null null = the AI could not be asked, empty = it found no fitting guide
     */
    public function ask(string $question, ?string $previous = null, ?User $user = null, ?float $minConfidence = null): ?array
    {
        if (! config('ai.insights.enabled') || ! config('ai.bot_guide.enabled')) {
            return null;
        }

        $question = BotLlmRouter::mask($question);
        $minConfidence ??= (float) config('ai.bot_guide.min_confidence');
        $titles = $this->titles();
        $key = 'bot-guide:'.sha1(mb_strtolower($question."\n".$previous)."\n".$minConfidence."\n".json_encode($titles));
        if (is_array($cached = Cache::get($key))) {
            return $cached['slugs'];
        }

        if ($user !== null) {
            $limiter = 'bot-guide:user:'.$user->id;
            if (RateLimiter::tooManyAttempts($limiter, (int) config('ai.bot_guide.per_minute'))) {
                return null;
            }
            RateLimiter::hit($limiter, 60);
        }

        $lock = Cache::lock('vision-ollama-bot-route', (int) config('ai.bot_guide.timeout') + 10);
        try {
            $lock->block((int) config('ai.bot_guide.lock_wait_seconds'));
        } catch (LockTimeoutException) {
            return null;
        }
        try {
            $result = $this->insights->guides($question, $titles, $previous === null ? null : BotLlmRouter::mask($previous), (int) config('ai.bot_guide.timeout'));
        } finally {
            $lock->release();
        }
        if (! $result['ok']) {
            return null;
        }

        $slugs = $result['confidence'] < $minConfidence ? [] : array_values(array_filter($result['guides'], fn (string $s) => $this->library->find($s) !== null));
        Cache::put($key, ['slugs' => $slugs], $slugs === [] ? 600 : (int) config('ai.bot_guide.cache_seconds'));

        return $slugs;
    }

    /** @return list<array{name: string, title: string}> */
    private function titles(): array
    {
        $out = [];
        foreach ($this->library->all() as $slug => $guide) {
            // Title plus everyday wordings, so the AI also sees how people call it (the service keeps 160 characters).
            $out[] = ['name' => $slug, 'title' => mb_substr($guide['title']['id'].' ('.implode('; ', array_slice($guide['ask']['id'], 1, 3)).')', 0, 160)];
        }

        return $out;
    }
}
