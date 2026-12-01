<?php

use App\Http\Controllers\ClientEventController;
use App\Http\Controllers\IpcReportDocumentController;
use App\Http\Controllers\MasterImportController;
use App\Http\Controllers\MasterLineController;
use App\Http\Controllers\MasterProductBulkCodeController;
use App\Http\Controllers\MasterProductController;
use App\Http\Controllers\MasterTestTypeController;
use App\Http\Controllers\RecycleBinController;
use App\Http\Controllers\TrialStatusReportController;
use App\Models\MasterImport;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:manage-master'])->prefix('masters')->group(function () {
    Route::get('lines', [MasterLineController::class, 'index'])->name('master-lines.index');
    // Lines are maintained in the Machine Master (new_trial_validation_app); IPC only syncs + links.
    Route::post('lines/sync', [MasterLineController::class, 'sync'])->middleware('throttle:6,1')->name('master-lines.sync');
    Route::patch('lines/{masterLine}/link', [MasterLineController::class, 'link'])->name('master-lines.link');

    Route::get('products', [MasterProductController::class, 'index'])->name('master-products.index');
    Route::get('products/template', [MasterProductController::class, 'template'])->name('master-products.template');
    Route::post('products', [MasterProductController::class, 'store'])->name('master-products.store');
    Route::post('products/sync', [MasterProductController::class, 'sync'])->middleware('throttle:6,1')->name('master-products.sync');
    Route::delete('products/{masterProduct}', [MasterProductController::class, 'destroy'])->name('master-products.destroy');

    Route::post('products/{masterProduct}/bulk-codes', [MasterProductBulkCodeController::class, 'store'])->name('master-product-bulk-codes.store');
    Route::delete('products/{masterProduct}/bulk-codes/{bulkCode}', [MasterProductBulkCodeController::class, 'destroy'])->name('master-product-bulk-codes.destroy');

    Route::get('trial-status', [TrialStatusReportController::class, 'index'])->name('trial-status.index');

    Route::get('test-types', [MasterTestTypeController::class, 'index'])->name('master-test-types.index');
    Route::post('test-types', [MasterTestTypeController::class, 'store'])->name('master-test-types.store');
    Route::delete('test-types/{masterTestType}', [MasterTestTypeController::class, 'destroy'])->name('master-test-types.destroy');

    Route::get('report-documents', [IpcReportDocumentController::class, 'index'])->name('report-documents.index');
    Route::put('report-documents/{ipcReportDocument}', [IpcReportDocumentController::class, 'update'])->name('report-documents.update');

    // Spreadsheet imports (JSON, polled by the import dialog). See MasterImportController.
    Route::post('imports/{type}', [MasterImportController::class, 'store'])->whereIn('type', MasterImport::UPLOADABLE_TYPES)->name('master-imports.store');
    Route::get('imports/latest/{type}', [MasterImportController::class, 'latest'])->whereIn('type', MasterImport::TYPES)->name('master-imports.latest');
    Route::get('imports/{masterImport}', [MasterImportController::class, 'show'])->name('master-imports.show');
    Route::post('imports/{masterImport}/commit', [MasterImportController::class, 'commit'])->name('master-imports.commit');
    Route::post('imports/{masterImport}/cancel', [MasterImportController::class, 'cancel'])->name('master-imports.cancel');
    Route::get('imports/{masterImport}/issues', [MasterImportController::class, 'issues'])->name('master-imports.issues');

    Route::get('recycle-bin', [RecycleBinController::class, 'index'])->name('recycle-bin.index');
    Route::patch('recycle-bin/batches/{id}/restore', [RecycleBinController::class, 'restoreBatch'])->name('recycle-bin.batches.restore');
    Route::patch('recycle-bin/products/{id}/restore', [RecycleBinController::class, 'restoreProduct'])->name('recycle-bin.products.restore');
    Route::patch('recycle-bin/lines/{id}/restore', [RecycleBinController::class, 'restoreLine'])->name('recycle-bin.lines.restore');
    Route::patch('recycle-bin/test-types/{id}/restore', [RecycleBinController::class, 'restoreTestType'])->name('recycle-bin.test-types.restore');

    Route::get('client-events', [ClientEventController::class, 'index'])->name('client-events.index');
    Route::post('client-events/resolve', [ClientEventController::class, 'resolve'])->name('client-events.resolve');
    Route::post('client-events/analyze', [ClientEventController::class, 'analyze'])->middleware('throttle:6,1')->name('client-events.analyze');
});
