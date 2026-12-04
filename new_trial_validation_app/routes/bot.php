<?php

use App\Http\Controllers\BotController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'throttle:20,1'])->group(function () {
    Route::post('bot/ask', [BotController::class, 'ask'])->name('bot.ask');
    Route::post('bot/{interaction}/rate', [BotController::class, 'rate'])->whereNumber('interaction')->name('bot.rate');
    Route::post('bot/{interaction}/explain', [BotController::class, 'explain'])->whereNumber('interaction')->middleware('throttle:10,1')->name('bot.explain');
});
