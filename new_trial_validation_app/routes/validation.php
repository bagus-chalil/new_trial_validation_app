<?php

use App\Http\Controllers\ValidationAssessmentController;
use App\Http\Controllers\ValidationCaseAlignmentController;
use App\Http\Controllers\ValidationCaseImprovementController;
use App\Http\Controllers\ValidationCaseNumberController;
use App\Http\Controllers\ValidationCaseToolingController;
use App\Http\Controllers\ValidationFase3Controller;
use App\Http\Controllers\ValidationFeedbackLoopController;
use App\Http\Controllers\ValidationImController;
use App\Http\Controllers\ValidationImMasterController;
use App\Http\Controllers\ValidationImRevisionController;
use App\Http\Controllers\ValidationJourneyCommentController;
use App\Http\Controllers\ValidationJourneyController;
use App\Http\Controllers\ValidationJourneyDocumentController;
use App\Http\Controllers\ValidationLineConfigurationController;
use App\Http\Controllers\ValidationMeetingController;
use App\Http\Controllers\ValidationOverviewController;
use App\Http\Controllers\ValidationPlanController;
use App\Http\Controllers\ValidationQcoController;
use App\Http\Controllers\ValidationQcoFormController;
use App\Http\Controllers\ValidationReadinessController;
use App\Http\Controllers\ValidationRiskAssessmentController;
use Illuminate\Support\Facades\Route;

