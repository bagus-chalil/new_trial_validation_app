<?php

namespace App\Http\Controllers;

use App\Http\Requests\Bot\AskBotRequest;
use App\Http\Requests\Bot\RateBotRequest;
use App\Models\AiBotAlias;
use App\Models\AiBotInteraction;
use App\Models\MasterOption;
use App\Models\User;
use App\Services\Ai\Bot\AliasSuggester;
use App\Services\Ai\Bot\BotAnswerComposer;
use App\Services\Ai\Bot\BotConversation;
use App\Services\Ai\Bot\BotFollowUps;
use App\Services\Ai\Bot\BotInteractionLogger;
use App\Services\Ai\Bot\BotLlmRouter;
use App\Services\Ai\Bot\BotNaturalizer;
use App\Services\Ai\Bot\IntentRecognizer;
use App\Services\Ai\Bot\TrialBotTools;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Rule-based trial bot: recognize the intent, fetch policy-scoped data through
 * TrialBotTools, compose a localized answer, and log the question (unmatched
 * questions are the intent backlog). No model, no network.
 */
class BotController extends Controller
{
    public function ask(
        AskBotRequest $request,
        IntentRecognizer $recognizer,
        TrialBotTools $tools,
        BotAnswerComposer $composer,
        BotInteractionLogger $logger,
        AliasSuggester $suggester,
        BotLlmRouter $llmRouter,
        BotConversation $conversation,
        BotFollowUps $followUps,
        BotNaturalizer $naturalizer,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $question = (string) $request->validated('question');

        $productTypes = array_values(MasterOption::query()
            ->where('type', 'product_type')
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->pluck('name')
            ->all());

        $custom = AiBotAlias::grouped();
        $recognized = $recognizer->recognize($question, $productTypes, $custom);

        // Follow-ups like "kenapa itu NOT OK?" borrow the code of the last answer (context sent by the widget).
        $context = BotConversation::cleanContext((array) $request->validated('context', []));
        $resolvedQuestion = $conversation->resolve($question, $context);
        if ($resolvedQuestion !== $question) {
            $withContext = $recognizer->recognize($resolvedQuestion, $productTypes, $custom);
            if (BotConversation::adopts($withContext['intent'])) {
                $recognized = $withContext;
            }
        }

        $intent = $recognized['intent'];
        $params = $recognized['params'];

        // Second layer: a closed-list LLM pick (validated again) for what the rules could not place.
        $routedIntent = null;
        if ($intent === IntentRecognizer::INTENT_UNKNOWN) {
            $routed = $llmRouter->route($user, $question, $productTypes);
            if ($routed !== null) {
                $intent = $routedIntent = $routed['intent'];
                $params = $routed['params'];
            }
        }

        if ($intent === IntentRecognizer::INTENT_UNKNOWN) {
            $params['did_you_mean'] = array_column($suggester->suggest($question, $custom), 'intent');
        }

        $data = $this->fetch($tools, $user, $intent, $params);
        $answer = $composer->compose($intent, $data, $params);
        $hasData = $this->hasData($intent, $data);

        $interaction = $logger->record(
            $user,
            $question,
            ($intent === IntentRecognizer::INTENT_UNKNOWN || $routedIntent !== null) ? null : $intent,
            $answer['text'],
            app()->getLocale(),
            $request->validated('from') === null ? null : (int) $request->validated('from'),
            $routedIntent,
        );

        // Kept server side (never trusted back from the client) so "Jelaskan lebih natural" rewrites exactly this answer.
        $canExplain = $hasData && $naturalizer->enabled() && BotNaturalizer::explainable($intent);
        if ($canExplain) {
            Cache::put('bot-answer:'.$interaction->id, [
                'user_id' => $user->id,
                'text' => $answer['text'],
                'people' => $this->peopleIn($data),
            ], (int) config('ai.bot_natural.answer_ttl'));
        }

        return response()->json([
            'id' => $interaction->id,
            'intent' => $intent,
            'interpreted_by_ai' => $routedIntent !== null,
            'text' => $answer['text'],
            'trials' => $answer['trials'],
            'suggestions' => $answer['suggestions'],
            'follow_ups' => $followUps->for($intent, $params, $answer['trials'], $hasData),
            'context' => $this->nextContext($intent, $params, $answer['trials'], $hasData, $context),
            'can_explain' => $canExplain,
            'auto_explain' => $canExplain
                && (bool) config('ai.bot_natural.auto')
                && mb_strlen($answer['text']) <= (int) config('ai.bot_natural.auto_max_chars'),
        ]);
    }

    /** "Jelaskan lebih natural": reword the facts of one's own earlier answer; the template answer stays as the fallback. */
    public function explain(Request $request, AiBotInteraction $interaction, BotInteractionLogger $logger, BotNaturalizer $naturalizer): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($logger->owns($user, $interaction), 404);

        $stored = Cache::get('bot-answer:'.$interaction->id);
        if (! is_array($stored) || ($stored['user_id'] ?? null) !== $user->id) {
            return response()->json(['ok' => false, 'error' => __('ai.widget.explain_expired')]);
        }

        $people = array_values(array_filter((array) ($stored['people'] ?? []), 'is_string'));
        $result = $naturalizer->rewrite($user, (string) $stored['text'], $people, app()->getLocale());

