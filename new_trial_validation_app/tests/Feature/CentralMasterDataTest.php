<?php

use App\Actions\MasterData\SaveFinishedGood;
use App\Actions\Validation\ImportFgMappings;
use App\Models\FgMapping;
use App\Models\MdBulk;
use App\Models\MdChangeLog;
use App\Models\MdFinishedGood;
use App\Models\MdPackagingMaterial;
use App\Models\Product;
use App\Models\User;
use App\Services\MasterData\FgProductMirror;
use App\Services\MasterData\MasterActor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Trial Validation v2.0 Tahap M: central FG / Bulk / Packaging Material master
 * (md_* tables), its page, the iERP / PM imports, the seeding from IPC and the
 * internal API IPC writes through. ipc_system is faked as in-memory sqlite.
 */

function mdUser(string $department = 'Production', string $role = 'Staff'): User
{
    return User::factory()->create(['role' => $role, 'department' => $department]);
}

/** The editor of the central master since 2026-12-11: a QA account (PIE no longer edits it). */
function mdPie(): User
{
    return mdUser('QA');
}

function mdSaveFg(string $code, string $name, array $extra = []): MdFinishedGood
{
    return app(SaveFinishedGood::class)(['fg_code' => $code, 'name' => $name] + $extra, MasterActor::fromUser(mdPie()))['fg'];
}

