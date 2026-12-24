<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Thin consumer of the Vision Service's typed text insights (`POST /api/insights/summarize`).
 *
 * The Vision Service is the single AI provider: it owns the prompt, the writing rules and the output
 * check (for decision-related kinds it refuses an answer that recommends approve/reject/hold). This
 * app sends only a `kind`, the facts it computed itself and the language, never a prompt. Returns a
 * result array instead of throwing, so the caller can always fall back to its rule-based points.
 */
class InsightClient
{
    public const KIND_TRIAL_SUMMARY = 'trial_summary';

    public const KIND_QUALITY_OVERVIEW = 'quality_overview';

    public const KIND_FEEDBACK_LOOP_DRAFT = 'feedback_loop_draft';

    public const KIND_RISK_HISTORY_SUGGESTION = 'risk_history_suggestion';

    public const KIND_MEETING_AGENDA_SUMMARY = 'meeting_agenda_summary';

    public const KIND_IM_DRAFT_SUGGESTION = 'im_draft_suggestion';

    public const KIND_BOT_ANSWER = 'bot_answer';

    public const KIND_FORM_TEXT_POLISH = 'form_text_polish';

    public const KIND_TABLE_ANSWER = 'table_answer';

    public const KIND_GUIDE_ANSWER = 'guide_answer';

    public const ERR_UNREACHABLE = 'unreachable';

    public const ERR_OUTDATED = 'outdated';

    public const ERR_REJECTED = 'rejected';

    public const ERR_FAILED = 'failed';

    /**
     * @param  list<string>  $facts  plain, already-anonymised sentences
     * @param  string  $language  id|en|ko, the language of the written paragraph
     * @return array{ok: true, text: string}|array{ok: false, code: string}
     */
    public function summarize(string $kind, array $facts, string $language = 'id', ?int $timeout = null): array
    {
        try {
            $response = Http::baseUrl(rtrim((string) config('ai.insights.base_url'), '/'))
                ->timeout($timeout ?? (int) config('ai.insights.timeout'))
                ->connectTimeout((int) config('ai.insights.connect_timeout'))
                ->acceptJson()
                ->post('/api/insights/summarize', ['kind' => $kind, 'facts' => $facts, 'language' => $language]);
        } catch (ConnectionException) {
            return ['ok' => false, 'code' => self::ERR_UNREACHABLE];
        }

        $text = $response->json('text');

        return match (true) {
            // 400 = an older Vision Service that does not know this kind (or `language`) yet
            in_array($response->status(), [400, 404, 405], true) => ['ok' => false, 'code' => self::ERR_OUTDATED],
            $response->status() === 422 && $response->json('status') === 'ERROR' => ['ok' => false, 'code' => self::ERR_REJECTED],
            ! $response->successful() || ! is_string($text) || trim($text) === '' => ['ok' => false, 'code' => self::ERR_FAILED],
            default => ['ok' => true, 'text' => trim($text)],
        };
    }

    /**
     * Closed-list intent routing for the chatbot (`POST /api/insights/route`): the Vision Service picks
     * one intent from `$intents` for a question the rules could not place and returns JSON, never a
     * free answer. `intent` null = a miss.
     *
     * @param  list<array{name: string, description: string, params: list<string>}>  $intents
     * @param  list<string>  $productTypes
     * @param  list<array<string, mixed>>  $examples  learned {question, intent} pairs (few-shot)
     * @return array{ok: true, intent: ?string, params: array<string, mixed>, confidence: float}|array{ok: false, code: string}
     */
    public function route(string $question, array $intents, array $productTypes = [], ?int $timeout = null, array $examples = []): array
    {
        try {
            $response = Http::baseUrl(rtrim((string) config('ai.insights.base_url'), '/'))
                ->timeout($timeout ?? (int) config('ai.insights.timeout'))
                ->connectTimeout((int) config('ai.insights.connect_timeout'))
                ->acceptJson()
                ->post('/api/insights/route', array_filter(
                    ['question' => $question, 'intents' => $intents, 'product_types' => $productTypes, 'examples' => $examples],
                    fn (mixed $v, string $k) => $k !== 'examples' || $v !== [],
                    ARRAY_FILTER_USE_BOTH,
                ));
        } catch (ConnectionException) {
            return ['ok' => false, 'code' => self::ERR_UNREACHABLE];
        }

        if (in_array($response->status(), [404, 405], true)) {
            return ['ok' => false, 'code' => self::ERR_OUTDATED];
        }

        $intent = $response->json('intent');
        $params = $response->json('params');

        if (! $response->successful() || $response->json('status') !== 'OK' || ($intent !== null && ! is_string($intent))) {
            return ['ok' => false, 'code' => self::ERR_FAILED];
        }

        return [
            'ok' => true,
            'intent' => $intent,
            'params' => is_array($params) ? $params : [],
            'confidence' => (float) $response->json('confidence', 0),
        ];
    }

