<?php

namespace Tests\Feature;

use App\Actions\Batches\AssignBatchRunReferences;
use App\Actions\Batches\ImportFgBatches;
use App\Models\FgBatch;
use App\Models\IpcBatch;
use App\Models\MasterLine;
use App\Models\MasterProduct;
use App\Models\MasterProductBulkCode;
use App\Models\StartupCheck;
use App\Models\User;
use App\Services\CentralMaster\ImDirectory;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Trial Validation v2.0 Tahap 7b: IPC reads the effective IM (advisory), imports
 * FG Batch Numbers and gives every new batch a Run ID. The QA IM master is faked
 * as vd_im_* tables on a separate sqlite connection (production: read-only machine_master).
 */
class ImMasterAndRunIdTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.connections.central_fake' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'database.machine_master_connection' => 'central_fake',
        ]);
        $this->createCentre();
    }

    protected function tearDown(): void
    {
        foreach (['vd_im_parameters', 'vd_im_revisions', 'vd_im_masters'] as $table) {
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
        $schema = Schema::connection('central_fake');
        $schema->create('vd_im_masters', function (Blueprint $t) {
            $t->id();
            $t->string('fg_code', 60);
        });
        $schema->create('vd_im_revisions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('master_id');
            $t->unsignedSmallInteger('revision_no')->default(1);
            $t->string('im_number', 255);
            $t->string('status', 20)->default('Draft');
            $t->date('effective_from')->nullable();
            $t->dateTime('effective_at')->nullable();
            $t->string('description', 255)->default('');
        });
        $schema->create('vd_im_parameters', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('revision_id');
            $t->string('section', 30);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->string('code', 80)->nullable();
            $t->string('name', 255)->default('');
            $t->text('specification')->nullable();
            $t->decimal('value_min', 12, 3)->nullable();
            $t->decimal('value_max', 12, 3)->nullable();
            $t->string('unit', 20)->nullable();
        });
    }

    /** Master for FG-1: rev 1 Superseded, rev 2 Effective (with a weight limit), rev 3 Scheduled. */
    private function seedMaster(string $fg = 'FG-1'): void
    {
        $masterId = $this->centre()->table('vd_im_masters')->insertGetId(['fg_code' => $fg]);
        foreach ([
            ['revision_no' => 1, 'im_number' => 'IM-A REV1', 'status' => 'Superseded'],
            ['revision_no' => 2, 'im_number' => 'IM-A REV2', 'status' => 'Effective', 'effective_from' => '2026-11-01', 'description' => 'Toner'],
            ['revision_no' => 3, 'im_number' => 'IM-A REV3', 'status' => 'Scheduled'],
        ] as $revision) {
            $this->centre()->table('vd_im_revisions')->insert(['master_id' => $masterId] + $revision);
        }
        $revisionId = $this->centre()->table('vd_im_revisions')->where('revision_no', 2)->value('id');
        $this->centre()->table('vd_im_parameters')->insert(['revision_id' => $revisionId, 'section' => 'weight', 'code' => 'A.3', 'name' => 'Berat bruto', 'value_min' => 1330, 'value_max' => 1410, 'unit' => 'g']);
        $this->centre()->table('vd_im_parameters')->insert(['revision_id' => $revisionId, 'section' => 'bom', 'code' => 'X', 'name' => 'Bukan parameter kunci']);
    }

    private function makeBatch(string $fg = 'FG-1', string $noBatch = '26X001/AAA'): IpcBatch
    {
        $product = MasterProduct::query()->firstOrCreate(['fg_code' => $fg], ['product_name' => 'Product', 'is_active' => true]);
        $line = MasterLine::query()->firstOrCreate(['code' => 'L1'], ['name' => 'Line 1', 'category' => 'Skincare', 'area' => 'A', 'is_active' => true]);

        return IpcBatch::create([
            'master_product_id' => $product->id,
            'no_batch' => $noBatch,
            'master_line_id' => $line->id,
            'created_by' => User::factory()->create()->id,
            'current_stage' => IpcBatch::STAGE_STARTUP,
            'flow_type' => IpcBatch::FLOW_FULL,
        ]);
    }

    public function test_effective_revision_is_returned_with_key_parameters_only(): void
    {
        $this->seedMaster();

        $info = ImDirectory::forFg('fg-1');

        $this->assertTrue($info['available']);
        $this->assertSame('IM-A REV2', $info['effective']['number']);
        $this->assertSame(2, $info['effective']['revision_no']);
        $this->assertSame('2026-11-01', $info['effective']['effective_from']);
        $this->assertCount(1, $info['effective']['key_parameters']);
        $this->assertSame(['1330', '1410', 'g'], [
            $info['effective']['key_parameters'][0]['min'],
            $info['effective']['key_parameters'][0]['max'],
            $info['effective']['key_parameters'][0]['unit'],
        ]);
    }

    public function test_typed_number_is_matched_against_the_master(): void
    {
        $this->seedMaster();
        $info = ImDirectory::forFg('FG-1');

        $this->assertSame('effective', ImDirectory::match($info, ' im-a  rev2 '));
        $this->assertSame('superseded', ImDirectory::match($info, 'IM-A REV1'));
        $this->assertSame('not_effective', ImDirectory::match($info, 'IM-A REV3'));
        $this->assertSame('unknown_number', ImDirectory::match($info, 'IM-ZZZ'));
        $this->assertSame('empty', ImDirectory::match($info, ''));
        $this->assertSame('no_master', ImDirectory::match(ImDirectory::forFg('FG-NOPE'), 'IM-A REV2'));
    }

    public function test_unreadable_master_is_unavailable_and_never_throws(): void
    {
        config(['database.machine_master_connection' => 'does_not_exist']);

        $info = ImDirectory::forFg('FG-1');

        $this->assertFalse($info['available']);
        $this->assertSame('unavailable', ImDirectory::match($info, 'IM-A REV2'));
    }

    public function test_batch_page_and_startup_page_get_the_im_check(): void
    {
        $this->seedMaster();
        $batch = $this->makeBatch();
        StartupCheck::query()->create(['ipc_batch_id' => $batch->id, 'user_id' => $batch->created_by, 'im_document_number' => 'IM-A REV1']);
        $this->actingAs(User::factory()->create());

        $this->get("/batches/{$batch->id}")->assertOk()->assertInertia(
            fn ($page) => $page->where('imCheck.saved_status', 'superseded')
                ->where('imCheck.info.effective.number', 'IM-A REV2')
                ->where('imCheck.fg_code', 'FG-1'),
        );
        $this->get("/batches/{$batch->id}/startup-check")->assertOk()->assertInertia(
            fn ($page) => $page->where('imCheck.info.effective.revision_no', 2),
        );
    }

    public function test_new_batches_get_sequential_run_ids_and_old_batches_stay_null(): void
    {
        $old = $this->makeBatch(noBatch: '26X001/OLD');
        $this->assertNull($old->run_id);

        $action = app(AssignBatchRunReferences::class);
        $first = $action->handle($this->makeBatch(noBatch: '26X002/AAA')->load('masterProduct'));
        $second = $action->handle($this->makeBatch(noBatch: '26X003/AAA')->load('masterProduct'));

        $year = now()->format('Y');
        $this->assertSame("RUN-{$year}-00001", $first->run_id);
        $this->assertSame("RUN-{$year}-00002", $second->run_id);
        $this->assertSame("RUN-{$year}-00003", $action->nextRunId());
        $this->assertSame('RUN-2031-00001', $action->nextRunId(2031));
    }

    public function test_batch_creation_form_assigns_run_id_and_links_an_imported_fg_batch(): void
    {
        $this->actingAs(User::factory()->create());
        $product = MasterProduct::create(['fg_code' => 'FG-1', 'product_name' => 'Product 1', 'is_active' => true]);
        $bulk = MasterProductBulkCode::create(['master_product_id' => $product->id, 'bulk_code' => 'BULK-1', 'is_active' => true]);
        $fg = FgBatch::create(['fg_code' => 'FG-1', 'fg_batch_no' => '26X001/AAA']);

        $this->post('/batches', [
            'master_product_id' => $product->id,
            'master_product_bulk_code_ids' => [$bulk->id],
            'no_batch' => '26X001/AAA',
            'shelf_life_months' => 36,
            'flow_type' => IpcBatch::FLOW_FULL,
        ])->assertRedirect();

        $batch = IpcBatch::query()->where('no_batch', '26X001/AAA')->firstOrFail();
        $this->assertStringStartsWith('RUN-'.now()->format('Y').'-', (string) $batch->run_id);
        $this->assertSame($fg->id, $batch->fg_batch_id);
    }

    public function test_fg_batch_csv_import_is_idempotent_and_keeps_same_batch_no_on_different_fgs(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'fgb').'.csv';
        file_put_contents($path, "\xEF\xBB\xBFFG Code;FG Batch Number;Qty;Date\nfg-1;b001;1.234,5;02/12/2026\nFG-2;B001;10;2026-12-03\n;B002;1;\n");

        $import = app(ImportFgBatches::class);
        $dry = $import->handle($path, null, true);
        $this->assertSame(2, $dry['created']);
        $this->assertSame(0, FgBatch::count());

        $result = $import->handle($path);
        $this->assertSame(2, $result['created']);
        $this->assertSame(1, $result['skipped']);
        $this->assertSame(2, FgBatch::count());
        $this->assertSame('1234.500', FgBatch::where('fg_code', 'FG-1')->value('qty'));
        $this->assertSame('2026-12-02', FgBatch::where('fg_code', 'FG-1')->first()->batch_date->toDateString());

        $again = $import->handle($path);
        $this->assertSame(0, $again['created']);
        $this->assertSame(2, $again['updated']);
        $this->assertSame(2, FgBatch::count());

        unlink($path);
    }

    public function test_import_links_unlinked_new_batches_but_never_old_ones(): void
    {
        $new = $this->makeBatch(noBatch: 'B001');
        app(AssignBatchRunReferences::class)->handle($new->load('masterProduct'));
        $old = $this->makeBatch(noBatch: 'B001');

        $path = tempnam(sys_get_temp_dir(), 'fgb').'.csv';
        file_put_contents($path, "fg_code,fg_batch_no\nFG-1,B001\n");
        $result = app(ImportFgBatches::class)->handle($path);
        unlink($path);

        $this->assertSame(1, $result['linked']);
        $this->assertNotNull($new->fresh()->fg_batch_id);
        $this->assertNull($old->fresh()->fg_batch_id);
    }

    public function test_import_rejects_a_file_without_the_required_columns(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'fgb').'.csv';
        file_put_contents($path, "foo,bar\n1,2\n");

        $this->expectException(\InvalidArgumentException::class);
        try {
            app(ImportFgBatches::class)->handle($path);
        } finally {
            unlink($path);
        }
    }
}
