<?php

namespace Tests\Feature;

use App\Imports\ImportPlan;
use App\Imports\MasterProductsImportProcessor;
use App\Models\MasterProduct;
use App\Models\MasterProductBulkCode;
use App\Models\User;
use App\Services\CentralMaster\CentralMasterUnavailable;
use App\Services\CentralMaster\SyncCentralMasterProducts;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Trial Validation v2.0 Tahap M part 2: Master Produk is a synced copy of the central
 * FG / Bulk master (md_*), and IPC edits are written through the internal API first.
 */
class CentralMasterSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // In production the centre is another app's DB; in tests md_* are tables on the default connection.
        config([
            'database.connections.central_fake' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'database.machine_master_connection' => 'central_fake',
            'services.trial_app.token' => 'test-token',
            'services.trial_app.url' => 'http://central.test',
            'services.trial_app.public_url' => 'http://central.example',
        ]);
        $this->createCentre();
    }

    protected function tearDown(): void
    {
        foreach (['md_fg_bulks', 'md_bulks', 'md_finished_goods', 'trials_header'] as $table) {
            Schema::connection('central_fake')->dropIfExists($table);
        }
        parent::tearDown();
    }

    private function centre(): Connection
    {
        return DB::connection('central_fake');
    }

    private function createCentre(): void
    {
        Schema::connection('central_fake')->create('md_finished_goods', function (Blueprint $t) {
            $t->id();
            $t->string('fg_code', 60);
            $t->string('name', 255);
            $t->boolean('is_active')->default(true);
            $t->timestamp('deleted_at')->nullable();
        });
        Schema::connection('central_fake')->create('md_bulks', function (Blueprint $t) {
            $t->id();
            $t->string('bulk_code', 60);
            $t->timestamp('deleted_at')->nullable();
        });
        Schema::connection('central_fake')->create('md_fg_bulks', function (Blueprint $t) {
            $t->id();
            $t->string('fg_code', 60);
            $t->string('bulk_code', 60);
        });
    }

    /** @param  list<string>  $bulks */
    private function centralFg(string $code, string $name, array $bulks = [], bool $active = true, bool $deleted = false): void
    {
        $this->centre()->table('md_finished_goods')->insert(['fg_code' => $code, 'name' => $name, 'is_active' => $active, 'deleted_at' => $deleted ? now() : null]);
        foreach ($bulks as $bulk) {
            if (! $this->centre()->table('md_bulks')->where('bulk_code', $bulk)->exists()) {
                $this->centre()->table('md_bulks')->insert(['bulk_code' => $bulk]);
            }
            $this->centre()->table('md_fg_bulks')->insert(['fg_code' => $code, 'bulk_code' => $bulk]);
        }
    }

    private function activeBulks(MasterProduct $p): array
    {
        return $p->bulkCodes()->orderBy('bulk_code')->pluck('bulk_code')->all();
    }

    // ------------------------------------------------------------------ sync

    public function test_sync_creates_updates_restores_and_aligns_bulks_but_keeps_ipc_columns(): void
    {
        $this->centralFg('FG1', 'New one', ['B1', 'B2']);
        $this->centralFg('FG2', 'Renamed centrally', ['B9']);
        $this->centralFg('FG3', 'Back again', []);

        $fg2 = MasterProduct::create(['fg_code' => 'FG2', 'product_name' => 'Old name', 'shelf_life_months' => 30, 'coding_formula' => '["{BATCH3}"]', 'is_active' => true]);
        MasterProductBulkCode::create(['master_product_id' => $fg2->id, 'bulk_code' => 'B9', 'is_active' => true]);
        MasterProductBulkCode::create(['master_product_id' => $fg2->id, 'bulk_code' => 'GONE', 'is_active' => true]);
        $fg3 = MasterProduct::create(['fg_code' => 'FG3', 'product_name' => 'Back again', 'is_active' => true]);
        $fg3->delete();

        $result = app(SyncCentralMasterProducts::class)->apply();

        $this->assertTrue($result['available']);
        $fg1 = MasterProduct::where('fg_code', 'FG1')->firstOrFail();
        $this->assertSame('New one', $fg1->product_name);
        $this->assertSame(['B1', 'B2'], $this->activeBulks($fg1));

        $fg2->refresh();
        $this->assertSame('Renamed centrally', $fg2->product_name);
        $this->assertSame(30, $fg2->shelf_life_months);
        $this->assertSame('["{BATCH3}"]', $fg2->coding_formula);
        $this->assertSame(['B9'], $this->activeBulks($fg2));
        $this->assertSoftDeleted('master_product_bulk_codes', ['master_product_id' => $fg2->id, 'bulk_code' => 'GONE']);

        $this->assertNull(MasterProduct::find($fg3->id)->deleted_at, 'a product active in the centre is restored');
    }

    /** Centre after the iERP import (2026-12-11): source / iERP columns + a trial that references FGs. */
    private function withIerpColumns(): void
    {
        Schema::connection('central_fake')->table('md_finished_goods', function (Blueprint $t) {
            $t->string('source', 20)->default('manual');
            $t->string('ierp_status', 2)->nullable();
            $t->char('ierp_supply_type', 1)->nullable();
        });
        Schema::connection('central_fake')->create('trials_header', function (Blueprint $t) {
            $t->id();
            $t->string('finish_good_code', 60)->nullable();
        });
    }

    /** @param  array<string, mixed>  $attributes */
    private function setCentre(string $code, array $attributes): void
    {
        $this->centre()->table('md_finished_goods')->where('fg_code', $code)->update($attributes);
    }

    public function test_full_sync_only_creates_fgs_ipc_can_use(): void
    {
        $this->withIerpColumns();
        $this->centralFg('100000001', 'Used in a trial');
        $this->centralFg('100000002', 'Typed by hand');
        $this->centralFg('100000003', 'Only in iERP');
        $this->centralFg('100000004101', 'Semi finished (WIP)');
        $this->centralFg('100000005', 'Discontinued');
        $this->centralFg('100000006', 'Off', [], false);
        $this->centralFg('1000000073', 'Bulk filed as FG');
        $this->setCentre('100000001', ['source' => 'ierp', 'ierp_status' => 'N', 'ierp_supply_type' => '1']);
        $this->setCentre('100000003', ['source' => 'ierp', 'ierp_status' => 'N', 'ierp_supply_type' => '1']);
        $this->setCentre('100000004101', ['source' => 'manual', 'ierp_status' => 'N', 'ierp_supply_type' => '1']);
        $this->setCentre('100000005', ['source' => 'manual', 'ierp_status' => 'Z', 'ierp_supply_type' => '1']);
        $this->setCentre('1000000073', ['source' => 'legacy_product', 'ierp_supply_type' => '3']);
        $this->centre()->table('trials_header')->insert([['finish_good_code' => '100000001'], ['finish_good_code' => '1000000073']]);

        $r = app(SyncCentralMasterProducts::class)->apply();

        $this->assertSame(2, $r['created']);
        $this->assertSame(5, $r['skipped']);
        $this->assertEqualsCanonicalizing(['100000001', '100000002'], MasterProduct::pluck('fg_code')->all());
    }

    public function test_a_write_through_still_creates_any_fg_the_ipc_user_saved(): void
    {
        $this->withIerpColumns();
        $this->centralFg('100000003', 'Only in iERP');
        $this->setCentre('100000003', ['source' => 'ierp', 'ierp_status' => 'N', 'ierp_supply_type' => '1']);

        $r = app(SyncCentralMasterProducts::class)->apply('100000003');

        $this->assertSame(1, $r['created']);
        $this->assertTrue(MasterProduct::where('fg_code', '100000003')->exists());
    }

    public function test_full_sync_keeps_ipc_bulks_the_centre_does_not_know_and_names_from_old_trial_products(): void
    {
        $this->withIerpColumns();
        $this->centralFg('100000001', 'Short trial name');
        $this->setCentre('100000001', ['source' => 'legacy_product']);
        $p = MasterProduct::create(['fg_code' => '100000001', 'product_name' => 'Newer IPC name 15ml', 'is_active' => true]);
        MasterProductBulkCode::create(['master_product_id' => $p->id, 'bulk_code' => '1000000013', 'is_active' => true]);

        $sync = app(SyncCentralMasterProducts::class);
        $this->assertSame(['ok'], array_column($sync->plan()['rows'], 'action'));
        $sync->apply();

        $this->assertSame('Newer IPC name 15ml', $p->fresh()->product_name);
        $this->assertSame(['1000000013'], $this->activeBulks($p));

        // An explicit single-FG apply (after an IPC edit) still follows the centre fully.
        $sync->apply('100000001');
        $this->assertSame('Short trial name', $p->fresh()->product_name);
        $this->assertSame([], $this->activeBulks($p));
    }

    public function test_a_local_code_with_a_hidden_prefix_matches_the_centre_instead_of_getting_a_duplicate(): void
    {
        $this->centralFg('665501001', 'Tinted Balm', ['6655010013']);
        $p = MasterProduct::create(['fg_code' => "\u{2060}665501001", 'product_name' => 'Tinted Balm', 'is_active' => true]);

        $r = app(SyncCentralMasterProducts::class)->apply();

        $this->assertSame(0, $r['created']);
        $this->assertSame(0, $r['orphans']);
        $this->assertSame(1, MasterProduct::count());
        $this->assertSame(['6655010013'], $this->activeBulks($p));
        $this->assertSame("\u{2060}665501001", $p->fresh()->fg_code, 'the existing code is not rewritten');
    }

    public function test_sync_restores_a_bulk_that_comes_back_and_reports_local_only_products_without_touching_them(): void
    {
        $this->centralFg('FG1', 'One', ['B1']);
        $p = MasterProduct::create(['fg_code' => 'FG1', 'product_name' => 'One', 'is_active' => true]);
        $bulk = MasterProductBulkCode::create(['master_product_id' => $p->id, 'bulk_code' => 'B1', 'is_active' => true]);
        $bulk->delete();
        $orphan = MasterProduct::create(['fg_code' => 'LOCAL-ONLY', 'product_name' => 'Only here', 'is_active' => true]);

        $sync = app(SyncCentralMasterProducts::class);
        $plan = $sync->plan();
        $this->assertContains('orphan', array_column($plan['rows'], 'action'));

        $r = $sync->apply();

        $this->assertSame(1, $r['orphans']);
        $this->assertNull(MasterProductBulkCode::find($bulk->id)->deleted_at);
        $this->assertNull(MasterProduct::find($orphan->id)->deleted_at);
        $this->assertTrue((bool) MasterProduct::find($orphan->id)->is_active);
    }

    public function test_centre_inactive_flag_and_second_run_is_a_no_op(): void
    {
        $this->centralFg('FG1', 'One', [], false);
        $p = MasterProduct::create(['fg_code' => 'FG1', 'product_name' => 'One', 'is_active' => true]);

        app(SyncCentralMasterProducts::class)->apply();
        $this->assertFalse((bool) $p->fresh()->is_active);

        $actions = array_column(app(SyncCentralMasterProducts::class)->plan()['rows'], 'action');
        $this->assertSame(['ok'], $actions);
    }

    public function test_an_unreadable_centre_changes_nothing(): void
    {
        Schema::connection('central_fake')->dropIfExists('md_fg_bulks');
        $p = MasterProduct::create(['fg_code' => 'FG1', 'product_name' => 'One', 'is_active' => true]);

        $r = app(SyncCentralMasterProducts::class)->apply();

        $this->assertFalse($r['available']);
        $this->assertNull($p->fresh()->deleted_at);
        $this->artisan('products:sync-central-master --apply')->assertFailed();
    }

    public function test_the_command_is_a_dry_run_by_default(): void
    {
        $this->centralFg('FG1', 'One', ['B1']);

        $this->artisan('products:sync-central-master')->assertSuccessful();
        $this->assertSame(0, MasterProduct::count());

        $this->artisan('products:sync-central-master --apply')->assertSuccessful();
        $this->assertSame(1, MasterProduct::count());
    }

    // ----------------------------------------------------------- write-through

    public function test_a_new_product_is_written_to_the_centre_first_with_the_ipc_user_as_actor(): void
    {
        Http::fake(function (Request $request) {
            // The centre accepts and now holds the FG; the local read-back finds it.
            $this->centralFg('FG-NEW', 'From IPC', []);

            return Http::response(['fg_code' => 'FG-NEW', 'action' => 'create']);
        });
        $user = User::factory()->admin()->create(['name' => 'Budi QC']);

        $this->actingAs($user)
            ->post('/masters/products', ['fg_code' => 'FG-NEW', 'product_name' => 'From IPC', 'shelf_life_months' => 24, 'coding_formula' => '', 'is_active' => true])
            ->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $r) => $r->url() === 'http://central.test/api/internal/master-data/finished-goods'
            && $r->hasHeader('X-Internal-Token', 'test-token')
            && $r['actor'] === 'Budi QC' && $r['fg_code'] === 'FG-NEW' && $r['name'] === 'From IPC'
            && ! isset($r['shelf_life_months']) && ! isset($r['coding_formula']));
        $local = MasterProduct::where('fg_code', 'FG-NEW')->firstOrFail();
        $this->assertSame(24, $local->shelf_life_months);
    }

    public function test_an_unreachable_centre_saves_nothing_and_says_so(): void
    {
        Http::fake(fn () => throw new ConnectionException('down'));

        $this->actingAs(User::factory()->admin()->create())
            ->post('/masters/products', ['fg_code' => 'FG-X', 'product_name' => 'X', 'is_active' => true])
            ->assertSessionHas('error');

        $this->assertSame(0, MasterProduct::count());
    }

    public function test_a_centre_rejection_is_shown_and_nothing_is_saved(): void
    {
        Http::fake(['central.test/*' => Http::response(['message' => 'Invalid data', 'errors' => ['fg_code' => ['Dummy FG codes are not part of the master.']]], 422)]);

        $this->actingAs(User::factory()->admin()->create())
            ->post('/masters/products', ['fg_code' => 'FG-0001', 'product_name' => 'Dummy', 'is_active' => true])
            ->assertSessionHas('error');

        $this->assertSame(0, MasterProduct::count());
    }

    public function test_the_fg_code_cannot_be_changed_when_editing(): void
    {
        Http::fake(['central.test/*' => Http::response(['fg_code' => 'FG-1', 'action' => 'update'])]);
        $p = MasterProduct::create(['fg_code' => 'FG-1', 'product_name' => 'One', 'is_active' => true]);

        $this->actingAs(User::factory()->admin()->create())
            ->post('/masters/products', ['id' => $p->id, 'fg_code' => 'FG-1', 'product_name' => 'One renamed', 'is_active' => true])
            ->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $r) => $r['fg_code'] === 'FG-1' && $r['name'] === 'One renamed');
        $this->assertSame('One renamed', $p->fresh()->product_name);
    }

    public function test_adding_and_removing_one_bulk_sends_incremental_changes(): void
    {
        $this->centralFg('FG-1', 'One', ['B1']);
        Http::fake(function (Request $request) {
            if (isset($request['add_bulk_codes'])) {
                $this->centre()->table('md_bulks')->insert(['bulk_code' => 'B2']);
                $this->centre()->table('md_fg_bulks')->insert(['fg_code' => 'FG-1', 'bulk_code' => 'B2']);
            }
            if (isset($request['remove_bulk_codes'])) {
                $this->centre()->table('md_fg_bulks')->where('fg_code', 'FG-1')->where('bulk_code', 'B1')->delete();
            }

            return Http::response(['fg_code' => 'FG-1', 'action' => 'update']);
        });
        app(SyncCentralMasterProducts::class)->apply();
        $p = MasterProduct::where('fg_code', 'FG-1')->firstOrFail();
        $user = User::factory()->admin()->create();

        $this->actingAs($user)->post("/masters/products/{$p->id}/bulk-codes", ['bulk_code' => 'B2', 'is_active' => true])->assertSessionHasNoErrors();
        Http::assertSent(fn (Request $r) => ($r['add_bulk_codes'] ?? null) === ['B2'] && ! isset($r['bulk_codes']));
        $this->assertSame(['B1', 'B2'], $this->activeBulks($p));

        $b1 = $p->bulkCodes()->where('bulk_code', 'B1')->firstOrFail();
        $this->actingAs($user)->delete("/masters/products/{$p->id}/bulk-codes/{$b1->id}")->assertSessionHasNoErrors();
        Http::assertSent(fn (Request $r) => ($r['remove_bulk_codes'] ?? null) === ['B1']);
        $this->assertSame(['B2'], $this->activeBulks($p->fresh()));
    }

    public function test_delete_becomes_deactivate_and_the_product_stays(): void
    {
        $this->centralFg('FG-1', 'One', []);
        Http::fake(function (Request $request) {
            $this->centre()->table('md_finished_goods')->where('fg_code', 'FG-1')->update(['is_active' => false]);

            return Http::response(['fg_code' => 'FG-1', 'action' => 'update']);
        });
        app(SyncCentralMasterProducts::class)->apply();
        $p = MasterProduct::where('fg_code', 'FG-1')->firstOrFail();

        $this->actingAs(User::factory()->admin()->create())->delete("/masters/products/{$p->id}")->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $r) => $r['is_active'] === false);
        $p->refresh();
        $this->assertFalse((bool) $p->is_active);
        $this->assertNull($p->deleted_at);
    }

    // ------------------------------------------------------------------ import

    public function test_the_excel_import_writes_the_centre_in_one_batch_before_the_local_copy(): void
    {
        Http::fake(['central.test/*' => Http::response(['created' => 2, 'updated' => 0, 'unchanged' => 0, 'errors' => []])]);
        $processor = new MasterProductsImportProcessor;
        $processor->actAs('Siti QC');
        $plan = $processor->plan([
            ['row' => 2, 'data' => ['fg_code' => 'FG-A', 'nama_produk' => 'Alpha', 'bulk_code' => 'B1', 'shelf_life' => '24']],
            ['row' => 3, 'data' => ['fg_code' => 'FG-A', 'nama_produk' => 'Alpha', 'bulk_code' => 'B2', 'shelf_life' => '24']],
            ['row' => 4, 'data' => ['fg_code' => 'FG-B', 'nama_produk' => 'Beta', 'bulk_code' => '', 'shelf_life' => '']],
        ], fn () => null);
        $this->assertInstanceOf(ImportPlan::class, $plan);

        $processor->apply($plan, fn () => null);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r->url() === 'http://central.test/api/internal/master-data/finished-goods/batch'
            && $r['actor'] === 'Siti QC'
            && $r['rows'] === [
                ['fg_code' => 'FG-A', 'name' => 'Alpha', 'add_bulk_codes' => ['B1', 'B2']],
                ['fg_code' => 'FG-B', 'name' => 'Beta'],
            ]);
        $a = MasterProduct::where('fg_code', 'FG-A')->firstOrFail();
        $this->assertSame(24, $a->shelf_life_months);
        $this->assertSame(['B1', 'B2'], $this->activeBulks($a));
    }

    public function test_an_unreachable_centre_aborts_the_import_before_anything_is_saved(): void
    {
        Http::fake(fn () => throw new ConnectionException('down'));
        $processor = new MasterProductsImportProcessor;
        $plan = $processor->plan([['row' => 2, 'data' => ['fg_code' => 'FG-A', 'nama_produk' => 'Alpha', 'bulk_code' => '', 'shelf_life' => '']]], fn () => null);

        try {
            $processor->apply($plan, fn () => null);
            $this->fail('apply() should throw when the centre is unreachable');
        } catch (CentralMasterUnavailable) {
            $this->assertSame(0, MasterProduct::count());
        }
    }

    // -------------------------------------------------------------------- page

    public function test_the_products_page_links_to_the_central_master_and_can_sync_now(): void
    {
        $this->centralFg('FG1', 'One', ['B1']);
        $user = User::factory()->admin()->create();

        $this->actingAs($user)->get('/masters/products')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('centralMasterUrl', 'http://central.example/master-data'));

        $this->actingAs($user)->post('/masters/products/sync')->assertSessionHas('success');
        $this->assertSame(1, MasterProduct::where('fg_code', 'FG1')->count());
    }
}
