<?php

use App\Http\Controllers\ImprovementController;
use App\Http\Controllers\ImprovementFileController;
use App\Http\Controllers\ImprovementReportController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectDashboardController;
use App\Http\Controllers\ProjectExportController;
use App\Http\Controllers\ProjectFileController;
use App\Http\Controllers\ProjectGanttController;
use App\Http\Controllers\ProjectMilestoneController;
use App\Http\Controllers\ProjectPurchaseOrderController;
use App\Http\Controllers\ProjectQuotationController;
use App\Http\Controllers\ProjectStageController;
use App\Http\Controllers\ProjectStageLinkController;
use App\Http\Controllers\ProjectStageTemplateController;
use App\Http\Controllers\ProjectStageTrialController;
use App\Http\Controllers\ProjectVendorController;
use App\Http\Controllers\ToolingController;
use App\Http\Controllers\ToolingFileController;
use App\Http\Controllers\ToolingReportController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->prefix('projects')->as('projects.')->group(function () {
    Route::get('/', [ProjectController::class, 'index'])->name('index');
    Route::get('create', [ProjectController::class, 'create'])->name('create');
    Route::post('/', [ProjectController::class, 'store'])->name('store');

    // CSV exports (legacy parity); declared before {project} routes.
    Route::prefix('export')->as('export.')->group(function () {
        Route::get('projects', [ProjectExportController::class, 'projects'])->name('projects');
        Route::get('stages', [ProjectExportController::class, 'stages'])->name('stages');
        Route::get('quotations', [ProjectExportController::class, 'quotations'])->name('quotations');
        Route::get('purchase-orders', [ProjectExportController::class, 'purchaseOrders'])->name('purchase-orders');
        Route::get('improvements', [ProjectExportController::class, 'improvements'])->name('improvements');
    });

    // Vendor contact book (pre-fills a PO); literal paths, declared before {project} routes.
    Route::get('vendors', [ProjectVendorController::class, 'index'])->name('vendors.index');
    Route::post('vendors', [ProjectVendorController::class, 'store'])->name('vendors.store');
    Route::put('vendors/{vendor}', [ProjectVendorController::class, 'update'])->whereNumber('vendor')->name('vendors.update');
    Route::delete('vendors/{vendor}', [ProjectVendorController::class, 'destroy'])->whereNumber('vendor')->name('vendors.destroy');

    // Cross-project Quotation & PO list; declared before {project} routes.
    Route::get('quotations', [ProjectQuotationController::class, 'index'])->name('quotations.index');

    // Purchase Order documents (FR.PRC.001.00); literal paths, declared before {project} routes.
    Route::prefix('purchase-orders')->as('purchase-orders.')->where(['purchaseOrder' => '[0-9]+'])->group(function () {
        Route::get('/', [ProjectPurchaseOrderController::class, 'index'])->name('index');
        Route::get('template', [ProjectPurchaseOrderController::class, 'template'])->name('template');
        Route::put('template', [ProjectPurchaseOrderController::class, 'updateTemplate'])->name('template.update');
        Route::get('{purchaseOrder}', [ProjectPurchaseOrderController::class, 'show'])->name('show');
        Route::get('{purchaseOrder}/pdf', [ProjectPurchaseOrderController::class, 'pdf'])->name('pdf');
        Route::get('{purchaseOrder}/word', [ProjectPurchaseOrderController::class, 'word'])->name('word');
        Route::get('{purchaseOrder}/edit', [ProjectPurchaseOrderController::class, 'edit'])->name('edit');
        Route::put('{purchaseOrder}', [ProjectPurchaseOrderController::class, 'update'])->name('update');
        Route::delete('{purchaseOrder}', [ProjectPurchaseOrderController::class, 'destroy'])->name('destroy');
    });

    // Colour per project category (Admin).
    Route::put('category-colors', [ProjectController::class, 'saveCategoryColors'])->name('category-colors.save');

    // "Kelola Template": the shared stage templates, saved as one list.
    Route::put('stage-templates', [ProjectStageTemplateController::class, 'saveAll'])->name('stage-templates.save');

    Route::get('dashboard', [ProjectDashboardController::class, 'index'])->name('dashboard');
    Route::get('gantt', [ProjectGanttController::class, 'index'])->name('gantt');

    Route::prefix('improvements')->as('improvements.')->where(['improvement' => '[0-9]+', 'file' => '[0-9]+'])->group(function () {
        Route::get('/', [ImprovementController::class, 'index'])->name('index');
        Route::post('/', [ImprovementController::class, 'store'])->name('store');
        Route::get('{improvement}', [ImprovementController::class, 'show'])->name('show');
        Route::put('{improvement}', [ImprovementController::class, 'update'])->name('update');
        Route::post('{improvement}/review', [ImprovementController::class, 'review'])->name('review');
        Route::post('{improvement}/convert', [ImprovementController::class, 'convert'])->name('convert');
        Route::post('{improvement}/close', [ImprovementController::class, 'close'])->name('close');
        Route::post('{improvement}/reject', [ImprovementController::class, 'reject'])->name('reject');
        Route::get('{improvement}/pdf', [ImprovementReportController::class, 'pdf'])->name('pdf');
        Route::get('{improvement}/word', [ImprovementReportController::class, 'word'])->name('word');
        Route::delete('{improvement}', [ImprovementController::class, 'destroy'])->name('destroy');

        Route::post('{improvement}/files', [ImprovementFileController::class, 'store'])->name('files.store');
        Route::get('{improvement}/files/{file}', [ImprovementFileController::class, 'show'])->name('files.show');
        Route::delete('{improvement}/files/{file}', [ImprovementFileController::class, 'destroy'])->name('files.destroy');
    });

    // Check Tooling (FR.PRNI.002.00), PROJECT_MODULE_PLAN.md Fase 4b.
    Route::prefix('toolings')->as('toolings.')->where(['tooling' => '[0-9]+', 'file' => '[0-9]+'])->group(function () {
        Route::get('/', [ToolingController::class, 'index'])->name('index');
        Route::get('report', [ToolingReportController::class, 'index'])->name('report');
        Route::get('report/export', [ToolingReportController::class, 'export'])->name('report.export');
        Route::get('create', [ToolingController::class, 'create'])->name('create');
        Route::post('/', [ToolingController::class, 'store'])->name('store');
        Route::get('{tooling}', [ToolingController::class, 'show'])->name('show');
        Route::get('{tooling}/pdf', [ToolingReportController::class, 'pdf'])->name('pdf');
        Route::get('{tooling}/word', [ToolingReportController::class, 'word'])->name('word');
        Route::get('{tooling}/edit', [ToolingController::class, 'edit'])->name('edit');
        Route::put('{tooling}', [ToolingController::class, 'update'])->name('update');
        Route::delete('{tooling}', [ToolingController::class, 'destroy'])->name('destroy');
        Route::post('{tooling}/steps/{step}', [ToolingController::class, 'step'])
            ->whereIn('step', ['sign-prni', 'send-sample', 'sign-rni', 'receive-sample', 'pie-check', 'pie-correct', 'sign-production', 'hold', 'reject', 'resume', 'assign'])
            ->name('steps');
        Route::post('{tooling}/promote', [ToolingController::class, 'promote'])->name('promote');

        Route::post('{tooling}/files', [ToolingFileController::class, 'store'])->name('files.store');
        Route::get('{tooling}/files/{file}', [ToolingFileController::class, 'show'])->name('files.show');
        Route::delete('{tooling}/files/{file}', [ToolingFileController::class, 'destroy'])->name('files.destroy');
    });

    Route::where(['project' => '[0-9]+', 'stage' => '[0-9]+', 'milestone' => '[0-9]+', 'quotation' => '[0-9]+', 'file' => '[0-9]+', 'link' => '[0-9]+'])->group(function () {
        Route::get('{project}', [ProjectController::class, 'show'])->name('show');
        Route::get('{project}/edit', [ProjectController::class, 'edit'])->name('edit');
        Route::put('{project}', [ProjectController::class, 'update'])->name('update');
        Route::delete('{project}', [ProjectController::class, 'destroy'])->name('destroy');

        Route::post('{project}/stages', [ProjectStageController::class, 'store'])->name('stages.store');
        Route::put('{project}/stages/{stage}', [ProjectStageController::class, 'update'])->name('stages.update');
        Route::post('{project}/stages/reorder', [ProjectStageController::class, 'reorder'])->name('stages.reorder');
        Route::post('{project}/stages/{stage}/move', [ProjectStageController::class, 'move'])->name('stages.move');
        Route::delete('{project}/stages/{stage}', [ProjectStageController::class, 'destroy'])->name('stages.destroy');
        Route::post('{project}/stage-template/apply', [ProjectStageTemplateController::class, 'apply'])->name('stage-templates.apply');
        Route::post('{project}/stage-template/reschedule', [ProjectStageTemplateController::class, 'reschedule'])->name('stage-templates.reschedule');
        Route::post('{project}/stage-template/save', [ProjectStageTemplateController::class, 'saveFromProject'])->name('stage-templates.save-from-project');
        Route::post('{project}/stages/{stage}/trial', [ProjectStageTrialController::class, 'store'])->name('stages.trial.store');
        Route::delete('{project}/stages/{stage}/trial', [ProjectStageTrialController::class, 'destroy'])->name('stages.trial.destroy');

        Route::post('{project}/milestones', [ProjectMilestoneController::class, 'store'])->name('milestones.store');
        Route::put('{project}/milestones/{milestone}', [ProjectMilestoneController::class, 'update'])->name('milestones.update');
        Route::delete('{project}/milestones/{milestone}', [ProjectMilestoneController::class, 'destroy'])->name('milestones.destroy');

        Route::post('{project}/quotations', [ProjectQuotationController::class, 'store'])->name('quotations.store');
        Route::put('{project}/quotations/{quotation}', [ProjectQuotationController::class, 'update'])->name('quotations.update');
        Route::delete('{project}/quotations/{quotation}', [ProjectQuotationController::class, 'destroy'])->name('quotations.destroy');

        Route::get('{project}/purchase-orders/create', [ProjectPurchaseOrderController::class, 'create'])->name('purchase-orders.create');
        Route::post('{project}/purchase-orders', [ProjectPurchaseOrderController::class, 'store'])->name('purchase-orders.store');

        Route::post('{project}/stages/{stage}/links', [ProjectStageLinkController::class, 'store'])->name('stage-links.store');
        Route::delete('{project}/stage-links/{link}', [ProjectStageLinkController::class, 'destroy'])->name('stage-links.destroy');

        Route::post('{project}/files', [ProjectFileController::class, 'store'])->name('files.store');
        Route::get('{project}/files/{file}', [ProjectFileController::class, 'show'])->name('files.show');
        Route::put('{project}/files/{file}', [ProjectFileController::class, 'update'])->name('files.update');
        Route::delete('{project}/files/{file}', [ProjectFileController::class, 'destroy'])->name('files.destroy');
    });
});
