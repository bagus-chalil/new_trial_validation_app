<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\SsoController;
use App\Http\Controllers\TrialMonitorController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route(auth()->check() ? 'dashboard' : 'login');
})->name('home');

Route::get('sso/exchange', [SsoController::class, 'exchange'])->name('sso.exchange');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('dashboard/drilldown', [DashboardController::class, 'drilldown'])->name('dashboard.drilldown');
    Route::get('my-work', [DashboardController::class, 'myWork'])->name('my-work');
    Route::get('monitoring', [TrialMonitorController::class, 'index'])->name('monitoring.index');
    Route::get('sso/to-old', [SsoController::class, 'toOld'])->name('sso.to-old');
});

require __DIR__.'/settings.php';
require __DIR__.'/admin.php';
require __DIR__.'/trials.php';
require __DIR__.'/reviews.php';
require __DIR__.'/approvals.php';
require __DIR__.'/reports.php';
require __DIR__.'/projects.php';
require __DIR__.'/validation.php';
require __DIR__.'/mixing.php';
require __DIR__.'/master-data.php';
require __DIR__.'/bot.php';