        return response()->json($result['ok']
            ? ['ok' => true, 'text' => $result['text']]
            : ['ok' => false, 'error' => __('ai.widget.explain_failed')]);
    }

    /** @param  array<string, mixed>|null  $data */
    private function hasData(string $intent, ?array $data): bool
    {
        return match (true) {
            $data === null => false,
            $intent === IntentRecognizer::INTENT_FG_READINESS => ! empty($data['row']),
            ! empty($data['denied']) => false,
            default => true,
        };
    }

    /**
     * Names of people present in the tool data (only those that really are user names, plus any e-mail),
     * so they can be masked before the answer facts go to the Vision Service.
     *
     * @param  array<string, mixed>|null  $data
     * @return list<string>
     */
    private function peopleIn(?array $data): array
    {
        $candidates = [];
        $walk = function (mixed $node) use (&$walk, &$candidates): void {
            if (! is_array($node)) {
                return;
            }
            foreach ($node as $key => $value) {
                if (is_string($value) && in_array($key, ['reviewer', 'pending_with', 'created_by', 'approver', 'owner', 'creator'], true)) {
                    if (trim($value) !== '') {
                        $candidates[] = trim($value);
                    }
                } else {
                    $walk($value);
                }
            }
        };
        $walk($data);

        if ($candidates === []) {
            return [];
        }

        $known = User::query()->whereIn('name', array_unique($candidates))->pluck('name')->all();

        return array_values(array_unique([...$known, ...array_filter($candidates, fn (string $c) => str_contains($c, '@'))]));
    }

    /**
     * What the widget should remember for the next question: the one trial / FG this answer was about.
     *
     * @param  array<string, mixed>  $params
     * @param  array<int, array{id:int, trial_code:string}>  $trials
     * @param  array{trial_code?: string, fg_code?: string}  $previous
     * @return array{trial_code?: string, fg_code?: string}
     */
    private function nextContext(string $intent, array $params, array $trials, bool $hasData, array $previous): array
    {
        if (! $hasData) {
            return $previous;
        }

        return match ($intent) {
            IntentRecognizer::INTENT_TRIAL_STATUS, IntentRecognizer::INTENT_TRIAL_NOT_OK, IntentRecognizer::INTENT_TRIAL_REVIEWS => isset($trials[0])
                ? [...$previous, 'trial_code' => $trials[0]['trial_code']]
                : $previous,
            IntentRecognizer::INTENT_FG_READINESS => [...$previous, 'fg_code' => (string) ($params['fg_code'] ?? '')],
            default => $previous,
        };
    }

    /** Thumbs up/down on one's own answer; someone else's row is a 404, same as a missing one. */
    public function rate(RateBotRequest $request, AiBotInteraction $interaction, BotInteractionLogger $logger): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($logger->rate($user, $interaction, (int) $request->validated('feedback')), 404);

        return response()->json(['ok' => true]);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>|null
     */
    private function fetch(TrialBotTools $tools, User $user, string $intent, array $params): ?array
    {
        return match ($intent) {
            IntentRecognizer::INTENT_MY_QUEUE => $tools->myQueue($user),
            IntentRecognizer::INTENT_TRIALS_BY_STATUS => $tools->trialsByStatus($user, $params['status'] ?? null, $params['product_type'] ?? null),
            IntentRecognizer::INTENT_LATEST_TRIALS => $tools->trialsByStatus($user, $params['status'] ?? null, $params['product_type'] ?? null, (int) ($params['limit'] ?? 5)),
            IntentRecognizer::INTENT_SUMMARY => $tools->summary($user),
            IntentRecognizer::INTENT_MY_TRIALS => $tools->myTrials($user, $params['status'] ?? null, $params['product_type'] ?? null),
            IntentRecognizer::INTENT_SEARCH_TRIALS => $tools->searchTrials($user, (string) ($params['keyword'] ?? '')),
            IntentRecognizer::INTENT_TRIAL_STATUS => $tools->trialStatus($user, (string) ($params['trial_code'] ?? '')),
            IntentRecognizer::INTENT_TRIAL_NOT_OK => $tools->trialNotOk($user, (string) ($params['trial_code'] ?? '')),
            IntentRecognizer::INTENT_TRIAL_REVIEWS => $tools->trialReviews($user, (string) ($params['trial_code'] ?? '')),
            IntentRecognizer::INTENT_STEP_DURATION => $tools->stepDuration($params['stage'] ?? null, $params['department'] ?? null, $params['product_type'] ?? null),
            IntentRecognizer::INTENT_STUCK_TRIALS => $tools->stuckTrials($user, (int) ($params['days'] ?? 14)),
            IntentRecognizer::INTENT_NOT_OK_HOTSPOTS => $tools->notOkHotspots($params['product_type'] ?? null),
            IntentRecognizer::INTENT_QUALITY_OVERVIEW => $tools->qualityOverview($user),
            IntentRecognizer::INTENT_IPC_WITHOUT_IM => $tools->ipcWithoutIm($user),
            IntentRecognizer::INTENT_PROCESS_WATCH => $tools->processWatch($user),
            IntentRecognizer::INTENT_FG_READINESS => $tools->fgReadiness($user, (string) ($params['fg_code'] ?? '')),
            IntentRecognizer::INTENT_IM_NOT_EFFECTIVE => $tools->imNotEffective($user),
            IntentRecognizer::INTENT_JOURNEY_STATUS => $tools->journeyStatus($user, (string) ($params['journey_no'] ?? '')),
            IntentRecognizer::INTENT_WEIGHING_NORM => ! empty($params['product_type']) && ! empty($params['section'])
                ? $tools->weighingNorm($params['product_type'], $params['section'])
                : null,
            default => null,
        };
    }
}
