<?php

use App\Http\Controllers\MasterDataController;
use Illuminate\Support\Facades\Route;

// Central FG / Bulk / Packaging Material master (v2.0 Tahap M).
Route::middleware(['auth'])->prefix('master-data')->as('master-data.')->group(function () {
    Route::get('/', [MasterDataController::class, 'index'])->name('index');
    Route::post('finished-goods', [MasterDataController::class, 'storeFinishedGood'])->name('fg.store');
    Route::post('bulks', [MasterDataController::class, 'storeBulk'])->name('bulk.store');
    Route::post('packaging-materials', [MasterDataController::class, 'storePackagingMaterial'])->name('pm.store');
    Route::post('{entity}/{id}/toggle-active', [MasterDataController::class, 'toggleActive'])
        ->whereIn('entity', ['fg', 'bulk', 'pm'])->whereNumber('id')->name('toggle-active');
});