function mdFakeIpc(array $products, array $bulks = []): void
{
    config(['database.connections.ipc_system' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]);
    DB::purge('ipc_system');

    Schema::connection('ipc_system')->create('master_products', function ($t) {
        $t->id();
        $t->string('fg_code');
        $t->string('product_name');
        $t->boolean('is_active')->default(true);
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::connection('ipc_system')->create('master_product_bulk_codes', function ($t) {
        $t->id();
        $t->unsignedBigInteger('master_product_id');
        $t->string('bulk_code');
        $t->boolean('is_active')->default(true);
        $t->timestamp('deleted_at')->nullable();
    });

    foreach ($products as $p) {
        DB::connection('ipc_system')->table('master_products')->insert($p);
    }
    foreach ($bulks as $b) {
        DB::connection('ipc_system')->table('master_product_bulk_codes')->insert($b);
    }
}

function mdInternal(array $body, string $path = 'finished-goods', array $headers = ['X-Internal-Token' => 'secret-token'])
{
    config(['services.internal_api.token' => 'secret-token', 'services.internal_api.allowed_ips' => '127.0.0.1']);

    return test()->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->postJson('/api/internal/master-data/'.$path, $body, $headers);
}

// ---------------------------------------------------------------- page + gate

test('everybody logged in reads the page, only QA and Admin write', function () {
    mdSaveFg('FG100', 'Serum Tube');

    $viewer = mdUser('Production');
    $this->actingAs($viewer)->get(route('master-data.index'))->assertOk()
        ->assertInertia(fn ($p) => $p->component('master-data/index')->where('can.manage', false)->where('items.total', 1));

    $this->actingAs($viewer)->post(route('master-data.fg.store'), ['fg_code' => 'FG200', 'name' => 'X'])->assertForbidden();
    expect(MdFinishedGood::query()->where('fg_code', 'FG200')->exists())->toBeFalse();

    $this->actingAs(mdPie())->get(route('master-data.index'))->assertInertia(fn ($p) => $p->where('can.manage', true));
    $this->actingAs(mdUser('Production', 'Admin'))->post(route('master-data.fg.store'), ['fg_code' => 'FG201', 'name' => 'Y'])->assertRedirect();
    expect(MdFinishedGood::query()->where('fg_code', 'FG201')->exists())->toBeTrue();

    // PIE, PROD and a QA Viewer are read-only on the central master.
    foreach ([mdUser('PIE'), mdUser('PROD'), mdUser('QA', 'Viewer')] as $reader) {
        $this->actingAs($reader)->post(route('master-data.fg.store'), ['fg_code' => 'FG202', 'name' => 'Z'])->assertForbidden();
    }
    expect(MdFinishedGood::query()->where('fg_code', 'FG202')->exists())->toBeFalse();
});

test('the FG tab searches by code, name and bulk code', function () {
    mdSaveFg('FG100', 'Serum Tube', ['bulk_codes' => ['B-777']]);
    mdSaveFg('FG101', 'Toner Bottle');

    $pie = mdPie();
    $this->actingAs($pie)->get(route('master-data.index', ['q' => 'B-777']))
        ->assertInertia(fn ($p) => $p->where('items.total', 1)->where('items.data.0.fg_code', 'FG100'));
    $this->actingAs($pie)->get(route('master-data.index', ['q' => 'toner']))
        ->assertInertia(fn ($p) => $p->where('items.total', 1)->where('items.data.0.fg_code', 'FG101'));
});

// ------------------------------------------------------------------- FG save

test('creating an FG normalises the code, links bulks and PMs, and writes one change log', function () {
    MdPackagingMaterial::create(['pm_code' => 'PM1', 'name' => 'Tube 30ml']);
    MdBulk::create(['bulk_code' => 'BULK1', 'name' => 'B1', 'source' => 'manual', 'is_active' => true]);
    MdBulk::create(['bulk_code' => 'BULK2', 'name' => 'B2', 'source' => 'manual', 'is_active' => true]);

    $this->actingAs(mdPie())->post(route('master-data.fg.store'), [
        'fg_code' => ' fg300 ', 'name' => 'Serum',
        'bulk_codes' => 'bulk1, BULK2 bulk1', 'pm_codes' => ['PM1'],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $fg = MdFinishedGood::query()->where('fg_code', 'FG300')->firstOrFail();
    expect($fg->is_verified)->toBeFalse()
        ->and($fg->source)->toBe('manual')
        ->and(DB::table('md_fg_bulks')->where('fg_code', 'FG300')->orderBy('bulk_code')->pluck('is_primary', 'bulk_code')->map(fn ($v) => (bool) $v)->all())
        ->toBe(['BULK1' => true, 'BULK2' => false])
        ->and(DB::table('md_fg_packaging_materials')->where('fg_code', 'FG300')->pluck('pm_code')->all())->toBe(['PM1'])
        ->and(MdBulk::query()->whereIn('bulk_code', ['BULK1', 'BULK2'])->count())->toBe(2)
        ->and(MdChangeLog::query()->where('entity', 'finished_good')->where('entity_key', 'FG300')->where('action', 'create')->count())->toBe(1);
});

test('a duplicate code, a dummy code and an unknown PM are rejected', function () {
    mdSaveFg('FG400', 'Existing');
    $pie = mdPie();

    $this->actingAs($pie)->post(route('master-data.fg.store'), ['fg_code' => 'fg400', 'name' => 'Again'])->assertSessionHasErrors('fg_code');
    $this->actingAs($pie)->post(route('master-data.fg.store'), ['fg_code' => 'FG-0001', 'name' => 'Dummy'])->assertSessionHasErrors('fg_code');
    $this->actingAs($pie)->post(route('master-data.fg.store'), ['fg_code' => 'FG401', 'name' => 'N', 'pm_codes' => ['NOPE']])->assertSessionHasErrors('pm_codes.0');

    expect(MdFinishedGood::query()->count())->toBe(1);
});

test('editing keeps the code locked and replaces the link lists', function () {
    $fg = mdSaveFg('FG500', 'Old name', ['bulk_codes' => ['A1', 'A2']]);
    $pie = mdPie();
    MdBulk::create(['bulk_code' => 'A3', 'name' => 'A3', 'source' => 'manual', 'is_active' => true]);

    $this->actingAs($pie)->post(route('master-data.fg.store'), ['id' => $fg->id, 'fg_code' => 'FG501', 'name' => 'Hijack'])->assertSessionHasErrors('fg_code');

    $this->actingAs($pie)->post(route('master-data.fg.store'), ['id' => $fg->id, 'fg_code' => 'FG500', 'name' => 'New name', 'bulk_codes' => 'A2 A3', 'primary_bulk_code' => 'A3'])
        ->assertSessionHasNoErrors();

    expect($fg->fresh()->name)->toBe('New name')
        ->and(DB::table('md_fg_bulks')->where('fg_code', 'FG500')->orderBy('bulk_code')->pluck('is_primary', 'bulk_code')->map(fn ($v) => (bool) $v)->all())
        ->toBe(['A2' => false, 'A3' => true])
        ->and(MdChangeLog::query()->where('entity_key', 'FG500')->where('action', 'update')->count())->toBe(1);
});

test('saving the same values again logs nothing and an absent link key leaves the links alone', function () {
    mdSaveFg('FG600', 'Same', ['bulk_codes' => ['Z1']]);
    $before = MdChangeLog::query()->count();

    $result = app(SaveFinishedGood::class)(['fg_code' => 'FG600', 'name' => 'Same'], MasterActor::ipc('Budi'));

    expect($result['action'])->toBe('unchanged')
        ->and(MdChangeLog::query()->count())->toBe($before)
        ->and(DB::table('md_fg_bulks')->where('fg_code', 'FG600')->count())->toBe(1);
});

test('a code on the official iERP list is verified automatically', function () {
    FgMapping::create(['fg_code' => 'FG700', 'item_name' => 'Official', 'source' => 'import']);

    expect(mdSaveFg('FG700', 'Serum')->is_verified)->toBeTrue()
        ->and(mdSaveFg('FG701', 'Other')->is_verified)->toBeFalse();
});

test('toggle-active deactivates and reactivates without deleting', function () {
    $fg = mdSaveFg('FG800', 'Toggle');
    $pie = mdPie();

    $this->actingAs($pie)->post(route('master-data.toggle-active', ['entity' => 'fg', 'id' => $fg->id]))->assertRedirect();
    expect($fg->fresh()->is_active)->toBeFalse();

    $this->actingAs($pie)->post(route('master-data.toggle-active', ['entity' => 'fg', 'id' => $fg->id]))->assertRedirect();
    expect($fg->fresh()->is_active)->toBeTrue();

    $this->actingAs(mdUser('Production'))->post(route('master-data.toggle-active', ['entity' => 'fg', 'id' => $fg->id]))->assertForbidden();
});

test('bulk and PM rows can be created and edited from their tabs', function () {
    $pie = mdPie();

    $this->actingAs($pie)->post(route('master-data.bulk.store'), ['bulk_code' => 'b900', 'name' => 'Bulk A'])->assertSessionHasNoErrors();
    $this->actingAs($pie)->post(route('master-data.pm.store'), ['pm_code' => 'pm900', 'name' => 'Cap', 'pm_type' => 'primary', 'supplier' => 'Acme', 'uom' => 'pcs'])->assertSessionHasNoErrors();
    $this->actingAs($pie)->post(route('master-data.pm.store'), ['pm_code' => 'pm901', 'name' => 'Bad', 'pm_type' => 'weird'])->assertSessionHasErrors('pm_type');

    $pm = MdPackagingMaterial::query()->where('pm_code', 'PM900')->firstOrFail();
    expect(MdBulk::query()->where('bulk_code', 'B900')->exists())->toBeTrue()
        ->and($pm->supplier)->toBe('Acme');

    $this->actingAs($pie)->post(route('master-data.pm.store'), ['id' => $pm->id, 'pm_code' => 'PM900', 'name' => 'Cap v2'])->assertSessionHasNoErrors();
    expect($pm->fresh()->name)->toBe('Cap v2');
});

// ---------------------------------------------------------------- seeding

test('seeding from IPC dry-runs, applies, is idempotent, skips dummies and reports name conflicts without touching IPC', function () {
    mdFakeIpc(
        [
            ['id' => 1, 'fg_code' => 'FG-0001', 'product_name' => 'Sample Product A'],
            ['id' => 2, 'fg_code' => '601001', 'product_name' => 'Serum Tube Full Name V2'],
            ['id' => 3, 'fg_code' => '601002', 'product_name' => 'Kit Set', 'is_active' => false],
            ['id' => 4, 'fg_code' => '601003', 'product_name' => 'Deleted', 'deleted_at' => now()],
        ],
        [
            ['master_product_id' => 2, 'bulk_code' => 'B1'],
            ['master_product_id' => 3, 'bulk_code' => 'B1'],
            ['master_product_id' => 3, 'bulk_code' => 'B2'],
            ['master_product_id' => 3, 'bulk_code' => 'B3', 'is_active' => false],
        ],
    );
    Product::create(['product_name' => 'Serum Tube', 'finish_good_code' => '601001']);
    $before = DB::connection('ipc_system')->table('master_products')->get()->toJson();
    $report = storage_path('app/test-seed-conflicts.csv');
    @unlink($report);

    $this->artisan('master:seed-from-ipc', ['--report' => $report])->assertSuccessful();
    expect(MdFinishedGood::query()->count())->toBe(0);

    $this->artisan('master:seed-from-ipc', ['--apply' => true, '--report' => $report])->assertSuccessful();

    expect(MdFinishedGood::query()->count())->toBe(2)
        ->and(MdFinishedGood::query()->where('fg_code', 'FG-0001')->exists())->toBeFalse('dummy codes are not seeded')
        ->and(MdFinishedGood::query()->where('fg_code', '601002')->value('is_active'))->toBeFalse()
        ->and(MdBulk::query()->count())->toBe(2)
        ->and(DB::table('md_fg_bulks')->where('fg_code', '601002')->count())->toBe(2)
        ->and(DB::table('md_fg_bulks')->where('bulk_code', 'B1')->count())->toBe(2)
        ->and(file_get_contents($report))->toContain('601001')->toContain('Serum Tube Full Name V2')
        ->and(DB::connection('ipc_system')->table('master_products')->get()->toJson())->toBe($before);

    $logs = MdChangeLog::query()->count();
    $this->artisan('master:seed-from-ipc', ['--apply' => true, '--report' => $report])->assertSuccessful();
    expect(MdFinishedGood::query()->count())->toBe(2)->and(MdChangeLog::query()->count())->toBe($logs);

    @unlink($report);
});

test('seeding from IPC adds no legacy products mirror rows, survives shared names and strips hidden prefixes', function () {
    MdFinishedGood::create(['fg_code' => '603301015', 'name' => 'Mouthwash (Reformulation)', 'source' => 'manual', 'is_active' => true, 'is_verified' => false]);
    mdFakeIpc(
        [
            ['id' => 1, 'fg_code' => '603301015', 'product_name' => 'Mouthwash (Reformulation)'],
            ['id' => 2, 'fg_code' => '603304009', 'product_name' => 'Mouthwash (Reformulation)'],
            ['id' => 3, 'fg_code' => "\u{2060}665501001", 'product_name' => 'Tinted Balm'],
        ],
        [],
    );
    $products = Product::query()->count();

    $this->artisan('master:seed-from-ipc', ['--apply' => true])->assertSuccessful();

    expect(Product::query()->count())->toBe($products, 'bulk seeding never creates products mirrors')
        ->and(MdFinishedGood::query()->where('fg_code', '603304009')->value('source'))->toBe('ipc_seed')
        ->and(MdFinishedGood::query()->where('fg_code', '665501001')->exists())->toBeTrue();
});

test('the products mirror gives a second FG with the same name a code suffix instead of failing', function () {
    Product::create(['product_name' => 'Same Name', 'finish_good_code' => '700000001']);

    $mirror = FgProductMirror::ensure(MdFinishedGood::create(['fg_code' => '700000002', 'name' => 'Same Name', 'source' => 'manual', 'is_active' => true, 'is_verified' => false]));

    expect($mirror?->product_name)->toBe('Same Name (700000002)');
});

// ------------------------------------------------------------ iERP + PM import

test('the iERP FG import creates missing master FGs and verifies existing ones without renaming them', function () {
    mdSaveFg('FG900', 'Name kept in master');

    $file = tempnam(sys_get_temp_dir(), 'ierp').'.csv';
    file_put_contents($file, "fg_code,item_name,effective_date\nFG900,Official Name,2026-01-01\nFG901,Brand New Official,2026-02-01\nFG-0001,Dummy,2026-03-01\nTWO CODES,Bad,2026-03-01\n");

    app(ImportFgMappings::class)($file);

    $existing = MdFinishedGood::query()->where('fg_code', 'FG900')->firstOrFail();
    $created = MdFinishedGood::query()->where('fg_code', 'FG901')->firstOrFail();
    expect($existing->name)->toBe('Name kept in master')
        ->and($existing->is_verified)->toBeTrue()
        ->and($created->name)->toBe('Brand New Official')
        ->and($created->source)->toBe('ierp')
        ->and($created->is_verified)->toBeTrue()
        ->and(MdFinishedGood::query()->count())->toBe(2)
        ->and(FgMapping::query()->count())->toBe(4);

    unlink($file);
});

test('the PM import is idempotent, validates types and links PMs to FGs', function () {
    mdSaveFg('FG910', 'Linked FG');
    $file = tempnam(sys_get_temp_dir(), 'pm').'.csv';
    file_put_contents($file, "pm_code,name,pm_type,supplier,uom,description,fg_code\nPM-1,Tube 30ml,Primary,Acme,pcs,White,FG910\nPM-2,Carton,Secondary,,box,,NOFG\n,No code,primary,,,,\n");

    $this->artisan('master:import-pm', ['file' => $file, '--dry-run' => true])->assertSuccessful();
    expect(MdPackagingMaterial::query()->count())->toBe(0);

    $this->artisan('master:import-pm', ['file' => $file])->assertSuccessful();
    expect(MdPackagingMaterial::query()->count())->toBe(2)
        ->and(MdPackagingMaterial::query()->where('pm_code', 'PM-1')->value('pm_type'))->toBe('primary')
        ->and(DB::table('md_fg_packaging_materials')->where('fg_code', 'FG910')->pluck('pm_code')->all())->toBe(['PM-1']);

    $logs = MdChangeLog::query()->count();
    $this->artisan('master:import-pm', ['file' => $file])->assertSuccessful();
    expect(MdChangeLog::query()->count())->toBe($logs)
        ->and(DB::table('md_fg_packaging_materials')->count())->toBe(1);

    unlink($file);
});

// ------------------------------------------------------------ internal API

test('the internal API needs the token and the allowed IP', function () {
    mdInternal(['fg_code' => 'FG1', 'name' => 'X'], headers: [])->assertUnauthorized();
    mdInternal(['fg_code' => 'FG1', 'name' => 'X'], headers: ['X-Internal-Token' => 'nope'])->assertUnauthorized();

    config(['services.internal_api.allowed_ips' => '10.0.0.1']);
    test()->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
        ->postJson('/api/internal/master-data/finished-goods', ['fg_code' => 'FG1', 'name' => 'X'], ['X-Internal-Token' => 'secret-token'])
        ->assertForbidden();

    expect(MdFinishedGood::query()->count())->toBe(0);
});

test('IPC upserts an FG with its bulks and the change is logged as coming from IPC', function () {
    mdInternal(['actor' => 'Budi QC', 'fg_code' => 'fg1000', 'name' => 'IPC product', 'bulk_codes' => ['b1', 'b2']])
        ->assertOk()->assertJson(['fg_code' => 'FG1000', 'action' => 'create']);

    $fg = MdFinishedGood::query()->where('fg_code', 'FG1000')->firstOrFail();
    $log = MdChangeLog::query()->where('entity', 'finished_good')->where('entity_key', 'FG1000')->firstOrFail();
    expect($fg->source)->toBe('ipc_app')
        ->and($fg->created_by_name)->toBe('Budi QC')
        ->and($log->source_app)->toBe('ipc')
        ->and($log->actor_name)->toBe('Budi QC')
        ->and(DB::table('md_fg_bulks')->where('fg_code', 'FG1000')->count())->toBe(2);

    mdInternal(['actor' => 'Budi QC', 'fg_code' => 'FG1000', 'name' => 'IPC product'])->assertOk()->assertJson(['action' => 'unchanged']);
});

test('the internal API cannot set brand, PM links or dummy codes', function () {
    MdPackagingMaterial::create(['pm_code' => 'PM1', 'name' => 'Tube']);

    mdInternal(['actor' => 'IPC', 'fg_code' => 'FG1100', 'name' => 'X', 'brand_customer' => 'Hacked', 'pm_codes' => ['PM1']])->assertOk();
    $fg = MdFinishedGood::query()->where('fg_code', 'FG1100')->firstOrFail();
    expect($fg->brand_customer)->toBeNull()
        ->and(DB::table('md_fg_packaging_materials')->count())->toBe(0);

    mdInternal(['actor' => 'IPC', 'fg_code' => 'FG-0001', 'name' => 'Dummy'])->assertStatus(422);
    mdInternal(['actor' => 'IPC', 'fg_code' => 'BAD CODE', 'name' => 'Spaces'])->assertStatus(422);
});

test('the batch endpoint saves valid rows, reports bad ones per row and caps the size', function () {
    $response = mdInternal(['actor' => 'Import', 'rows' => [
        ['fg_code' => 'FG1200', 'name' => 'One', 'bulk_codes' => ['B1']],
        ['fg_code' => 'FG1201', 'name' => ''],
        ['fg_code' => 'FG1202', 'name' => 'Three'],
    ]], 'finished-goods/batch')->assertOk();

    expect($response->json('created'))->toBe(2)
        ->and($response->json('errors'))->toHaveCount(1)
        ->and($response->json('errors.0.row'))->toBe(1)
        ->and(MdFinishedGood::query()->count())->toBe(2);

    mdInternal(['rows' => []], 'finished-goods/batch')->assertStatus(422);
    mdInternal(['rows' => array_fill(0, 501, ['fg_code' => 'X', 'name' => 'X'])], 'finished-goods/batch')->assertStatus(422);
});

test('the internal API adds and removes single bulk codes without replacing the whole list', function () {
    mdInternal(['actor' => 'Budi', 'fg_code' => 'FG1300', 'name' => 'Inc', 'bulk_codes' => ['B1', 'B2'], 'primary_bulk_code' => 'B2'])->assertOk();

    mdInternal(['actor' => 'Budi', 'fg_code' => 'FG1300', 'name' => 'Inc', 'add_bulk_codes' => ['b3']])->assertOk();
    expect(DB::table('md_fg_bulks')->where('fg_code', 'FG1300')->orderBy('bulk_code')->pluck('is_primary', 'bulk_code')->map(fn ($v) => (bool) $v)->all())
        ->toBe(['B1' => false, 'B2' => true, 'B3' => false]);

    mdInternal(['actor' => 'Budi', 'fg_code' => 'FG1300', 'name' => 'Inc', 'remove_bulk_codes' => ['B1', 'B2']])->assertOk();
    expect(DB::table('md_fg_bulks')->where('fg_code', 'FG1300')->pluck('bulk_code')->all())->toBe(['B3']);
});

// ------------------------------------------------- picking an FG anywhere

test('picking an FG creates its legacy products row once and returns the same id afterwards', function () {
    MdFinishedGood::create(['fg_code' => 'FG900', 'name' => 'Seeded Serum', 'source' => 'ipc_seed', 'is_active' => true, 'is_verified' => false]);
    expect(Product::query()->where('finish_good_code', 'FG900')->count())->toBe(0);

    $first = $this->actingAs(mdUser('PIE'))->postJson(route('validation.fg.resolve'), ['fg_code' => 'FG900'])
        ->assertOk()->assertJsonPath('fg_code', 'FG900')->assertJsonPath('name', 'Seeded Serum')->json('product_id');

    $second = $this->postJson(route('validation.fg.resolve'), ['fg_code' => 'FG900'])->assertOk()->json('product_id');

    expect($second)->toBe($first)
        ->and(Product::query()->where('finish_good_code', 'FG900')->count())->toBe(1)
        ->and(Product::query()->findOrFail($first)->product_name)->toBe('Seeded Serum');
});

test('resolving an FG reuses an existing products row for the same code', function () {
    $existing = Product::create(['product_name' => 'Old name', 'finish_good_code' => 'FG901', 'is_active' => 1]);
    MdFinishedGood::create(['fg_code' => 'FG901', 'name' => 'Central name', 'source' => 'ipc_seed', 'is_active' => true, 'is_verified' => false]);

    $this->actingAs(mdUser('PIE'))->postJson(route('validation.fg.resolve'), ['fg_code' => 'FG901'])
        ->assertOk()->assertJsonPath('product_id', $existing->id);
});

test('resolving an FG is refused for viewers, unknown codes and inactive FGs', function () {
    MdFinishedGood::create(['fg_code' => 'FG902', 'name' => 'Off', 'source' => 'manual', 'is_active' => false, 'is_verified' => false]);
    MdFinishedGood::create(['fg_code' => 'FG903', 'name' => 'On', 'source' => 'manual', 'is_active' => true, 'is_verified' => false]);

    $this->actingAs(mdUser('PIE', 'Viewer'))->postJson(route('validation.fg.resolve'), ['fg_code' => 'FG903'])->assertForbidden();

    $staff = mdUser('PIE');
    $this->actingAs($staff)->postJson(route('validation.fg.resolve'), ['fg_code' => 'FG902'])->assertNotFound();
    $this->actingAs($staff)->postJson(route('validation.fg.resolve'), ['fg_code' => 'NOPE'])->assertNotFound();
});

// ------------------------------------------------- Mixing picks a Bulk

test('the product search offers Bulk codes only when asked (bulk_only drops the FGs), and picking one makes a mirror row', function () {
    MdBulk::create(['bulk_code' => '6096090193', 'name' => 'RAD Thunder Lash Bulk V2', 'source' => 'manual', 'is_active' => true]);

    $plain = $this->actingAs(mdUser('PIE'))->getJson(route('validation.fg.search', ['q' => 'Thunder']))->assertOk()->json();
    expect($plain)->toBe([]);

    $withBulk = $this->getJson(route('validation.fg.search', ['q' => 'Thunder', 'include_bulk' => 1]))->assertOk()->json();
    expect($withBulk)->toHaveCount(1)->and($withBulk[0]['kind'])->toBe('bulk')->and($withBulk[0]['fg_code'])->toBe('6096090193');

    MdFinishedGood::create(['fg_code' => 'FG-THUNDER', 'name' => 'Thunder FG', 'source' => 'manual', 'is_active' => true, 'is_verified' => false]);
    $bulkOnly = $this->getJson(route('validation.fg.search', ['q' => 'Thunder', 'bulk_only' => 1]))->assertOk()->json();
    expect($bulkOnly)->toHaveCount(1)->and($bulkOnly[0]['kind'])->toBe('bulk');

    $first = $this->postJson(route('validation.fg.resolve'), ['fg_code' => '6096090193', 'kind' => 'bulk'])
        ->assertOk()->assertJsonPath('name', 'RAD Thunder Lash Bulk V2')->json('product_id');
    $second = $this->postJson(route('validation.fg.resolve'), ['fg_code' => '6096090193', 'kind' => 'bulk'])->json('product_id');

    expect($second)->toBe($first)
        ->and(Product::query()->findOrFail($first)->finish_good_code)->toBe('6096090193');
});

// ------------------------------------------------- one door for Bulk

test('the FG form refuses a Bulk code that is not in the Bulk master, row input and paste alike', function () {
    $pie = mdPie();

    $this->actingAs($pie)->post(route('master-data.fg.store'), ['fg_code' => 'FG800', 'name' => 'X', 'bulk_codes' => 'TYPO1'])
        ->assertSessionHasErrors('bulk_codes');
    expect(MdBulk::query()->where('bulk_code', 'TYPO1')->exists())->toBeFalse()
        ->and(MdFinishedGood::query()->where('fg_code', 'FG800')->exists())->toBeFalse();

    $this->actingAs($pie)->post(route('master-data.fg.store'), ['fg_code' => 'FG801', 'name' => 'Y', 'bom_text' => '6729050093 Unknown bulk'])
        ->assertSessionHasErrors();
});

test('an inactive Bulk cannot be newly linked, but one already linked to the FG stays', function () {
    $pie = mdPie();
    MdBulk::create(['bulk_code' => 'OFF1', 'name' => 'Off', 'source' => 'manual', 'is_active' => false]);

    $this->actingAs($pie)->post(route('master-data.fg.store'), ['fg_code' => 'FG802', 'name' => 'Z', 'bulk_codes' => 'OFF1'])
        ->assertSessionHasErrors('bulk_codes');

    DB::table('md_finished_goods')->insert(['fg_code' => 'FG803', 'name' => 'Old', 'is_active' => 1, 'is_verified' => 0, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('md_fg_bulks')->insert(['fg_code' => 'FG803', 'bulk_code' => 'OFF1', 'is_primary' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $id = (int) DB::table('md_finished_goods')->where('fg_code', 'FG803')->value('id');

    $this->actingAs($pie)->post(route('master-data.fg.store'), ['id' => $id, 'fg_code' => 'FG803', 'name' => 'Old renamed', 'bulk_codes' => 'OFF1'])
        ->assertSessionHasNoErrors();
});

test('the bulk search lists active Bulks and the inline add saves into the Bulk master and answers JSON', function () {
    MdBulk::create(['bulk_code' => 'BS1', 'name' => 'Serum bulk', 'source' => 'manual', 'is_active' => true]);
    MdBulk::create(['bulk_code' => 'BS2', 'name' => 'Serum off', 'source' => 'manual', 'is_active' => false]);
    $pie = mdPie();

    $found = $this->actingAs($pie)->getJson(route('master-data.bulk.search', ['q' => 'Serum']))->assertOk()->json();
    expect($found)->toHaveCount(1)->and($found[0]['code'])->toBe('BS1');

    $this->postJson(route('master-data.bulk.quick'), ['bulk_code' => ' new9 ', 'name' => 'Brand new'])
        ->assertOk()->assertJsonPath('code', 'NEW9')->assertJsonPath('name', 'Brand new');
    expect(MdBulk::query()->where('bulk_code', 'NEW9')->exists())->toBeTrue();

    $this->postJson(route('master-data.bulk.quick'), ['bulk_code' => 'NEW9'])->assertStatus(422);

    $this->actingAs(mdUser('PIE', 'Viewer'))->postJson(route('master-data.bulk.quick'), ['bulk_code' => 'NOPE1'])->assertForbidden();
});
