<?php

use App\Http\Controllers\BotController;
use App\Http\Controllers\BotFormController;
use App\Http\Controllers\FormAssistController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'throttle:40,1'])->group(function () {
    Route::post('ai/polish-text', [FormAssistController::class, 'polish'])->middleware('throttle:12,1,ai-polish')->name('ai.polish-text');
    Route::post('bot/ask', [BotController::class, 'ask'])->name('bot.ask');
    Route::post('bot/{interaction}/rate', [BotController::class, 'rate'])->whereNumber('interaction')->name('bot.rate');
    Route::post('bot/{interaction}/explain', [BotController::class, 'explain'])->whereNumber('interaction')->middleware('throttle:20,1,bot-explain')->name('bot.explain');
});

// Its own counter (third throttle argument): filling in a form is many short steps.
Route::post('bot/form', BotFormController::class)->middleware(['auth', 'verified', 'throttle:60,1,bot-form'])->name('bot.form');
