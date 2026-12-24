<?php

namespace App\Services\Ai\Bot;

/**
 * Clickable next steps shown under an answer: either a ready question (sent back to the bot) or a deep link
 * to the page the answer came from. Labels come from lang/ai.php; no policies or queries here.
 *
 * @phpstan-type FollowUp array{type: 'ask', label: string, question: string}|array{type: 'link', label: string, href: string}
 */
class BotFollowUps
{
    /**
     * @param  array<string, mixed>  $params  recognizer / router params
     * @param  array<int, array{id:int, trial_code:string}>  $trials  trials mentioned by the answer
     * @return list<FollowUp>
     */
    public function for(string $intent, array $params, array $trials, bool $hasData): array
    {
        if (! $hasData) {
            return [];
        }

        $code = (string) ($params['trial_code'] ?? ($trials[0]['trial_code'] ?? ''));
        $fg = (string) ($params['fg_code'] ?? '');
        $out = [];

        switch ($intent) {
            case IntentRecognizer::INTENT_TRIAL_STATUS:
                $out[] = $this->ask('trial_not_ok', $code);
                $out[] = $this->ask('trial_reviews', $code);
                $out[] = $this->trialLink($trials);
                break;
            case IntentRecognizer::INTENT_TRIAL_NOT_OK:
                $out[] = $this->ask('trial_status', $code);
                $out[] = $this->ask('trial_reviews', $code);
                $out[] = $this->trialLink($trials);
                break;
            case IntentRecognizer::INTENT_TRIAL_REVIEWS:
                $out[] = $this->ask('trial_status', $code);
                $out[] = $this->ask('trial_not_ok', $code);
                $out[] = $this->trialLink($trials);
                break;
            case IntentRecognizer::INTENT_FG_READINESS:
                $out[] = $this->link('readiness', route('validation.readiness.index', ['q' => $fg], false));
                $out[] = $this->ask('im_not_effective');
                $out[] = $this->link('overview', route('validation.overview.index', [], false));
                break;
            case IntentRecognizer::INTENT_IM_NOT_EFFECTIVE:
                $out[] = $this->ask('ipc_without_im');
                $out[] = $this->link('readiness', route('validation.readiness.index', [], false));
                break;
            case IntentRecognizer::INTENT_JOURNEY_STATUS:
                $out[] = $this->link('readiness', route('validation.readiness.index', ['q' => $fg], false));
                $out[] = $this->ask('im_not_effective');
                break;
            case IntentRecognizer::INTENT_QUALITY_OVERVIEW:
                $out[] = $this->ask('ipc_without_im');
                $out[] = $this->link('overview', route('validation.overview.index', [], false));
                $out[] = $this->link('readiness', route('validation.readiness.index', [], false));
                break;
            case IntentRecognizer::INTENT_IPC_WITHOUT_IM:
                $out[] = $this->ask('quality_overview');
                $out[] = $this->link('readiness', route('validation.readiness.index', [], false));
                break;
            case IntentRecognizer::INTENT_PROCESS_WATCH:
                $out[] = $this->ask('stuck_trials');
                $out[] = $this->link('overview', route('validation.overview.index', [], false));
                break;
            case IntentRecognizer::INTENT_STUCK_TRIALS:
                $out[] = $this->ask('process_watch');
                $out[] = $this->ask('step_duration');
                break;
            case IntentRecognizer::INTENT_MY_QUEUE:
                $out[] = empty($params['detail']) ? $this->ask('my_queue_detail') : null;
                $out[] = $this->ask('stuck_trials');
                break;
            default:
                break;
        }

        return array_values(array_filter($out));
    }

    /** @return array{type: 'ask', label: string, question: string}|null */
    private function ask(string $key, string $code = ''): ?array
    {
        if (in_array($key, ['trial_status', 'trial_not_ok', 'trial_reviews'], true) && $code === '') {
            return null;
        }

        return [
            'type' => 'ask',
            'label' => __('ai.followups.ask.'.$key),
            'question' => __('ai.followups.questions.'.$key, ['code' => $code]),
        ];
    }

    /** @return array{type: 'link', label: string, href: string} */
    private function link(string $key, string $href): array
    {
        return ['type' => 'link', 'label' => __('ai.followups.link.'.$key), 'href' => $href];
    }

    /**
     * @param  array<int, array{id:int, trial_code:string}>  $trials
     * @return array{type: 'link', label: string, href: string}|null
     */
    private function trialLink(array $trials): ?array
    {
        return isset($trials[0]) ? $this->link('report', route('trials.report.show', $trials[0]['id'], false)) : null;
    }
}