// Trial Validation v2.0: Product Journey per Case.
Route::middleware(['auth', 'verified'])->prefix('journey')->as('journey.')->group(function () {
    Route::get('/', [ValidationJourneyController::class, 'index'])->name('index');
    Route::get('{case}', [ValidationJourneyController::class, 'show'])->whereNumber('case')->name('show');
    Route::get('{case}/pdf', [ValidationJourneyController::class, 'pdf'])->whereNumber('case')->name('pdf');
    Route::post('{case}/toolings', [ValidationCaseToolingController::class, 'store'])->whereNumber('case')->name('toolings.store');
    Route::get('{case}/toolings/{tooling}/preview', [ValidationCaseToolingController::class, 'preview'])
        ->whereNumber('case')->whereNumber('tooling')->name('toolings.preview');
    Route::delete('{case}/toolings/{tooling}', [ValidationCaseToolingController::class, 'destroy'])
        ->whereNumber('case')->whereNumber('tooling')->name('toolings.destroy');
    Route::post('{case}/improvements', [ValidationCaseImprovementController::class, 'store'])->whereNumber('case')->name('improvements.store');
    Route::delete('{case}/improvements/{improvement}', [ValidationCaseImprovementController::class, 'destroy'])
        ->whereNumber('case')->whereNumber('improvement')->name('improvements.destroy');
    Route::post('{case}/numbers', [ValidationCaseNumberController::class, 'store'])->whereNumber('case')->name('numbers.store');
    Route::delete('{case}/numbers/{kind}/{number}', [ValidationCaseNumberController::class, 'destroy'])
        ->whereNumber('case')->whereNumber('number')->whereIn('kind', ['qco', 'im'])->name('numbers.destroy');
    Route::put('{case}/classification', [ValidationCaseAlignmentController::class, 'classify'])->whereNumber('case')->name('classification.update');
    Route::post('{case}/fg/verify', [ValidationCaseAlignmentController::class, 'verifyFg'])->whereNumber('case')->name('fg.verify');
    Route::post('{case}/trials/{trial}/client-approval', [ValidationJourneyController::class, 'clientApproval'])
        ->whereNumber('case')->whereNumber('trial')->name('client-approval');
    Route::put('{case}/trials/{trial}/reason', [ValidationFase3Controller::class, 'reason'])
        ->whereNumber('case')->whereNumber('trial')->name('reason.update');
    Route::put('{case}/status', [ValidationFase3Controller::class, 'status'])->whereNumber('case')->name('status.update');

    // Formula Confirmation / NPD Confirmation documents that open a Journey.
    Route::post('{case}/documents', [ValidationJourneyDocumentController::class, 'store'])->whereNumber('case')->name('documents.store');
    Route::get('{case}/documents/{document}', [ValidationJourneyDocumentController::class, 'show'])
        ->whereNumber('case')->whereNumber('document')->name('documents.show');
    Route::delete('{case}/documents/{document}', [ValidationJourneyDocumentController::class, 'destroy'])
        ->whereNumber('case')->whereNumber('document')->name('documents.destroy');

    // Product Journey phase 5: cross-department comments.
    Route::post('{case}/comments', [ValidationJourneyCommentController::class, 'store'])->whereNumber('case')->name('comments.store');

    // Product Journey phase 2: Risk Assessment (QCO Light).
    Route::post('{case}/risk-assessment', [ValidationRiskAssessmentController::class, 'start'])->whereNumber('case')->name('risk.start');
    Route::put('{case}/risk-assessment/depts/{dept}', [ValidationRiskAssessmentController::class, 'save'])
        ->whereNumber('case')->whereIn('dept', ['prni', 'rni_formulator', 'rni_ct', 'pie'])->name('risk.save');
    Route::put('{case}/risk-assessment/depts/{dept}/recommendation', [ValidationRiskAssessmentController::class, 'adjust'])
        ->whereNumber('case')->whereIn('dept', ['prni', 'rni_formulator', 'rni_ct', 'pie'])->name('risk.adjust');
    Route::post('{case}/risk-assessment/depts/{dept}/ai-history', [ValidationRiskAssessmentController::class, 'aiHistory'])
        ->whereNumber('case')->whereIn('dept', ['prni', 'rni_formulator', 'rni_ct', 'pie'])->middleware('throttle:6,1')->name('risk.ai-history');
    Route::post('{case}/risk-assessment/ai-history/{draft}/rate', [ValidationRiskAssessmentController::class, 'rateAiHistory'])
        ->whereNumber('case')->whereNumber('draft')->middleware('throttle:30,1')->name('risk.ai-history.rate');
    Route::post('{case}/risk-assessment/confirm', [ValidationRiskAssessmentController::class, 'confirm'])->whereNumber('case')->name('risk.confirm');
    Route::post('{case}/risk-assessment/change', [ValidationRiskAssessmentController::class, 'change'])->whereNumber('case')->name('risk.change');
    Route::post('{case}/risk-assessment/reopen', [ValidationRiskAssessmentController::class, 'reopen'])->whereNumber('case')->name('risk.reopen');

    // Tahap 9: conditional quality feedback loop (IPC deviation -> assessment -> improvement -> revalidation -> IM revision).
    Route::post('{case}/feedback-loops', [ValidationFeedbackLoopController::class, 'store'])->whereNumber('case')->name('loops.store');
    Route::put('{case}/feedback-loops/{loop}/steps/{step}', [ValidationFeedbackLoopController::class, 'step'])
        ->whereNumber('case')->whereNumber('loop')->whereIn('step', ['assessment', 'improvement', 'revalidation', 'im_revision'])->name('loops.step');
    Route::post('{case}/feedback-loops/{loop}/close', [ValidationFeedbackLoopController::class, 'close'])
        ->whereNumber('case')->whereNumber('loop')->name('loops.close');
    // AI draft (advice text only, never writes): needs the Vision Service, see config ai.insights.
    Route::post('{case}/feedback-loops/{loop}/ai-draft', [ValidationFeedbackLoopController::class, 'aiDraft'])
        ->whereNumber('case')->whereNumber('loop')->middleware('throttle:6,1')->name('loops.ai-draft');
    Route::post('{case}/feedback-loops/{loop}/ai-draft/{draft}/rate', [ValidationFeedbackLoopController::class, 'rateAiDraft'])
        ->whereNumber('case')->whereNumber('loop')->whereNumber('draft')->middleware('throttle:30,1')->name('loops.ai-draft.rate');
});

