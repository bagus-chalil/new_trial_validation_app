<?php

use App\Models\MachineLine;
use App\Models\User;
use App\Services\Machines\IpcLineAdoption;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Trial Validation v2.0 Tahap 7a: the Machine Master is where IPC lines are
 * maintained. ipc_system is faked as an in-memory sqlite connection.
 */

function fakeIpcLines(array $lines, bool $withLinkColumn = true): void
{
    config(['database.connections.ipc_system' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]);
    DB::purge('ipc_system');

    Schema::connection('ipc_system')->create('master_lines', function ($t) use ($withLinkColumn) {
        $t->id();
        $t->string('category');
        $t->string('area');
        $t->string('code');
        if ($withLinkColumn) {
            $t->string('machine_line_code')->nullable();
        }
        $t->string('name');
        $t->boolean('is_active')->default(true);
        $t->timestamp('deleted_at')->nullable();
    });

    foreach ($lines as $line) {
        DB::connection('ipc_system')->table('master_lines')->insert($line);
    }
}

function masterLine(string $code, string $category = 'Skincare', ?string $ipc = null): MachineLine
{
    return MachineLine::create(['line_code' => $code, 'category' => $category, 'ipc_category' => $ipc, 'name' => $code, 'status' => 'Active']);
}

test('normalise maps IPC codes to master codes and refuses unsafe ones', function () {
    expect(IpcLineAdoption::normalise('SC 01'))->toBe('SC-01')
        ->and(IpcLineAdoption::normalise('LC 1'))->toBe('LC-01')
        ->and(IpcLineAdoption::normalise('Mu 06'))->toBe('MU-06')
        ->and(IpcLineAdoption::normalise('HP'))->toBe('HP-01')
        ->and(IpcLineAdoption::normalise('Eyeliner'))->toBe('EL-01')
        ->and(IpcLineAdoption::normalise('MC (auto)'))->toBeNull();
});

test('dry run sets nothing; apply sets roles and adopts missing lines without touching ipc_system', function () {
    masterLine('SC-01');
    masterLine('LC-01', 'Make Up');
    masterLine('SC-20');
    fakeIpcLines([
        ['category' => 'Fillpack', 'area' => 'Skincare', 'code' => 'SC 01', 'name' => 'Skincare 01'],
        ['category' => 'Filling', 'area' => 'Make up', 'code' => 'LC 1', 'name' => 'Lipcream 1'],
        ['category' => 'Packing', 'area' => 'Make Up', 'code' => 'MU 01', 'name' => 'Make Up 01'],
        ['category' => 'Filling', 'area' => 'Make Up', 'code' => 'MC (auto)', 'name' => 'Mascara Auto'],
        ['category' => 'Packing', 'area' => 'Make Up', 'code' => 'MU 99', 'name' => 'Old', 'deleted_at' => now()],
    ]);
    $before = DB::connection('ipc_system')->table('master_lines')->get()->toJson();

    $this->artisan('machines:adopt-ipc-lines')->assertSuccessful();
    expect(MachineLine::whereNotNull('ipc_category')->count())->toBe(0)
        ->and(MachineLine::count())->toBe(3);

    $this->artisan('machines:adopt-ipc-lines', ['--apply' => true])->assertSuccessful();

    expect(MachineLine::where('line_code', 'SC-01')->value('ipc_category'))->toBe('Fillpack')
        ->and(MachineLine::where('line_code', 'LC-01')->value('ipc_category'))->toBe('Filling')
        ->and(MachineLine::where('line_code', 'SC-20')->value('ipc_category'))->toBeNull();

    $mu = MachineLine::where('line_code', 'MU-01')->first();
    expect($mu)->not->toBeNull()
        ->and($mu->category)->toBe('Make Up')
        ->and($mu->ipc_category)->toBe('Packing')
        ->and($mu->name)->toBe('Make Up 01')
        ->and($mu->status)->toBe('To be verified')
        ->and(MachineLine::where('line_code', 'MU-99')->exists())->toBeFalse('deleted IPC lines are ignored')
        ->and(DB::connection('ipc_system')->table('master_lines')->get()->toJson())->toBe($before);
});

