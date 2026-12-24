<?php

namespace App\Console\Commands;

use App\Services\Ai\Bot\BotLearner;
use App\Services\Ai\Bot\BotMemory;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ai:bot-learn {--study=30 : How many still-unanswered questions the AI may read again}')]
#[Description('Nightly self-study of the chatbot: remember question wordings that proved right, forget the disliked ones. Writes only ai_bot_memories.')]
class AiBotLearn extends Command
{
    public function handle(BotLearner $learner, BotMemory $memory): int
    {
        if (! $memory->ready()) {
            $this->error('ai_bot_memories is missing; run the 2027_01_06_000001 migration first.');

            return self::FAILURE;
        }

        $stats = $learner->learn(max(0, (int) $this->option('study')));
        $this->info('Bot learning: '.json_encode($stats));

        return self::SUCCESS;
    }
}
