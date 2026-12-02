<?php

use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\ApprovalQueueController;
use App\Http\Controllers\BatchArchiveController;
use App\Http\Controllers\BatchLabelScanController;
use App\Http\Controllers\FillingCheckController;
use App\Http\Controllers\FinishedCheckController;
use App\Http\Controllers\ImRuleController;
use App\Http\Controllers\IpcBatchController;
use App\Http\Controllers\LineStatusController;
use App\Http\Controllers\PackingCheckController;
use App\Http\Controllers\PrintController;
use App\Http\Controllers\RoundCorrectionController;
use App\Http\Controllers\StartupCheckController;
use App\Http\Controllers\StartupInspectionController;
use App\Http\Controllers\VerificationController;
use App\Models\IpcApproval;
use App\Models\IpcBatch;
use App\Models\IpcReportDocument;
use Illuminate\Support\Facades\Route;

// Public — deliberately outside the `auth` group. This is what a printed report's verification
// QR code links to (see App\Services\Verification\VerificationQrCode), so it must be reachable
// without a login.
Route::get('verify/{batch}/{stage}', [VerificationController::class, 'show'])
    ->whereIn('stage', [...IpcApproval::STAGES, IpcApproval::LEGACY_STAGE_FILLING_PACKING])
    ->name('verify.show');