test('a second apply is idempotent', function () {
    masterLine('SC-01');
    fakeIpcLines([
        ['category' => 'Fillpack', 'area' => 'Skincare', 'code' => 'SC 01', 'name' => 'Skincare 01'],
        ['category' => 'Packing', 'area' => 'Make Up', 'code' => 'MU 01', 'name' => 'Make Up 01'],
    ]);

    $this->artisan('machines:adopt-ipc-lines', ['--apply' => true])->assertSuccessful();
    $this->artisan('machines:adopt-ipc-lines', ['--apply' => true])->assertSuccessful();

    expect(MachineLine::count())->toBe(2)
        ->and(collect(app(IpcLineAdoption::class)->plan())->pluck('action')->unique()->values()->all())->toBe(['ok']);
});

test('a different ipc_category in the master is a conflict and is never overwritten', function () {
    masterLine('SC-01', 'Skincare', 'Filling');
    fakeIpcLines([['category' => 'Fillpack', 'area' => 'Skincare', 'code' => 'SC 01', 'name' => 'Skincare 01']]);

    $plan = app(IpcLineAdoption::class)->plan();
    $this->artisan('machines:adopt-ipc-lines', ['--apply' => true])->assertSuccessful();

    expect($plan[0]['action'])->toBe('conflict')
        ->and(MachineLine::where('line_code', 'SC-01')->value('ipc_category'))->toBe('Filling');
});

test('an existing MU line that is not this IPC line is left for a manual choice', function () {
    masterLine('MU-01', 'Make Up');
    fakeIpcLines([['category' => 'Packing', 'area' => 'Make Up', 'code' => 'MU 01', 'name' => 'Make Up 01']]);

    expect(app(IpcLineAdoption::class)->plan()[0]['action'])->toBe('manual');
});

test('an explicit IPC link wins over the code and works before ipc_app has the column', function () {
    masterLine('MS-01', 'Make Up');
    fakeIpcLines([['category' => 'Filling', 'area' => 'Make Up', 'code' => 'MC (auto)', 'machine_line_code' => 'MS-01', 'name' => 'Mascara Auto']]);
    expect(app(IpcLineAdoption::class)->plan()[0])->toMatchArray(['action' => 'set_role', 'line_code' => 'MS-01']);

    fakeIpcLines([['category' => 'Fillpack', 'area' => 'Skincare', 'code' => 'SC 05', 'name' => 'Skincare 05']], withLinkColumn: false);
    expect(app(IpcLineAdoption::class)->plan()[0])->toMatchArray(['action' => 'create', 'line_code' => 'SC-05']);
});

test('an unreachable IPC database fails cleanly', function () {
    config(['database.connections.ipc_system' => ['driver' => 'sqlite', 'database' => '/nonexistent/x.sqlite', 'prefix' => '']]);
    DB::purge('ipc_system');

    $this->artisan('machines:adopt-ipc-lines')->assertFailed();
});

test('the line form saves and validates the IPC category and the list can filter on it', function () {
    $staff = User::factory()->create(['role' => 'Staff', 'department' => 'PIE']);

    $this->actingAs($staff)->post(route('admin.machines.store'), ['category' => 'Make Up', 'name' => 'Pack', 'status' => 'Active', 'ipc_category' => 'Packing'])->assertRedirect();
    $this->actingAs($staff)->post(route('admin.machines.store'), ['category' => 'Make Up', 'name' => 'Bad', 'status' => 'Active', 'ipc_category' => 'Mixing'])
        ->assertSessionHasErrors('ipc_category');
    masterLine('SC-09');

    expect(MachineLine::where('name', 'Pack')->value('ipc_category'))->toBe('Packing');
    $this->actingAs($staff)->get(route('admin.machines.index', ['ipc' => 'Packing']))
        ->assertInertia(fn ($page) => $page->has('lines.data', 1)->where('lines.data.0.name', 'Pack')->where('options.ipcCategories.0', 'Filling'));
    $this->actingAs($staff)->get(route('admin.machines.index', ['ipc' => 'none']))
        ->assertInertia(fn ($page) => $page->has('lines.data', 1)->where('lines.data.0.line_code', 'SC-09'));
});
