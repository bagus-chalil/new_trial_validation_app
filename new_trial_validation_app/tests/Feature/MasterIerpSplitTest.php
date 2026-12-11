<?php

use App\Models\MdBulk;
use App\Models\MdFinishedGood;
use App\Models\MdIerpItem;
use App\Models\MdPackagingMaterial;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/*
 * Master data split by iERP supply type (2026-12-11): 1 FG, 2 WIP, 3 Bulk,
 * 6 Raw Material, 7 Packaging Material. Type 4 and blanks are not imported.
 */

function ierpEditor(): User
{
    return User::factory()->create(['role' => 'Staff', 'department' => 'QA']);
}

function ierpCsv(array $rows): string
{
    $path = tempnam(sys_get_temp_dir(), 'ierp').'.csv';
    $handle = fopen($path, 'w');
    fputcsv($handle, ['id', 'item_code', 'item_name', 'supply_type', 'management_type_name', 'status', 'status_name', 'order_request_date', 'created_at', 'updated_at', 'unit', 'management_type', 'is_partial'], ',', '"', '');
    foreach ($rows as [$code, $name, $type, $status]) {
        fputcsv($handle, ['uuid-'.$code, $code, $name, $type, 'Mgmt '.$type, $status, '', '', '2026-01-08 04:09:57.013', '2026-01-08 06:36:29.634', $type === '7' ? 'EA' : '', '', 'false'], ',', '"', '');
    }
    fclose($handle);

    return $path;
}

function ierpFixture(): string
{
    return ierpCsv([
        ['611000001', 'iERP FG name', '1', 'N'],      // existing FG, curated name kept
        ['611000002', 'New FG from iERP', '1', 'N'],  // new FG
        ['611000003', 'Old FG', '1', 'Z'],            // new, discontinued -> inactive
        ['6110000013', 'Bulk sold as FG', '3', 'N'],  // FG master row that is really a Bulk
        ['611000001201', 'WIP in pan', '2', 'N'],
        ['4000674', 'FDLQ183 BASE', '4', 'N'],        // type 4: not imported
        ['6007856', 'Pearl base', '6', 'N'],
        ['612424010710', 'Bottle', '7', 'N'],
        ['', 'no code', '1', 'N'],
    ]);
}

beforeEach(function () {
    MdFinishedGood::query()->insert([
        ['fg_code' => '611000001', 'name' => 'Curated name', 'is_active' => true, 'source' => 'ipc_seed', 'created_at' => now(), 'updated_at' => now()],
        ['fg_code' => '6110000013', 'name' => 'Pepsodent bulk', 'is_active' => true, 'source' => 'ipc_seed', 'created_at' => now(), 'updated_at' => now()],
        ['fg_code' => '699999999', 'name' => 'Only in the app', 'is_active' => true, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()],
    ]);
});

test('the import splits items by supply type and tags the masters without renaming or deleting', function () {
    $file = ierpFixture();
    $products = Product::query()->count();

    $this->artisan('master:import-ierp-items', ['file' => $file])->assertSuccessful();

    expect(MdIerpItem::query()->pluck('supply_type', 'item_code')->sortKeys()->all())->toEqual(collect([
        '6007856' => '6', '611000001' => '1', '611000001201' => '2', '611000002' => '1',
        '611000003' => '1', '6110000013' => '3', '612424010710' => '7',
    ])->sortKeys()->all());

    $kept = MdFinishedGood::query()->where('fg_code', '611000001')->first();
    expect($kept->name)->toBe('Curated name')
        ->and($kept->getAttribute('ierp_supply_type'))->toBe('1')
        ->and($kept->is_verified)->toBeTrue();

    $new = MdFinishedGood::query()->where('fg_code', '611000002')->first();
    expect($new->source)->toBe('ierp')->and($new->is_active)->toBeTrue();
    expect(MdFinishedGood::query()->where('fg_code', '611000003')->value('is_active'))->toBeFalsy();

    // Filed under Bulk in iERP: flagged, still active (no --deactivate-mismatched), and a Bulk row exists.
    $mismatch = MdFinishedGood::query()->where('fg_code', '6110000013')->first();
    expect($mismatch->getAttribute('ierp_supply_type'))->toBe('3')->and($mismatch->is_active)->toBeTrue();
    expect(MdBulk::query()->where('bulk_code', '6110000013')->exists())->toBeTrue();

    expect(MdFinishedGood::query()->where('fg_code', '699999999')->value('ierp_supply_type'))->toBeNull();
    expect(MdPackagingMaterial::query()->where('pm_code', '612424010710')->value('uom'))->toBe('EA');

    // No legacy products mirror rows for imported FGs: those are made only on pick.
    expect(Product::query()->count())->toBe($products);

    // Idempotent.
    $this->artisan('master:import-ierp-items', ['file' => $file])->assertSuccessful();
    expect(MdIerpItem::query()->count())->toBe(7)
        ->and(MdFinishedGood::query()->count())->toBe(5);
});

