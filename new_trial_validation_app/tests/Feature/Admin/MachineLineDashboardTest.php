<?php

use App\Models\Equipment;
use App\Models\MachineLine;
use App\Models\User;
use App\Services\Machines\LineDashboard;

function dashLine(string $code, array $over = []): MachineLine
{
    return MachineLine::create(array_merge([
        'line_code' => $code, 'category' => 'Skincare', 'line_type' => 'Jar',
        'name' => "Line {$code}", 'status' => 'Active',
    ], $over));
}

function dashEq(MachineLine $line, string $code, array $over = []): Equipment
{
    return Equipment::create(array_merge([
        'equipment_code' => $code, 'line_id' => $line->id, 'name' => "Eq {$code}",
    ], $over));
}

test('data check is Complete only with products, capacity and equipment', function () {
    $full = dashLine('SC-01', ['products' => 'Jar Cream', 'rated_capacity' => 30]);
    $noEq = dashLine('SC-02', ['products' => 'Serum', 'rated_capacity' => 40]);
    $noCap = dashLine('SC-03', ['products' => 'Serum']);

    expect(LineDashboard::dataCheck($full, 1))->toBe('Complete')
        ->and(LineDashboard::dataCheck($noEq, 0))->toBe('Incomplete')
        ->and(LineDashboard::dataCheck($noCap, 2))->toBe('Incomplete');
});

test('total units counts an empty qty as one unit', function () {
    expect(LineDashboard::totalUnits(2, 5))->toBe(7);
});

test('condition check compares the unit counts with the qty', function () {
    $line = dashLine('SC-01');

    expect(LineDashboard::conditionCheck(dashEq($line, 'E1')))->toBe('Qty empty')
        ->and(LineDashboard::conditionCheck(dashEq($line, 'E2', ['qty' => 2])))->toBe('Condition not filled')
        ->and(LineDashboard::conditionCheck(dashEq($line, 'E3', ['qty' => 2, 'units_good' => 1, 'units_attention' => 1])))->toBe('OK')
        ->and(LineDashboard::conditionCheck(dashEq($line, 'E4', ['qty' => 3, 'units_good' => 1])))->toBe('Mismatch: 1 of 3 units');
});

test('the dashboard counts statuses, categories and types like the workbook', function () {
    $a = dashLine('SC-01', ['products' => 'Jar', 'rated_capacity' => 30, 'layout_link' => 'Layout/a.xlsx']);
    dashEq($a, 'SC-01-E01');
    dashEq($a, 'SC-01-E02');
    dashLine('SC-02', ['status' => 'Idle', 'line_type' => 'Bottle']);
    dashLine('MX-01', ['category' => 'Mixing', 'status' => 'Under Maintenance', 'line_type' => 'Mixing']);
    dashLine('XX-01', ['category' => 'Fragrance', 'status' => 'To be verified', 'line_type' => null]);

    $d = (new LineDashboard)->build();

    expect($d['kpi'])->toMatchArray([
        'total' => 4, 'active' => 1, 'idle_maintenance' => 2, 'to_verify' => 1, 'equipment' => 2, 'complete' => 1,
    ])
        ->and($d['links'])->toMatchArray(['layout' => 1, 'tooling' => 0, 'total' => 4])
        ->and(collect($d['categoryCards'])->firstWhere('category', 'Skincare')['total'])->toBe(2)
        ->and(collect($d['categoryCards'])->firstWhere('category', 'Other Categories')['total'])->toBe(1)
        ->and($d['byCategoryTotal']['total'])->toBe(4)
        ->and($d['categoryMissing'])->toBe(0)
        ->and($d['byCategory']->firstWhere('label', 'Skincare')['equipment'])->toBe(2)
        // XX-01 has no line type, so the type table (like the workbook's check line) flags it.
        ->and($d['typeMissing'])->toBe(1);
});

test('the machine master opens on the dashboard and a filter switches to the line list', function () {
    $staff = User::factory()->create(['role' => 'Staff', 'department' => 'PIE']);
    dashLine('SC-01');

    $this->actingAs($staff)->get(route('admin.machines.index'))
        ->assertOk()
        ->assertInertia(fn ($p) => $p->where('tab', 'dashboard')->where('lines', null)->where('dashboard.kpi.total', 1));

    $this->actingAs($staff)->get(route('admin.machines.index', ['tab' => 'lines']))
        ->assertInertia(fn ($p) => $p->where('tab', 'lines')->where('dashboard', null)->where('lines.data.0.total_units', 0)->where('lines.data.0.data_check', 'Incomplete'));

    $this->actingAs($staff)->get(route('admin.machines.index', ['q' => 'SC']))
        ->assertInertia(fn ($p) => $p->where('tab', 'lines')->has('lines.data', 1));
});

test('line search returns the line, its equipment checks and the picker list', function () {
    $staff = User::factory()->create(['role' => 'Staff', 'department' => 'PIE']);
    $line = dashLine('BN-07', ['products' => 'x', 'rated_capacity' => 10]);
    dashEq($line, 'BN-07-E01', ['qty' => 2, 'power_kw' => '5', 'units_good' => 2]);
    dashEq($line, 'BN-07-E02');
    dashLine('BN-08');

    $this->actingAs($staff)->get(route('admin.machines.show', $line))
        ->assertOk()
        ->assertInertia(fn ($p) => $p
            ->component('admin/machines/show')
            ->where('summary.equipment', 2)
            ->where('summary.units', 3)
            ->where('line.data_check', 'Complete')
            ->where('equipment.0.condition_check', 'OK')
            ->where('equipment.1.condition_check', 'Qty empty')
            ->has('allLines', 2));
});

test('equipment accepts the workbook columns that the line master does not use', function () {
    $staff = User::factory()->create(['role' => 'Staff', 'department' => 'PIE']);
    $line = dashLine('SC-01');

    $this->actingAs($staff)->post(route('admin.machines.equipment.store', $line), [
        'name' => 'Filler', 'power_kw' => '7.5', 'temp_range' => '20-40 C', 'pressure' => '6 bar',
        'other_utility' => 'Chilled water', 'qty' => 2, 'units_good' => 1, 'units_attention' => 1,
        'condition_detail' => 'No.2 worn belt',
    ])->assertRedirect();

    $e = Equipment::where('line_id', $line->id)->firstOrFail();
    expect($e->power_kw)->toBe('7.5')->and($e->units_attention)->toBe(1)->and($e->condition_detail)->toBe('No.2 worn belt');
});
