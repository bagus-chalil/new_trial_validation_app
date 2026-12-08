<?php

use App\Models\Equipment;
use App\Models\MachineLine;
use App\Models\MachineOptionMap;
use App\Models\Trial;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

function stdTrial(array $machines): int
{
    return DB::table('trials_header')->insertGetId([
        'trial_code' => 'TRIAL-STD-'.uniqid(), 'product_name' => 'P', 'product_type' => 'Tube', 'progress_status' => 'Draft',
        'machine_used' => json_encode($machines), 'created_by' => 'x@y.z',
    ]);
}

it('maps legacy machine names to the master, creates what is missing and dedupes trial values', function () {
    $sc = MachineLine::create(['line_code' => 'SC-11', 'category' => 'Skincare', 'name' => 'Tube 2', 'status' => 'Active']);
    $main = Equipment::create(['equipment_code' => 'SC-11-E01', 'line_id' => $sc->id, 'name' => 'Tube Filling', 'is_active' => true]);
    MachineOptionMap::create(['option_name' => 'Fill TUBE SC 11', 'line_id' => $sc->id, 'status' => 'auto']);

    $a = stdTrial(['Fill TUBE SC 11', 'Tube Filling (SC-11)', 'Delta Robot']);
    DB::table('master_options')->insert(['type' => 'machine_used', 'name' => 'Delta Robot', 'is_active' => 1]);

    Artisan::call('machines:standardize-trial-machines');
    expect(Equipment::query()->where('name', 'Delta Robot')->exists())->toBeFalse(); // dry run writes nothing

    Artisan::call('machines:standardize-trial-machines', ['--apply' => true]);
    Artisan::call('machines:normalize-trial-machines', ['--apply' => true]);

    $legacy = MachineLine::query()->where('line_code', 'LEG-01')->first();
    expect($legacy)->not->toBeNull()
        ->and(Equipment::query()->where('line_id', $legacy->id)->where('name', 'Delta Robot')->exists())->toBeTrue();
    expect(Trial::query()->find($a)->machine_used)->toBe(['Tube Filling (SC-11)', 'Delta Robot (LEG-01)']);

    // idempotent: nothing left to resolve
    Artisan::call('machines:standardize-trial-machines');
    expect(Artisan::output())->toContain('0 name(s) need a master target');
});
