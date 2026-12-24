<?php

namespace App\Services\Ai\Bot;

use App\Models\AiBotAlias;
use App\Models\AiBotInteraction;
use App\Models\AiBotMemory;
use App\Models\MasterOption;
use App\Services\Ai\Bot\Data\DataQueryPlanner;
use App\Services\Ai\Bot\Data\DataQuestionDetector;
use App\Services\Ai\Bot\Guides\GuideFinder;
use App\Services\Ai\InsightClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The bot's nightly self-study (`ai:bot-learn`), no human needed. It turns the day's questions into
 * BotMemory rows when there is evidence that a reading was right, and forgets readings users disliked.
 *
 * Evidence, strongest first: the user picked it from "did you mean" (click), rated the answer up (upvote),
 * or the AI read the same wording the same way on different days without anyone objecting (repeat). What is still unanswered
 * is read once more by the AI at night, against a stricter confidence bar (nightly).
 *
 * Worst case of a wrong lesson: somebody gets an answer to a slightly different question, computed with
 * their own access rights, with the interpretation shown above it. One thumbs down removes it for good.
 */
class BotLearner
{
    /** An admin's "forget this" is final; other revoked lessons may come back on a user's word. */
    public const REASON_ADMIN = 'admin';

    private const WINDOW_DAYS = 30;

    /** Fewer meaningful words than this ("next", "lanjut") carry no meaning worth remembering. */
    private const MIN_TOKENS = 2;

    public function __construct(
        private readonly BotMemory $memory,
        private readonly BotLlmRouter $router,
        private readonly DataQueryPlanner $planner,
        private readonly IntentRecognizer $recognizer,
        private readonly InsightClient $insights,
        private readonly GuideFinder $guides,
    ) {}

    /** @return array{learned: int, strengthened: int, revoked: int, studied: int, still_unknown: int} */
    public function learn(int $maxStudy = 30): array
    {
        $stats = ['learned' => 0, 'strengthened' => 0, 'revoked' => 0, 'studied' => 0, 'still_unknown' => 0];

        $types = array_values(MasterOption::query()->where('type', 'product_type')->where('is_active', true)->whereNull('deleted_at')->pluck('name')->all());
        $rows = AiBotInteraction::query()->where('created_at', '>=', Carbon::now()->subDays(self::WINDOW_DAYS))->orderBy('id')->get();
        $byKey = $rows->toBase()->groupBy(fn (AiBotInteraction $r) => BotMemory::key($r->question));

        $stats['revoked'] = $this->forget($byKey, $types);

        foreach ($byKey as $key => $group) {
            $evidence = $this->evidence((string) $key, $group, $rows, $types);
            if ($evidence !== null) {
                $stats[$this->remember((string) $key, $group, ...$evidence)]++;
            }
        }

        [$studied, $learned] = $this->study($byKey, $types, $maxStudy);
        $stats['studied'] = $studied;
        $stats['learned'] += $learned;
        $stats['still_unknown'] = $studied - $learned;

        return $stats;
    }

    /**
     * Drop memories that users disliked after they were learned, or that no longer fit the catalog.
     *
     * @param  Collection<array-key, Collection<int, AiBotInteraction>>  $byKey
     * @param  list<string>  $types
     */
    private function forget(Collection $byKey, array $types): int
    {
        $revoked = 0;
        foreach (AiBotMemory::query()->where('status', AiBotMemory::STATUS_ACTIVE)->get() as $memory) {
            $score = (int) ($byKey->get($memory->question_key)?->sum('feedback') ?? 0);
            $reason = match (true) {
                $score < 0 => 'downvoted',
                $this->memory->valid($memory->intent, $memory->params, $types) === null => 'outdated',
                default => null,
            };
            if ($reason !== null) {
                self::revoke($memory, $reason);
                $revoked++;
            }
        }

        return $revoked;
    }

    public static function revoke(AiBotMemory $memory, string $reason): void
    {
        $memory->forceFill(['status' => AiBotMemory::STATUS_REVOKED, 'revoked_reason' => $reason, 'revoked_at' => Carbon::now()])->save();
    }

    /**
     * @param  Collection<int, AiBotInteraction>  $group  every time this wording was asked
     * @param  Collection<int, AiBotInteraction>  $all
     * @param  list<string>  $types
     * @return array{0: string, 1: array<string, mixed>, 2: string, 3: int, 4: float}|null intent, params, source, evidence, confidence
     */
    private function evidence(string $key, Collection $group, Collection $all, array $types): ?array
    {
        if (! $this->worthLearning($key) || (int) $group->sum('feedback') < 0) {
            return null;
        }

        // "Did you mean" clicks: the asker told us what the unanswered question meant.
        $clicked = $all->whereIn('from_id', $group->pluck('id'))->filter(fn (AiBotInteraction $r) => $r->intent !== null && $r->feedback !== -1);
        if ($clicked->isNotEmpty()) {
            $intent = (string) $clicked->countBy('intent')->sortDesc()->keys()->first();
            $source = $clicked->firstWhere('intent', $intent);
            $params = $this->memory->valid($intent, (array) ($source->plan ?? []), $types);
            if ($params !== null) {
                return [$intent, $params, 'click', $clicked->where('intent', $intent)->count(), 0.95];
            }
        }

        // What the AI understood during the day, when it always understood the same thing.
        $read = $group->filter(fn (AiBotInteraction $r) => $r->routed_intent !== null && is_array($r->plan));
        if ($read->isEmpty() || $read->map(fn (AiBotInteraction $r) => $r->routed_intent.json_encode($r->plan))->unique()->count() !== 1) {
            return null;
        }
        $upvotes = $group->where('feedback', 1)->count();
        // Different days, because within a day the second reading is only the cached first one.
        $days = $read->map(fn (AiBotInteraction $r) => $r->created_at?->toDateString())->unique()->count();
        if ($upvotes === 0 && $days < 2) {
            return null;
        }

        /** @var AiBotInteraction $row */
        $row = $read->last();
        $params = $this->memory->valid((string) $row->routed_intent, (array) $row->plan, $types);

        return $params === null ? null
            : [(string) $row->routed_intent, $params, $upvotes > 0 ? 'upvote' : 'repeat', $read->count(), $upvotes > 0 ? 0.95 : 0.8];
    }

