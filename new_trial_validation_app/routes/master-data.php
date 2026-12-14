<?php

use App\Http\Controllers\CustomerBrandController;
use App\Http\Controllers\MasterDataController;
use Illuminate\Support\Facades\Route;

// Central FG / Bulk / Packaging Material master (v2.0 Tahap M).
Route::middleware(['auth'])->prefix('master-data')->as('master-data.')->group(function () {
    Route::get('/', [MasterDataController::class, 'index'])->name('index');
    Route::get('pm-search', [MasterDataController::class, 'pmSearch'])->name('pm.search');
    Route::get('bulk-search', [MasterDataController::class, 'bulkSearch'])->name('bulk.search');
    Route::post('bulk-quick', [MasterDataController::class, 'quickBulk'])->middleware('throttle:60,1')->name('bulk.quick');
    Route::get('customers', [CustomerBrandController::class, 'index'])->name('customers.index');
    Route::post('customers', [CustomerBrandController::class, 'store'])->name('customers.store');
    Route::post('customers/{customer}/brands', [CustomerBrandController::class, 'storeBrand'])->whereNumber('customer')->name('customers.brands.store');
    Route::post('customers/{customer}/toggle-active', [CustomerBrandController::class, 'toggleActive'])->whereNumber('customer')->name('customers.toggle-active');
    Route::post('finished-goods', [MasterDataController::class, 'storeFinishedGood'])->name('fg.store');
    Route::post('bulks', [MasterDataController::class, 'storeBulk'])->name('bulk.store');
    Route::post('packaging-materials', [MasterDataController::class, 'storePackagingMaterial'])->name('pm.store');
    Route::post('{entity}/{id}/toggle-active', [MasterDataController::class, 'toggleActive'])
        ->whereIn('entity', ['fg', 'bulk', 'pm'])->whereNumber('id')->name('toggle-active');
});
