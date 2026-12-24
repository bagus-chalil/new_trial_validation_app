<?php

namespace App\Http\Controllers;

use App\Http\Requests\Bot\AskBotRequest;
use App\Http\Requests\Bot\RateBotRequest;
use App\Models\AiBotAlias;
use App\Models\AiBotInteraction;
use App\Models\AiBotMemory;
use App\Models\MasterOption;
use App\Models\User;
use App\Services\Ai\Bot\AliasSuggester;
use App\Services\Ai\Bot\BotAnswerComposer;
use App\Services\Ai\Bot\BotConversation;
use App\Services\Ai\Bot\BotFollowUps;
use App\Services\Ai\Bot\BotInteractionLogger;
use App\Services\Ai\Bot\BotLearner;
use App\Services\Ai\Bot\BotLlmRouter;
use App\Services\Ai\Bot\BotMemory;
use App\Services\Ai\Bot\BotNaturalizer;
use App\Services\Ai\Bot\Data\DataAnswer;
use App\Services\Ai\Bot\Data\DataPlan;
use App\Services\Ai\Bot\Data\DataQueryPlanner;
use App\Services\Ai\Bot\Data\DataQueryRunner;
use App\Services\Ai\Bot\Data\DataQuestionDetector;
use App\Services\Ai\Bot\Data\TableAnswer;
use App\Services\Ai\Bot\Data\TableScanner;
use App\Services\Ai\Bot\Forms\BotFormEngine;
use App\Services\Ai\Bot\Forms\ChatForm;
use App\Services\Ai\Bot\Guides\GuideAnswer;
use App\Services\Ai\Bot\Guides\GuideDesk;
use App\Services\Ai\Bot\Guides\GuideLibrary;
use App\Services\Ai\Bot\IntentRecognizer;
use App\Services\Ai\Bot\TrialBotTools;
use App\Services\Ai\InsightClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Trial bot. Rules recognize the intent first; what they cannot express goes to the bot's own memory
 * (BotMemory) and then to the AI, which only ever picks an intent, a query plan or tables from a closed list.
 * Questions about using the app are answered from the manual (GuideDesk), and a request to add something starts a
 * chat form (BotFormEngine). Data always comes from read-only, policy-scoped tools, and every question is logged as study material
 * for the nightly `ai:bot-learn`.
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
        BotMemory $memory,
        DataQueryPlanner $planner,
        DataQueryRunner $runner,
        DataPlan $plans,
        DataAnswer $dataAnswer,
        TableScanner $scanner,
        TableAnswer $tableAnswer,
        GuideDesk $desk,
        GuideAnswer $guideAnswer,
        BotFormEngine $forms,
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

        // "Apa aja detailnya?" right after "4 trial Draft": open up that same answer.
        $detailOf = BotConversation::detailOf($question, $context);
        if ($detailOf !== null) {
            $recognized = ['intent' => $detailOf, 'params' => []];
        }

        $intent = $recognized['intent'];
        $params = $recognized['params'];
        if ($intent === IntentRecognizer::INTENT_MY_QUEUE && BotConversation::asksDetail($question)) {
            $params['detail'] = true;
        }

        $routedIntent = null;
        $understoodAs = null;
        $previous = $detailOf === null && DataQuestionDetector::isFollowUp($question) ? ($context['data_question'] ?? null) : null;

        $offered = DataAnswer::offered($question);

        // "Tolong tambahkan customer ...": filled in here in the chat; without access the guide explains who can.
        $form = $offered === null ? $forms->requested($question) : null;
        if ($form !== null && $form->deny($user) === null) {
            return $this->startForm($user, $question, $form, $forms, $logger, $context);
        }

        // Questions about using the app are answered from the manual, not from the data.
        $guide = match (true) {
            $form !== null => $desk->known($form->guides()[0] ?? null, 1.0),
            $offered === null && $detailOf === null => $desk->match($user, $question, $intent, $context),
            default => null,
        };

        if ($guide !== null) {
            $intent = $guide['slugs'] === [] ? IntentRecognizer::INTENT_UNKNOWN : IntentRecognizer::INTENT_HOW_TO;
        } elseif ($offered !== null) {
            // A chip or bar the bot offered itself: the plan is already known.
            [$intent, $params] = [IntentRecognizer::INTENT_DATA_QUERY, $offered];
        } elseif ($intent === IntentRecognizer::INTENT_UNKNOWN || $previous !== null || DataQuestionDetector::prefersData($question, $intent) || DataQuestionDetector::prefersTable($question, $intent, $params)) {
            $remembered = $previous === null ? $memory->recall($question, $productTypes) : null;
            if ($remembered !== null) {
                [$intent, $params] = [$remembered['intent'], $remembered['params']];
                $guide = $intent === IntentRecognizer::INTENT_HOW_TO ? $desk->known((string) $params['topic']) : null;
            } else {
                // Second layer: a closed-list AI pick (validated again) for what the rules could not place.
                $routed = $previous === null && ($intent === IntentRecognizer::INTENT_UNKNOWN || DataQuestionDetector::prefersTable($question, $intent, $params))
                    ? $llmRouter->route($user, $question, $productTypes, $memory->examples($question, false))
                    : ['intent' => IntentRecognizer::INTENT_DATA_QUERY, 'params' => []];
                if (($routed['intent'] ?? null) === IntentRecognizer::INTENT_HOW_TO) {
                    $guide = $desk->pick($user, $question);
                    $routed = $guide === null ? null : $routed;
                }
                if (($routed['intent'] ?? null) === IntentRecognizer::INTENT_DATA_QUERY) {
                    $plan = $planner->plan($user, $question, $previous);
                    // Nothing to count or rank: the answer may still be written in one of the tables.
                    $routed = $plan === null
                        ? ($previous === null ? ['intent' => IntentRecognizer::INTENT_TABLE_SEARCH, 'params' => []] : null)
                        : ['intent' => IntentRecognizer::INTENT_DATA_QUERY, 'params' => $plan];
                }
                if ($routed !== null && DataQuestionDetector::ignoresWords($question, $routed['intent'], $routed['params'])) {
                    $routed = ['intent' => IntentRecognizer::INTENT_TABLE_SEARCH, 'params' => []];
                }
                if (($routed['intent'] ?? null) === IntentRecognizer::INTENT_TABLE_SEARCH) {
                    $pick = $scanner->pick($user, $question);
                    $routed = $pick === null ? null : ['intent' => IntentRecognizer::INTENT_TABLE_SEARCH, 'params' => $pick];
                }
                if ($routed !== null) {
                    $intent = $routedIntent = $routed['intent'];
                    $params = $routed['params'];
                }
            }
        }

        if ($intent === IntentRecognizer::INTENT_DATA_QUERY) {
            // Re-checked here whatever the origin (AI, memory, offered chip).
            $plan = $plans->clean($params);
            if ($plan === null) {
                [$intent, $params, $routedIntent] = [IntentRecognizer::INTENT_UNKNOWN, [], null];
            } else {
                $params = $plan;
                $understoodAs = DataPlan::describe($plan);
            }
        }

        $scan = null;
        if ($intent === IntentRecognizer::INTENT_TABLE_SEARCH) {
            $pick = $scanner->clean($params);
            if ($pick === null || ! $scanner->enabled()) {
                [$intent, $params, $routedIntent] = [IntentRecognizer::INTENT_UNKNOWN, [], null];
            } else {
                [$params, $scan] = [$pick, $scanner->run($user, $pick)];
            }
        }
        if ($guide !== null) {
            $params = $guide['slugs'] === [] ? [] : ['topic' => $guide['slugs'][0]];
            $routedIntent = $guide['by_ai'] ? $intent : null;
        } elseif ($intent === IntentRecognizer::INTENT_UNKNOWN) {
            // Last resort, no AI needed: rows that hold every word of the question.
            $scan = $scanner->everywhere($user, TableScanner::keywords($question));
            if ($scan !== null) {
                [$intent, $params] = [IntentRecognizer::INTENT_TABLE_SEARCH, ['tables' => $scan['tables'], 'keywords' => $scan['keywords']]];
            }
        } elseif ($intent === IntentRecognizer::INTENT_SEARCH_TRIALS && $tools->searchTrials($user, (string) ($params['keyword'] ?? ''))['total'] === 0) {
            // "Cari X" without a trial called X: it may be a customer, a material, a machine.
            $scan = $scanner->everywhere($user, TableScanner::keywords((string) ($params['keyword'] ?? '')));
            if ($scan !== null) {
                [$intent, $params] = [IntentRecognizer::INTENT_TABLE_SEARCH, ['tables' => $scan['tables'], 'keywords' => $scan['keywords']]];
            }
        }

        if ($intent === IntentRecognizer::INTENT_UNKNOWN && $guide === null) {
            $params['did_you_mean'] = array_column($suggester->suggest($question, $custom), 'intent');
            if ($params['did_you_mean'] === []) {
                $guide = $desk->closest($question);
            }
        }

        if ($guide !== null) {
            $data = null;
            $hasData = $guide['slugs'] !== [];
            $answer = $hasData ? $guideAnswer->compose($user, $question, $guide['slugs'], $guide['previous']) : $guideAnswer->choose($guide['near']);
            $nextSteps = $hasData ? $guideAnswer->followUps($user, $guide['slugs']) : [];
        } elseif ($intent === IntentRecognizer::INTENT_DATA_QUERY) {
            /** @var array{dataset: string, measure: string, group_by: list<string>, filters: array<string, string>, period: string, sort: 'asc'|'desc', limit: int} $params */
            $data = $runner->run($user, $params);
            $answer = $dataAnswer->compose($data);
            $hasData = $data['state'] === 'ok';
            $nextSteps = $hasData ? $dataAnswer->followUps($params) : [];
        } elseif ($scan !== null) {
            $data = null;
            $answer = $tableAnswer->compose($question, $scan);
            $hasData = $scan['rows'] !== [];
            $nextSteps = $tableAnswer->followUps($scan);
        } else {
            $data = $this->fetch($tools, $user, $intent, $params);
            $answer = $composer->compose($intent, $data, $params);
            $hasData = $this->hasData($intent, $data);
            $nextSteps = $followUps->for($intent, $params, $answer['trials'], $hasData);
        }
        // What the AI may reword: for data answers that includes the rows shown in the table.
        $facts = $answer['facts'] ?? $answer['text'];

        $interaction = $logger->record(
            $user,
            $question,
            ($intent === IntentRecognizer::INTENT_UNKNOWN || $routedIntent !== null) ? null : $intent,
            $answer['text'],
            app()->getLocale(),
            $request->validated('from') === null ? null : (int) $request->validated('from'),
            $routedIntent,
            in_array($intent, [IntentRecognizer::INTENT_UNKNOWN, IntentRecognizer::INTENT_SMALLTALK], true) ? null : $params,
        );

        // Kept server side (never trusted back from the client) so "Jelaskan lebih natural" rewrites exactly this answer.
        $canExplain = $hasData && $naturalizer->enabled() && ($scan !== null || $guide !== null || BotNaturalizer::explainable($intent));
        if ($canExplain) {
            Cache::put('bot-answer:'.$interaction->id, [
                'user_id' => $user->id,
                'text' => $facts,
                'people' => $this->peopleIn($data),
                'kind' => match (true) {
                    $guide !== null => InsightClient::KIND_GUIDE_ANSWER,
                    $scan !== null => InsightClient::KIND_TABLE_ANSWER,
                    default => InsightClient::KIND_BOT_ANSWER,
                },
            ], (int) config('ai.bot_natural.answer_ttl'));
        }

        return response()->json([
            'id' => $interaction->id,
            'intent' => $intent,
            'interpreted_by_ai' => $routedIntent !== null && $guide === null,
            'text' => $answer['text'],
            'trials' => $answer['trials'],
            'suggestions' => $answer['suggestions'],
            'table' => $answer['table'] ?? null,
            'follow_ups' => $nextSteps,
            'context' => $this->nextContext($intent, $params, $answer['trials'], $hasData, $context, $understoodAs, $question),
            'can_explain' => $canExplain,
            // A data answer already shows its numbers as bars; rewording them unasked would only repeat it.
            // Found rows are the opposite: only the AI reading them turns them into an answer.
            // A manual question in the words of the manual needs only the written steps; any other wording asks
            // something of its own, which the AI answers from the same guide.
            'auto_explain' => $canExplain && match (true) {
                $scan !== null => true,
                $guide !== null => (bool) config('ai.bot_natural.auto') && $guide['score'] < GuideLibrary::DIRECT,
                // A list that was asked for stays a list: a paragraph would drop the codes again.
                default => $intent !== IntentRecognizer::INTENT_DATA_QUERY && empty($params['detail'])
                    && (bool) config('ai.bot_natural.auto')
                    && mb_strlen($facts) <= (int) config('ai.bot_natural.auto_max_chars'),
            },
        ]);
    }

    /** @param  array<string, string>  $context */
    private function startForm(User $user, string $question, ChatForm $form, BotFormEngine $forms, BotInteractionLogger $logger, array $context): JsonResponse
    {
        $first = $forms->start($user, $form->key(), $question);
        $interaction = $logger->record($user, $question, IntentRecognizer::INTENT_START_FORM, $first['title'], app()->getLocale(), plan: ['form' => $form->key()]);

        return response()->json([
            'id' => $interaction->id,
            'intent' => IntentRecognizer::INTENT_START_FORM,
            'text' => __('bot_form.started', ['title' => $first['title']]),
            'trials' => [],
            'suggestions' => [],
            'context' => (object) $context,
            'form' => $first,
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
        $result = $naturalizer->rewrite($user, (string) $stored['text'], $people, app()->getLocale(), (string) ($stored['kind'] ?? InsightClient::KIND_BOT_ANSWER));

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
     * @param  array{trial_code?: string, fg_code?: string, data_question?: string, guide?: string, guide_question?: string, list?: string}  $previous
     * @return array{trial_code?: string, fg_code?: string, data_question?: string, guide?: string, guide_question?: string, list?: string}
     */
    private function nextContext(string $intent, array $params, array $trials, bool $hasData, array $previous, ?string $understoodAs, string $question): array
    {
        if (! $hasData) {
            return $previous;
        }
        unset($previous['list']);
        // "Kalau ...?" continues the newest subject only: the manual or the data, never both.
        if ($intent === IntentRecognizer::INTENT_HOW_TO) {
            unset($previous['data_question']);

            // "Siapa yang boleh?" says nothing by itself: the question that named the topic stays the subject.
            $same = ($previous['guide'] ?? null) === $params['topic'] && isset($previous['guide_question']);

            return [...$previous, 'guide' => (string) $params['topic'], 'guide_question' => $same ? $previous['guide_question'] : mb_substr($question, 0, 250)];
        }
        unset($previous['guide'], $previous['guide_question']);

        if ($intent === IntentRecognizer::INTENT_MY_QUEUE) {
            unset($previous['data_question']);

            return [...$previous, 'list' => $intent];
        }

        return match ($intent) {
            IntentRecognizer::INTENT_TRIAL_STATUS, IntentRecognizer::INTENT_TRIAL_NOT_OK, IntentRecognizer::INTENT_TRIAL_REVIEWS => isset($trials[0])
                ? [...$previous, 'trial_code' => $trials[0]['trial_code']]
                : $previous,
            IntentRecognizer::INTENT_DATA_QUERY => [...$previous, 'data_question' => mb_substr((string) $understoodAs, 0, 250)],
            IntentRecognizer::INTENT_FG_READINESS => [...$previous, 'fg_code' => (string) ($params['fg_code'] ?? '')],
            default => $previous,
        };
    }

    /** Thumbs up/down on one's own answer; someone else's row is a 404, same as a missing one. */
    public function rate(RateBotRequest $request, AiBotInteraction $interaction, BotInteractionLogger $logger, BotMemory $memory): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $feedback = (int) $request->validated('feedback');
        abort_unless($logger->rate($user, $interaction, $feedback), 404);

        // A disliked answer that came from memory is forgotten at once, not only at the nightly run.
        if ($feedback === -1 && $memory->ready()) {
            $learned = AiBotMemory::query()->where('question_key', BotMemory::key($interaction->question))->where('status', AiBotMemory::STATUS_ACTIVE)->first();
            if ($learned !== null) {
                BotLearner::revoke($learned, 'downvoted');
            }
        }

        return response()->json(['ok' => true]);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>|null
     */
    private function fetch(TrialBotTools $tools, User $user, string $intent, array $params): ?array
    {
        return match ($intent) {
            IntentRecognizer::INTENT_MY_QUEUE => $tools->myQueue($user, ! empty($params['detail'])),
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