    /**
     * @param  Collection<int, AiBotInteraction>  $group
     * @param  array<string, mixed>  $params
     * @return 'learned'|'strengthened'
     */
    private function remember(string $key, Collection $group, string $intent, array $params, string $source, int $evidence, float $confidence): string
    {
        $memory = AiBotMemory::query()->firstOrNew(['question_key' => $key]);
        // Once disliked, a wording only comes back on a person's word (click or thumbs up), never on the AI's own.
        if ($memory->exists && $memory->status === AiBotMemory::STATUS_REVOKED
            && ($memory->revoked_reason === self::REASON_ADMIN || ! in_array($source, ['click', 'upvote'], true))) {
            return 'strengthened';
        }
        $isNew = ! $memory->exists || $memory->status !== AiBotMemory::STATUS_ACTIVE;

        $memory->fill([
            'question' => mb_substr(BotLlmRouter::mask((string) $group->last()?->question), 0, 200),
            'locale' => (string) ($group->last()->locale ?? 'id'),
            'intent' => $intent,
            'params' => $params,
            'source' => $source,
            'evidence' => max($evidence, (int) $memory->evidence),
            'confidence' => $confidence,
            'status' => AiBotMemory::STATUS_ACTIVE,
            'revoked_reason' => null,
            'revoked_at' => null,
            'learned_at' => $isNew ? Carbon::now() : $memory->learned_at,
        ])->save();

        return $isNew ? 'learned' : 'strengthened';
    }

    /**
     * Read the questions nobody could answer once more, slowly and with a stricter bar.
     *
     * @param  Collection<array-key, Collection<int, AiBotInteraction>>  $byKey
     * @param  list<string>  $types
     * @return array{0: int, 1: int} studied, learned
     */
    private function study(Collection $byKey, array $types, int $max): array
    {
        if ($max <= 0 || ! $this->router->enabled()) {
            return [0, 0];
        }

        $custom = AiBotAlias::grouped();
        $ignored = array_flip($custom['ignore']);
        $known = array_flip(AiBotMemory::query()->pluck('question_key')->all());
        $bar = (float) config('ai.bot_learn.min_confidence');

        $open = $byKey->filter(fn (Collection $group, int|string $key) => ! isset($known[$key]) && ! isset($ignored[$key])
            && $group->every(fn (AiBotInteraction $r) => ! $r->matched && $r->routed_intent === null)
            && $this->worthLearning((string) $key)
            && in_array($this->recognizer->recognize((string) $key, $types, $custom)['intent'], [IntentRecognizer::INTENT_UNKNOWN, IntentRecognizer::INTENT_HOW_TO], true))
            ->sortByDesc(fn (Collection $group) => $group->count())
            ->take($max);

        $studied = $learned = 0;
        foreach ($open as $key => $group) {
            $question = (string) $group->last()?->question;
            $routed = $this->insights->route(BotLlmRouter::mask($question), $this->router->catalog(), $types, (int) config('ai.bot_route.timeout'), $this->memory->examples($question, false));
            if (! $routed['ok']) {
                break; // the AI server is away; try again tomorrow
            }
            $studied++;

            $intent = $routed['intent'];
            if ($intent === null || $routed['confidence'] < $bar) {
                continue;
            }
            $params = match ($intent) {
                IntentRecognizer::INTENT_DATA_QUERY => $this->planner->ask($question, $bar),
                IntentRecognizer::INTENT_HOW_TO => $this->memory->valid($intent, ['topic' => $this->guides->ask($question, minConfidence: $bar)[0] ?? null], $types),
                default => $this->memory->valid($intent, $routed['params'], $types),
            };
            if ($params !== null) {
                $this->remember((string) $key, $group, $intent, $params, 'nightly', $group->count(), $routed['confidence']);
                $learned++;
            }
        }

        return [$studied, $learned];
    }

    /**
     * A wording with a trial / FG / Journey number is about one record, and "kalau bulan lalu?" only means
     * something after another question: neither is a way of asking.
     */
    private function worthLearning(string $key): bool
    {
        return count(FuzzyText::tokens($key)) >= self::MIN_TOKENS
            && ! DataQuestionDetector::isFollowUp($key)
            && preg_match('/trial-\d{8}|\d{6,}|(pj|val)-[a-z]{3}-\d{4}/i', $key) !== 1;
    }
}