test('dry run writes nothing and --deactivate-mismatched switches off wrongly filed rows', function () {
    $file = ierpFixture();

    $this->artisan('master:import-ierp-items', ['file' => $file, '--dry-run' => true])->assertSuccessful();
    expect(MdIerpItem::query()->count())->toBe(0)->and(MdFinishedGood::query()->count())->toBe(3);

    $this->artisan('master:import-ierp-items', ['file' => $file, '--deactivate-mismatched' => true])->assertSuccessful();
    expect(MdFinishedGood::query()->where('fg_code', '6110000013')->value('is_active'))->toBeFalsy()
        ->and(MdFinishedGood::query()->where('fg_code', '611000001')->value('is_active'))->toBeTruthy();
});

test('WIP and Raw Material tabs list the iERP copy and the iERP filters work', function () {
    $this->artisan('master:import-ierp-items', ['file' => ierpFixture()])->assertSuccessful();
    $user = User::factory()->create(['role' => 'Viewer', 'department' => 'PROD']);

    $this->actingAs($user)->get(route('master-data.index', ['tab' => 'wip']))
        ->assertInertia(fn ($p) => $p->where('tab', 'wip')->where('items.total', 1)
            ->where('items.data.0.code', '611000001201')->where('counts.wip', 1)->where('counts.rm', 1));
    $this->actingAs($user)->get(route('master-data.index', ['tab' => 'rm']))
        ->assertInertia(fn ($p) => $p->where('items.data.0.code', '6007856'));

    $this->actingAs($user)->get(route('master-data.index', ['tab' => 'fg', 'status' => 'ierp_mismatch']))
        ->assertInertia(fn ($p) => $p->where('items.total', 1)->where('items.data.0.fg_code', '6110000013')
            ->where('items.data.0.ierp_supply_type', '3'));
    $this->actingAs($user)->get(route('master-data.index', ['tab' => 'fg', 'status' => 'not_in_ierp']))
        ->assertInertia(fn ($p) => $p->where('items.total', 1)->where('items.data.0.fg_code', '699999999'));
});

test('PM codes are searched on the server, never sent in full', function () {
    $this->artisan('master:import-ierp-items', ['file' => ierpFixture()])->assertSuccessful();
    $user = ierpEditor();

    $this->actingAs($user)->get(route('master-data.index', ['tab' => 'fg']))
        ->assertInertia(fn ($p) => $p->missing('pmOptions'));
    $this->actingAs($user)->getJson(route('master-data.pm.search', ['q' => 'bottle']))
        ->assertOk()->assertExactJson([['code' => '612424010710', 'name' => 'Bottle']]);
});

test('a code that iERP files under another supply type cannot be added to the wrong master', function () {
    $this->artisan('master:import-ierp-items', ['file' => ierpFixture()])->assertSuccessful();
    DB::table('md_bulks')->where('bulk_code', '6110000013')->delete();
    $editor = ierpEditor();

    $this->actingAs($editor)->post(route('master-data.fg.store'), ['fg_code' => '6007856', 'name' => 'Pearl'])
        ->assertSessionHasErrors('fg_code');
    $this->actingAs($editor)->post(route('master-data.pm.store'), ['pm_code' => '611000002', 'name' => 'X'])
        ->assertSessionHasErrors('pm_code');
    $this->actingAs($editor)->post(route('master-data.bulk.store'), ['bulk_code' => '6110000013', 'name' => 'Bulk'])
        ->assertSessionDoesntHaveErrors();
});
