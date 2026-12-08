<?php

use App\Models\Equipment;
use App\Models\MachineLine;
use App\Models\MdFinishedGood;
use App\Models\Product;
use App\Models\User;
use App\Services\Machines\TrialMachineChoices;

test('trial machine choices come from the Machine Master and exclude Mixing lines', function () {
    $value = machineChoice('Autocap');
    $mix = MachineLine::create(['line_code' => 'MX-T1', 'category' => 'Mixing', 'name' => 'Mixer T', 'status' => 'Active', 'is_active' => true]);
    Equipment::create(['equipment_code' => 'MX-T1-E1', 'line_id' => $mix->id, 'name' => 'Homo Mixer', 'is_active' => true]);

    $values = TrialMachineChoices::values();
    expect($values)->toContain($value)
        ->and(collect($values)->contains(fn ($v) => str_contains($v, 'Homo Mixer')))->toBeFalse();
});

test('a new FG in the central master gets its legacy product mirror once', function () {
    MdFinishedGood::create(['fg_code' => '999111222', 'name' => 'Mirror Test', 'is_active' => true]);
    MdFinishedGood::where('fg_code', '999111222')->first()->update(['name' => 'Mirror Test 2']);

    expect(Product::where('finish_good_code', '999111222')->count())->toBe(1);
});

test('bulk IPC seed rows do not create product mirrors', function () {
    MdFinishedGood::create(['fg_code' => '999111333', 'name' => 'Seeded', 'is_active' => true, 'source' => 'ipc_seed']);

    expect(Product::where('finish_good_code', '999111333')->count())->toBe(0);
});

test('the Master Produk page is taken down and redirects to the central master', function () {
    $admin = User::factory()->role('Admin')->create();

    $this->actingAs($admin)->get('/admin/products')->assertRedirect('/master-data');
});