    /**
     * Data question -> query plan over the app's closed catalog (`POST /api/insights/query`). Only names and
     * allowed values are sent, never data. The plan is untrusted until DataPlan::clean() accepted it.
     *
     * @param  list<array<string, mixed>>  $datasets
     * @param  list<array<string, mixed>>  $examples  learned {question, plan} pairs (few-shot)
     * @return array{ok: true, plan: array<string, mixed>}|array{ok: false, code: string}
     */
    public function query(string $question, array $datasets, string $today, array $examples = [], ?int $timeout = null): array
    {
        try {
            $response = Http::baseUrl(rtrim((string) config('ai.insights.base_url'), '/'))
                ->timeout($timeout ?? (int) config('ai.insights.timeout'))
                ->connectTimeout((int) config('ai.insights.connect_timeout'))
                ->acceptJson()
                ->post('/api/insights/query', ['question' => $question, 'datasets' => $datasets, 'today' => $today, 'examples' => $examples]);
        } catch (ConnectionException) {
            return ['ok' => false, 'code' => self::ERR_UNREACHABLE];
        }

        if (in_array($response->status(), [404, 405], true)) {
            return ['ok' => false, 'code' => self::ERR_OUTDATED];
        }

        $plan = $response->json('plan');
        if (! $response->successful() || ! is_array($plan)) {
            return ['ok' => false, 'code' => self::ERR_FAILED];
        }

        return ['ok' => true, 'plan' => $plan];
    }

    /**
     * Which tables to search and for which words (`POST /api/insights/scan`). Only table names and column
     * labels are sent. The pick is untrusted until TableScanner::clean() accepted it.
     *
     * @param  list<array{name: string, description: string, columns: list<string>}>  $tables
     * @return array{ok: true, tables: array<mixed>, keywords: array<mixed>, confidence: float}|array{ok: false, code: string}
     */
    public function scan(string $question, array $tables, ?int $timeout = null): array
    {
        try {
            $response = Http::baseUrl(rtrim((string) config('ai.insights.base_url'), '/'))
                ->timeout($timeout ?? (int) config('ai.insights.timeout'))
                ->connectTimeout((int) config('ai.insights.connect_timeout'))
                ->acceptJson()
                ->post('/api/insights/scan', ['question' => $question, 'tables' => $tables]);
        } catch (ConnectionException) {
            return ['ok' => false, 'code' => self::ERR_UNREACHABLE];
        }

        if (in_array($response->status(), [404, 405], true)) {
            return ['ok' => false, 'code' => self::ERR_OUTDATED];
        }

        $picked = $response->json('tables');
        $keywords = $response->json('keywords');
        if (! $response->successful() || ! is_array($picked)) {
            return ['ok' => false, 'code' => self::ERR_FAILED];
        }

        return ['ok' => true, 'tables' => $picked, 'keywords' => is_array($keywords) ? $keywords : [], 'confidence' => (float) $response->json('confidence', 0)];
    }

    /**
     * Which guides of the user manual answer a question (`POST /api/insights/guide`). Titles only.
     *
     * @param  list<array{name: string, title: string}>  $guides
     * @return array{ok: true, guides: list<string>, confidence: float}|array{ok: false, code: string}
     */
    public function guides(string $question, array $guides, ?string $previous = null, ?int $timeout = null): array
    {
        $response = $this->post('/api/insights/guide', ['question' => $question, 'guides' => $guides, 'previous' => $previous], $timeout);
        if (is_string($response)) {
            return ['ok' => false, 'code' => $response];
        }
        if (! is_array($response['guides'] ?? null)) {
            return ['ok' => false, 'code' => self::ERR_FAILED];
        }

        return ['ok' => true, 'guides' => array_values(array_filter($response['guides'], 'is_string')), 'confidence' => (float) ($response['confidence'] ?? 0)];
    }

    /**
     * Values a chat message mentions for the fields of one form (`POST /api/insights/fill`). Untrusted: the
     * form validates each of them and the person confirms before anything is saved.
     *
     * @param  list<array{name: string, description: string}>  $fields
     * @return array{ok: true, values: array<string, string>}|array{ok: false, code: string}
     */
    public function fill(string $message, string $form, array $fields, ?int $timeout = null): array
    {
        $response = $this->post('/api/insights/fill', ['message' => $message, 'form' => $form, 'fields' => $fields], $timeout);
        if (is_string($response)) {
            return ['ok' => false, 'code' => $response];
        }
        if (! is_array($response['values'] ?? null)) {
            return ['ok' => false, 'code' => self::ERR_FAILED];
        }

        return ['ok' => true, 'values' => array_filter($response['values'], fn (mixed $v, mixed $k) => is_string($v) && is_string($k), ARRAY_FILTER_USE_BOTH)];
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>|string the decoded answer, or an error code
     */
    private function post(string $path, array $body, ?int $timeout): array|string
    {
        try {
            $response = Http::baseUrl(rtrim((string) config('ai.insights.base_url'), '/'))
                ->timeout($timeout ?? (int) config('ai.insights.timeout'))
                ->connectTimeout((int) config('ai.insights.connect_timeout'))
                ->acceptJson()
                ->post($path, $body);
        } catch (ConnectionException) {
            return self::ERR_UNREACHABLE;
        }

        return match (true) {
            in_array($response->status(), [404, 405], true) => self::ERR_OUTDATED,
            ! $response->successful() || ! is_array($response->json()) => self::ERR_FAILED,
            default => $response->json(),
        };
    }
}
