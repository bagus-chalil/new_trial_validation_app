<?php

namespace App\Services\Ai\Bot;

use App\Models\AiBotAlias;
use App\Models\AiBotMemory;
use App\Services\Ai\Bot\Data\DataPlan;
use App\Services\Ai\Bot\Data\TableScanner;
use App\Services\Ai\Bot\Guides\GuideLibrary;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * The bot's own long-term memory: question wordings it has proven to understand. Used twice: an exact
 * wording is answered at once without the AI, and the closest wordings are sent along as examples so the
 * AI reads new questions better. Stored params are re-validated on every use, because the catalog and the
 * intents may have changed since they were learned.
 */
class BotMemory
{
    private const EXAMPLES = 6;

    private const EXAMPLE_THRESHOLD = 0.35;

    private ?bool $ready = null;

    public function __construct(private readonly BotLlmRouter $router, private readonly DataPlan $plans, private readonly TableScanner $scanner, private readonly GuideLibrary $guides) {}

    /** False until the migration has run, so a deploy in between never breaks the bot. */
    public function ready(): bool
    {
        return $this->ready ??= Schema::hasTable('ai_bot_memories');
    }

    public static function key(string $question): string
    {
        return mb_substr(AiBotAlias::normalize(BotLlmRouter::mask($question)), 0, 200);
    }

    /**
     * @param  array<int, string>  $productTypes
     * @return array{intent: string, params: array<string, mixed>}|null
     */
    public function recall(string $question, array $productTypes): ?array
    {
        if (! $this->ready()) {
            return null;
        }

        $memory = AiBotMemory::query()->where('question_key', self::key($question))->where('status', AiBotMemory::STATUS_ACTIVE)->first();
        if ($memory === null) {
            return null;
        }

        $params = $this->valid($memory->intent, $memory->params, $productTypes);
        if ($params === null) {
            return null;
        }

        $memory->forceFill(['used_count' => $memory->used_count + 1, 'last_used_at' => Carbon::now()])->save();

        return ['intent' => $memory->intent, 'params' => $params];
    }

    /**
     * Params as they may be used now, or null when this reading is no longer valid.
     *
     * @param  array<string, mixed>  $params
     * @param  array<int, string>  $productTypes
     * @return array<string, mixed>|null
     */
    public function valid(string $intent, array $params, array $productTypes): ?array
    {
        if ($intent === IntentRecognizer::INTENT_DATA_QUERY) {
            return $this->plans->clean($params);
        }
        if ($intent === IntentRecognizer::INTENT_TABLE_SEARCH) {
            return $this->scanner->clean($params);
        }
        if ($intent === IntentRecognizer::INTENT_HOW_TO) {
            $topic = is_string($params['topic'] ?? null) ? $params['topic'] : null;

            return $this->guides->find($topic) === null ? null : ['topic' => $topic];
        }

        return $this->router->validate($intent, $params, 1.0, $productTypes)['params'] ?? null;
    }

    /**
     * The remembered wordings closest to this question: data plans for the planner, intents for the router.
     *
     * @return list<array{question: string, intent?: string, plan?: array<string, mixed>}>
     */
    public function examples(string $question, bool $data): array
    {
        if (! $this->ready()) {
            return [];
        }

        $tokens = FuzzyText::tokens($question);
        $scored = [];
        $memories = AiBotMemory::query()->where('status', AiBotMemory::STATUS_ACTIVE)
            ->when($data, fn ($q) => $q->where('intent', IntentRecognizer::INTENT_DATA_QUERY))
            ->orderByDesc('evidence')->orderByDesc('id')->limit(300)->get();
        foreach ($memories as $memory) {
            $score = FuzzyText::similarity($tokens, FuzzyText::tokens($memory->question));
            if ($score >= self::EXAMPLE_THRESHOLD) {
                $scored[] = [$score, $memory];
            }
        }
        usort($scored, fn (array $a, array $b) => $b[0] <=> $a[0]);

        return array_map(
            fn (array $s) => $data
                ? ['question' => $s[1]->question, 'plan' => $s[1]->params]
                : ['question' => $s[1]->question, 'intent' => $s[1]->intent],
            array_slice($scored, 0, self::EXAMPLES),
        );
    }
}
