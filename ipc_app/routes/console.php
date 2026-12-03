<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Master Line follows the Machine Master (new_trial_validation_app). Needs the
// server cron `* * * * * php artisan schedule:run`; the Master Line page also has
// a "Sinkronkan sekarang" button for Admin.
Schedule::command('lines:sync-machine-master --apply')->hourly()->withoutOverlapping();

// Master Produk follows the central FG/Bulk master (new_trial_validation_app, Tahap M). Writes made in IPC
// go through to the centre first, so this mostly picks up changes made on the Trial Validation side.
Schedule::command('products:sync-central-master --apply')->everyTenMinutes()->withoutOverlapping();
