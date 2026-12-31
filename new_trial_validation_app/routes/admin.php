<?php

use App\Http\Controllers\Admin\AccessRightController;
use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\BotQuestionController;
use App\Http\Controllers\Admin\EquipmentController;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Admin\LaneConfigurationController;
use App\Http\Controllers\Admin\MachineLineController;
use App\Http\Controllers\Admin\MachineOptionMapController;
use App\Http\Controllers\Admin\MasterOptionController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\OrgUnitController;
use App\Http\Controllers\Admin\ParameterController;
use App\Http\Controllers\Admin\TrashController;
use App\Http\Controllers\Admin\TrialArchiveController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->prefix('admin')->as('admin.')->group(function () {
    Route::get('users', [UserController::class, 'index'])->name('users.index');
    Route::post('users', [UserController::class, 'store'])->name('users.store');
    Route::post('users/{user}/toggle-active', [UserController::class, 'toggleActive'])->name('users.toggle-active');
    Route::delete('users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    Route::post('users/{user}/impersonate', [ImpersonationController::class, 'store'])->name('users.impersonate');
    Route::post('org-units', [OrgUnitController::class, 'store'])->name('org-units.store');
    Route::put('org-units/{orgUnit}', [OrgUnitController::class, 'update'])->name('org-units.update');
    Route::delete('org-units/{orgUnit}', [OrgUnitController::class, 'destroy'])->name('org-units.destroy');
    // Reached while logged in as the impersonated (usually non-admin) user —
    // authorization is the session's stored impersonator id, not a Gate.
    Route::post('impersonate/leave', [ImpersonationController::class, 'destroy'])->name('impersonate.leave');

    // Master Produk was taken down: the central FG master (/master-data) is the single source of truth.
    Route::redirect('products', '/master-data', 301)->name('products.index');

    Route::get('parameters', [ParameterController::class, 'index'])->name('parameters.index');
    Route::post('parameters', [ParameterController::class, 'store'])->name('parameters.store');
    Route::delete('parameters/{parameter}', [ParameterController::class, 'destroy'])->name('parameters.destroy');

    Route::get('machines', [MachineLineController::class, 'index'])->name('machines.index');
    Route::post('machines', [MachineLineController::class, 'store'])->name('machines.store');
    Route::post('machines/plants', [MachineLineController::class, 'storePlant'])->name('machines.plants.store');
    Route::delete('machines/plants/{plant}', [MachineLineController::class, 'destroyPlant'])->name('machines.plants.destroy');
    Route::get('machines/options', [MachineOptionMapController::class, 'index'])->name('machines.options.index');
    Route::post('machines/options', [MachineOptionMapController::class, 'store'])->name('machines.options.store');
    Route::delete('machines/options/{map}', [MachineOptionMapController::class, 'destroy'])->name('machines.options.destroy')->whereNumber('map');
    Route::get('machines/{line}', [MachineLineController::class, 'show'])->name('machines.show')->whereNumber('line');
    Route::delete('machines/{line}', [MachineLineController::class, 'destroy'])->name('machines.destroy')->whereNumber('line');
    Route::post('machines/{line}/equipment', [EquipmentController::class, 'store'])->name('machines.equipment.store')->whereNumber('line');
    Route::delete('machines/equipment/{equipment}', [EquipmentController::class, 'destroy'])->name('machines.equipment.destroy');

    Route::get('masters', [MasterOptionController::class, 'index'])->name('masters.index');
    Route::post('masters', [MasterOptionController::class, 'store'])->name('masters.store');
    Route::delete('masters/{masterOption}', [MasterOptionController::class, 'destroy'])->name('masters.destroy');

    Route::get('access-rights', [AccessRightController::class, 'index'])->name('access-rights.index');
    Route::post('access-rights/reviewer-departments', [AccessRightController::class, 'storeReviewerDepartment'])->name('access-rights.reviewer-departments.store');
    Route::put('access-rights/reviewer-departments/{reviewerDepartment}', [AccessRightController::class, 'updateReviewerDepartment'])->name('access-rights.reviewer-departments.update');
    Route::delete('access-rights/reviewer-departments/{reviewerDepartment}', [AccessRightController::class, 'destroyReviewerDepartment'])->name('access-rights.reviewer-departments.destroy');
    Route::post('access-rights/draft-permissions', [AccessRightController::class, 'grantPermission'])->name('access-rights.draft-permissions.store');
    Route::post('access-rights/draft-permissions/{permission}/revoke', [AccessRightController::class, 'revokePermission'])->name('access-rights.draft-permissions.revoke');

    Route::get('lane-configuration', [LaneConfigurationController::class, 'index'])->name('lane-configuration.index');
    Route::put('lane-configuration/{lane}', [LaneConfigurationController::class, 'update'])->name('lane-configuration.update');

    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::delete('notifications/{notification}', [NotificationController::class, 'destroy'])->name('notifications.destroy');

    Route::get('trash', [TrashController::class, 'index'])->name('trash.index');
    Route::post('trash/{trial}/restore', [TrashController::class, 'restore'])->name('trash.restore');

    Route::get('archive', [TrialArchiveController::class, 'index'])->name('archive.index');
    Route::post('archive/{trial}', [TrialArchiveController::class, 'store'])->name('archive.store');
    Route::delete('archive/{trial}', [TrialArchiveController::class, 'destroy'])->name('archive.destroy');

    Route::get('bot-questions', [BotQuestionController::class, 'index'])->name('bot-questions.index');
    Route::post('bot-questions/aliases', [BotQuestionController::class, 'storeAlias'])->name('bot-questions.aliases.store');
    Route::delete('bot-questions/aliases/{alias}', [BotQuestionController::class, 'destroyAlias'])->name('bot-questions.aliases.destroy');
    Route::delete('bot-questions/memories/{memory}', [BotQuestionController::class, 'forgetMemory'])->name('bot-questions.memories.destroy');

    Route::get('activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');
    Route::post('activity-logs/delete-selected', [ActivityLogController::class, 'destroySelected'])->name('activity-logs.destroy-selected');
    Route::delete('activity-logs/{activityLog}', [ActivityLogController::class, 'destroy'])->name('activity-logs.destroy');
});