// Trial Validation v2.0 Tahap 2: Validation Assessment register and weekly Validation Plan.
Route::middleware(['auth', 'verified'])->prefix('validation')->as('validation.')->group(function () {
    Route::get('assessments', [ValidationAssessmentController::class, 'index'])->name('assessments.index');
    Route::post('assessments', [ValidationAssessmentController::class, 'store'])->name('assessments.store');
    Route::put('assessments/{assessment}', [ValidationAssessmentController::class, 'update'])->whereNumber('assessment')->name('assessments.update');
    Route::delete('assessments/{assessment}', [ValidationAssessmentController::class, 'destroy'])->whereNumber('assessment')->name('assessments.destroy');

    // Tahap 8a: improve-next-batch list and Improvement before/after evaluation.
    Route::get('fg-search', [ValidationFase3Controller::class, 'fgSearch'])->name('fg.search');
    Route::post('fg-resolve', [ValidationFase3Controller::class, 'fgResolve'])->middleware('throttle:60,1')->name('fg.resolve');
    Route::get('fg/{fg}', [ValidationFase3Controller::class, 'fgDetail'])->where('fg', '[^/]+')->name('fg.detail');
    Route::get('improve-next', [ValidationFase3Controller::class, 'improveNext'])->name('improve-next.index');
    Route::put('improvements/{improvement}/evaluation', [ValidationFase3Controller::class, 'evaluation'])
        ->whereNumber('improvement')->name('improvements.evaluation');

    // Tahap 9: product readiness matrix per FG (PIE / Trial / IM / IPC).
    // Product Journey phase 3: Meeting by Exception.
    Route::get('meeting', [ValidationMeetingController::class, 'index'])->name('meeting.index');
    Route::post('meeting/ai-summary', [ValidationMeetingController::class, 'aiSummary'])->middleware('throttle:6,1')->name('meeting.ai-summary');
    Route::post('meeting/ai-summary/{draft}/rate', [ValidationMeetingController::class, 'rateAiSummary'])
        ->whereNumber('draft')->middleware('throttle:30,1')->name('meeting.ai-summary.rate');

    Route::get('readiness', [ValidationReadinessController::class, 'index'])->name('readiness.index');
    Route::get('overview', [ValidationOverviewController::class, 'index'])->name('overview.index');
    Route::post('overview/summary', [ValidationOverviewController::class, 'summary'])
        ->middleware('throttle:6,1')->name('overview.summary');

    Route::get('line-configuration', [ValidationLineConfigurationController::class, 'index'])->name('line-configuration.index');

    Route::get('plans', [ValidationPlanController::class, 'index'])->name('plans.index');
    Route::get('plans/export', [ValidationPlanController::class, 'export'])->name('plans.export');
    Route::get('plans/pdf', [ValidationPlanController::class, 'pdf'])->name('plans.pdf');
    Route::post('plans', [ValidationPlanController::class, 'store'])->name('plans.store');
    Route::post('plans/{plan}/confirm', [ValidationPlanController::class, 'confirm'])->whereNumber('plan')->name('plans.confirm');
    Route::post('plans/{plan}/reason', [ValidationPlanController::class, 'reason'])->whereNumber('plan')->name('plans.reason');
    Route::post('plans/{plan}/cancel', [ValidationPlanController::class, 'cancel'])->whereNumber('plan')->name('plans.cancel');

    // Tahap 3: QCO (PRNI) and IM (QA) number registers.
    Route::get('qco', [ValidationQcoController::class, 'index'])->name('qco.index');
    Route::post('qco', [ValidationQcoController::class, 'store'])->name('qco.store');
    // Product Journey phase 9: QCO form (NPD) that starts a Journey; QA fills it.
    Route::get('qco-forms/create', [ValidationQcoFormController::class, 'create'])->name('qco-forms.create');
    Route::post('qco-forms', [ValidationQcoFormController::class, 'store'])->name('qco-forms.store');
    Route::get('qco-forms/{form}', [ValidationQcoFormController::class, 'show'])->whereNumber('form')->name('qco-forms.show');
    Route::put('qco-forms/{form}', [ValidationQcoFormController::class, 'update'])->whereNumber('form')->name('qco-forms.update');
    Route::post('qco/{qco}/void', [ValidationQcoController::class, 'void'])->whereNumber('qco')->name('qco.void');

    Route::get('im', [ValidationImController::class, 'index'])->name('im.index');
    Route::post('im', [ValidationImController::class, 'store'])->name('im.store');
    Route::post('im/brands', [ValidationImController::class, 'storeBrand'])->name('im.brands.store');
    Route::post('im/{im}/revise', [ValidationImController::class, 'revise'])->whereNumber('im')->name('im.revise');
    Route::post('im/{im}/void', [ValidationImController::class, 'void'])->whereNumber('im')->name('im.void');

    // Tahap 6: IM master owned by QA (one per FG Code, N revisions, QA approval).
    Route::get('im-masters', [ValidationImMasterController::class, 'index'])->name('im-masters.index');
    Route::post('im-masters', [ValidationImMasterController::class, 'store'])->name('im-masters.store');
    Route::get('im-masters/{master}', [ValidationImMasterController::class, 'show'])->whereNumber('master')->name('im-masters.show');
    Route::post('im-masters/{master}/revisions', [ValidationImMasterController::class, 'revisionStore'])->whereNumber('master')->name('im-masters.revisions.store');

    Route::get('im-revisions/{revision}', [ValidationImRevisionController::class, 'show'])->whereNumber('revision')->name('im-revisions.show');
    Route::put('im-revisions/{revision}', [ValidationImRevisionController::class, 'update'])->whereNumber('revision')->name('im-revisions.update');
    // AI draft (advice text only, never writes to the worksheet): needs the Vision Service, see config ai.insights.
    Route::post('im-revisions/{revision}/ai-draft', [ValidationImRevisionController::class, 'aiDraft'])
        ->whereNumber('revision')->middleware('throttle:6,1')->name('im-revisions.ai-draft');
    Route::post('im-revisions/{revision}/ai-draft/{draft}/rate', [ValidationImRevisionController::class, 'rateAiDraft'])
        ->whereNumber('revision')->whereNumber('draft')->middleware('throttle:30,1')->name('im-revisions.ai-draft.rate');
    Route::delete('im-revisions/{revision}', [ValidationImRevisionController::class, 'destroy'])->whereNumber('revision')->name('im-revisions.destroy');
    Route::post('im-revisions/{revision}/submit', [ValidationImRevisionController::class, 'submit'])->whereNumber('revision')->name('im-revisions.submit');
    Route::post('im-revisions/{revision}/decision', [ValidationImRevisionController::class, 'decide'])->whereNumber('revision')->name('im-revisions.decision');
    Route::post('im-signoffs/{signoff}/acknowledge', [ValidationImRevisionController::class, 'acknowledge'])->whereNumber('signoff')->name('im-signoffs.acknowledge');
    Route::post('im-signoffs/{signoff}/review', [ValidationImRevisionController::class, 'review'])->whereNumber('signoff')->name('im-signoffs.review');
    Route::post('im-revisions/{revision}/files', [ValidationImRevisionController::class, 'fileStore'])->whereNumber('revision')->name('im-revisions.files.store');
    Route::delete('im-revisions/{revision}/files/{file}', [ValidationImRevisionController::class, 'fileDestroy'])
        ->whereNumber('revision')->whereNumber('file')->name('im-revisions.files.destroy');
    Route::get('im-revisions/{revision}/files/{file}', [ValidationImRevisionController::class, 'fileShow'])
        ->whereNumber('revision')->whereNumber('file')->name('im-revisions.files.show');
    Route::get('im-revisions/{revision}/pdf', [ValidationImRevisionController::class, 'pdf'])->whereNumber('revision')->name('im-revisions.pdf');
});