// Public line-status page (QR posted at each line) — outside `auth` on purpose, token-protected.
Route::get('line/{token}', [LineStatusController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{20,40}')
    ->middleware('throttle:60,1')
    ->name('line-status.show');

// Public whole-board Monitor Line (TV / wall display), same idea: no login, one board token.
Route::get('monitor/{token}', [LineStatusController::class, 'board'])
    ->where('token', '[A-Za-z0-9]{20,60}')
    ->middleware('throttle:120,1')
    ->name('line-monitor.public');

Route::middleware(['auth'])->group(function () {
    Route::get('monitor-line', [LineStatusController::class, 'monitor'])->name('line-monitor');
    Route::get('monitor-line/qr', [LineStatusController::class, 'boardQr'])->name('line-monitor.qr');
    Route::post('monitor-line/token', [LineStatusController::class, 'regenerateBoardToken'])
        ->middleware('can:manage-master')
        ->name('line-monitor.regenerate-token');
    Route::get('lines/{masterLine}/qr', [LineStatusController::class, 'qr'])->name('master-lines.qr');

    Route::get('batches', [IpcBatchController::class, 'index'])->name('batches.index');
    // Only Staff/Admin open batches (IpcBatchPolicy::create) — not Approver.
    Route::get('batches/create', [IpcBatchController::class, 'create'])->middleware('can:create,'.IpcBatch::class)->name('batches.create');
    Route::post('batches/label-scan', [BatchLabelScanController::class, 'scan'])->middleware('can:create,'.IpcBatch::class)->name('batches.label-scan');
    Route::delete('batches/label-scan/{scanId}', [BatchLabelScanController::class, 'discard'])->middleware('can:create,'.IpcBatch::class)->whereUuid('scanId')->name('batches.label-scan.discard');
    Route::post('batches', [IpcBatchController::class, 'store'])->middleware('can:create,'.IpcBatch::class)->name('batches.store');
    Route::get('batches/{batch}', [IpcBatchController::class, 'show'])->middleware('can:view,batch')->name('batches.show');
    // IM rule outcomes (v2.0 Tahap 7c): Approver L1 / Admin only, checked in the controller.
    Route::post('batches/{batch}/im-rules/{rule}/confirm', [ImRuleController::class, 'confirm'])->middleware('can:view,batch')->name('im-rules.confirm');
    Route::post('batches/{batch}/im-disposition', [ImRuleController::class, 'disposition'])->middleware('can:view,batch')->name('im-rules.disposition');

    // Archive + delete (soft, restorable from the Recycle Bin) — Admin only, same as the
    // Recycle Bin itself, so whoever can delete a batch can also bring it back.
    Route::middleware('can:manage-master')->group(function () {
        Route::delete('batches/{batch}', [IpcBatchController::class, 'destroy'])->name('batches.destroy');

        Route::get('archive', [BatchArchiveController::class, 'index'])->name('archive.index');
        Route::post('batches/{batch}/archive', [BatchArchiveController::class, 'store'])->name('archive.store');
        Route::delete('batches/{batch}/archive', [BatchArchiveController::class, 'destroy'])->name('archive.destroy');
    });

    Route::get('batches/{batch}/startup-check', [StartupCheckController::class, 'edit'])->middleware('can:update,batch')->name('startup-check.edit');
    Route::put('batches/{batch}/startup-check', [StartupCheckController::class, 'update'])
        ->middleware('can:update,batch')
        ->name('startup-check.update');
    Route::post('batches/{batch}/startup-check/photo/{field}', [StartupCheckController::class, 'uploadPhoto'])
        ->whereIn('field', StartupCheckController::PHOTO_FIELDS)
        ->middleware('can:update,batch')
        ->name('startup-check.photo');
    Route::delete('batches/{batch}/startup-check/photo/{attachment}', [StartupCheckController::class, 'deletePhoto'])
        ->whereNumber('attachment')
        ->middleware('can:update,batch')
        ->name('startup-check.photo.delete');

    Route::get('batches/{batch}/startup-inspection', [StartupInspectionController::class, 'edit'])->middleware('can:update,batch')->name('startup-inspection.edit');
    Route::put('batches/{batch}/startup-inspection', [StartupInspectionController::class, 'update'])
        ->middleware('can:update,batch')
        ->name('startup-inspection.update');
    Route::put('batches/{batch}/startup-inspection/master-box', [StartupInspectionController::class, 'updateMasterBox'])
        ->middleware('can:update,batch')
        ->name('startup-inspection.master-box');

    Route::get('batches/{batch}/filling-check', [FillingCheckController::class, 'edit'])->middleware('can:update,batch')->name('filling-check.edit');
    Route::put('batches/{batch}/filling-check', [FillingCheckController::class, 'update'])
        ->middleware('can:update,batch')
        ->name('filling-check.update');
    Route::post('batches/{batch}/filling-check/complete', [FillingCheckController::class, 'complete'])
        ->middleware('can:update,batch')
        ->name('filling-check.complete');
    Route::post('batches/{batch}/filling-check/photo/{field}', [FillingCheckController::class, 'uploadPhoto'])
        ->whereIn('field', FillingCheckController::PHOTO_FIELDS)
        ->middleware('can:update,batch')
        ->name('filling-check.photo');

    Route::get('batches/{batch}/packing-check', [PackingCheckController::class, 'edit'])->middleware('can:update,batch')->name('packing-check.edit');
    Route::put('batches/{batch}/packing-check', [PackingCheckController::class, 'update'])
        ->middleware('can:update,batch')
        ->name('packing-check.update');
    Route::post('batches/{batch}/packing-check/complete', [PackingCheckController::class, 'complete'])
        ->middleware('can:update,batch')
        ->name('packing-check.complete');
    Route::post('batches/{batch}/packing-check/photo/{field}', [PackingCheckController::class, 'uploadPhoto'])
        ->whereIn('field', PackingCheckController::PHOTO_FIELDS)
        ->middleware('can:update,batch')
        ->name('packing-check.photo');

    Route::get('batches/{batch}/finished-check', [FinishedCheckController::class, 'edit'])->middleware('can:viewFinished,batch')->name('finished-check.edit');
    Route::put('batches/{batch}/finished-check', [FinishedCheckController::class, 'update'])
        ->middleware('can:update,batch')
        ->name('finished-check.update');
    Route::post('batches/{batch}/finished-check/complete', [FinishedCheckController::class, 'complete'])
        ->middleware('can:update,batch')
        ->name('finished-check.complete');
    Route::post('batches/{batch}/finished-check/photo/{field}', [FinishedCheckController::class, 'uploadPhoto'])
        ->whereIn('field', FinishedCheckController::PHOTO_FIELDS)
        ->middleware('can:update,batch')
        ->name('finished-check.photo');
    Route::delete('batches/{batch}/finished-check/photo/{attachment}', [FinishedCheckController::class, 'deletePhoto'])
        ->whereNumber('attachment')
        ->middleware('can:update,batch')
        ->name('finished-check.photo.delete');

    Route::post('batches/{batch}/corrections', [RoundCorrectionController::class, 'store'])
        ->middleware('can:update,batch')
        ->name('corrections.store');
    Route::post('batches/{batch}/corrections/{correction}/photo/{field}', [RoundCorrectionController::class, 'photo'])
        ->whereNumber('correction')
        ->whereIn('field', PackingCheckController::PHOTO_FIELDS)
        ->middleware('can:update,batch')
        ->name('corrections.photo');
    Route::post('batches/{batch}/corrections/{correction}/cancel', [RoundCorrectionController::class, 'cancel'])
        ->whereNumber('correction')
        ->name('corrections.cancel');
    Route::get('batches/{batch}/corrections/{correction}', [RoundCorrectionController::class, 'edit'])
        ->whereNumber('correction')
        ->middleware('can:update,batch')
        ->name('corrections.edit');
    Route::put('batches/{batch}/corrections/{correction}', [RoundCorrectionController::class, 'update'])
        ->whereNumber('correction')
        ->middleware('can:update,batch')
        ->name('corrections.update');

    Route::middleware('can:approve-ipc')->group(function () {
        Route::get('approvals', [ApprovalQueueController::class, 'index'])->name('approvals.index');

        Route::get('batches/{batch}/approval', [ApprovalController::class, 'edit'])->name('approval.edit');
        Route::post('batches/{batch}/approval/summary', [ApprovalController::class, 'summary'])->middleware('throttle:6,1')->name('approval.summary');
        Route::get('batches/{batch}/approval/startup', [ApprovalController::class, 'startup'])->name('approval.startup');
        Route::get('batches/{batch}/approval/filling', [ApprovalController::class, 'filling'])->name('approval.filling');
        Route::get('batches/{batch}/approval/packing', [ApprovalController::class, 'packing'])->name('approval.packing');
        Route::get('batches/{batch}/approval/finished', [ApprovalController::class, 'finished'])->name('approval.finished');
        Route::get('batches/{batch}/approval/filling_packing_fg', [ApprovalController::class, 'fillpack'])->name('approval.fillpack');
        Route::put('batches/{batch}/approval/{stage}', [ApprovalController::class, 'update'])
            ->whereIn('stage', [...IpcApproval::STAGES, IpcReportDocument::KEY_FILLING_PACKING_FG])
            ->name('approval.update');
        Route::get('batches/{batch}/approval/{stage}/print', [ApprovalController::class, 'print'])
            ->whereIn('stage', [...IpcApproval::STAGES, IpcReportDocument::KEY_FILLING_PACKING_FG])
            ->name('approval.print');
    });

    Route::get('batches/{batch}/print', [PrintController::class, 'edit'])->middleware('can:print,batch')->name('print.edit');
    Route::get('batches/{batch}/print/startup', [PrintController::class, 'startup'])->middleware('can:print,batch')->name('print.startup');
    Route::get('batches/{batch}/print/filling', [PrintController::class, 'filling'])->middleware('can:print,batch')->name('print.filling');
    Route::get('batches/{batch}/print/packing', [PrintController::class, 'packing'])->middleware('can:print,batch')->name('print.packing');
    Route::get('batches/{batch}/print/finished', [PrintController::class, 'finished'])->middleware('can:print,batch')->name('print.finished');
    Route::get('batches/{batch}/print/{stage}/pdf', [PrintController::class, 'pdf'])
        ->whereIn('stage', [...IpcApproval::STAGES, IpcReportDocument::KEY_FILLING_PACKING_FG])
        ->middleware('can:print,batch')->name('print.pdf');
    Route::get('batches/{batch}/print/{stage}/preview', [PrintController::class, 'preview'])
        ->whereIn('stage', [...IpcApproval::STAGES, IpcReportDocument::KEY_FILLING_PACKING_FG])
        ->middleware('can:print,batch')->name('print.preview');
});
