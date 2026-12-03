<?php

use App\Http\Controllers\Internal\MasterDataController;
use App\Http\Controllers\Internal\TrialStatusController;
use App\Http\Middleware\VerifyInternalApiToken;
use Illuminate\Support\Facades\Route;

// Server-to-server endpoints for sibling apps on the same host (not the future mobile /api/v1).
Route::prefix('internal')->middleware(VerifyInternalApiToken::class)->group(function () {
    Route::get('trial-status', [TrialStatusController::class, 'index'])->name('internal.trial-status');

    // Central FG master written by the IPC app (v2.0 Tahap M).
    Route::post('master-data/finished-goods', [MasterDataController::class, 'upsertFinishedGood'])->name('internal.master-data.fg.upsert');
    Route::post('master-data/finished-goods/batch', [MasterDataController::class, 'upsertFinishedGoodsBatch'])->name('internal.master-data.fg.batch');
});
