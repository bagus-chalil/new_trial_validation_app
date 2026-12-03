<?php

namespace Tests\Feature;

use App\Models\MasterLine;
use App\Models\User;
use App\Services\MachineMaster\MachineLineDirectory;
use App\Services\MachineMaster\SyncMasterLines;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Master Line follows the Machine Master (new_trial_validation_app, v2.0 Tahap 7a).
 */
class MachineMasterLinkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // In production the Machine Master lives in another app's DB; in tests it is a table on the default connection.
        config(['database.machine_master_connection' => config('database.default')]);
        $this->createMaster();
        foreach ([
            ['SC-01', 'Skincare', 'Jar Auto', 'Fillpack'],
            ['LC-01', 'Make Up', 'Lipcream Line 1', 'Filling'],
            ['HP-01', 'Make Up', 'Hot Pouring Line 1', null],
            ['LS-01', 'Make Up', 'Lipstick Line 1', 'Filling'],
        ] as [$code, $cat, $name, $ipc]) {
            $this->master($code, $cat, $name, $ipc);
        }
        $this->master('SC-99', 'Skincare', 'Gone', 'Fillpack', ['deleted_at' => now()]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('mc_lines');
        parent::tearDown();
    }

    private function createMaster(bool $withIpcColumn = true): void
    {
        Schema::dropIfExists('mc_lines');
        Schema::create('mc_lines', function (Blueprint $table) use ($withIpcColumn) {
            $table->id();
            $table->string('line_code', 30);
            $table->string('category', 40);
            if ($withIpcColumn) {
                $table->string('ipc_category', 20)->nullable();
            }
            $table->string('name', 200);
            $table->string('area', 120)->nullable();
            $table->string('status', 30)->default('Active');
            $table->boolean('is_active')->default(true);
            $table->timestamp('deleted_at')->nullable();
        });
    }

    private function master(string $code, string $category, string $name, ?string $ipc, array $extra = []): void
    {
        DB::table('mc_lines')->insert(['line_code' => $code, 'category' => $category, 'ipc_category' => $ipc, 'name' => $name] + $extra);
    }

    private function line(string $code, array $extra = []): MasterLine
    {
        return MasterLine::create(array_merge(['category' => 'Fillpack', 'area' => 'Skincare', 'code' => $code, 'name' => 'IPC '.$code, 'is_active' => true], $extra));
    }

    public function test_the_index_offers_active_master_lines_and_reports_unlinked_lines(): void
    {
        $this->line('SC 01', ['machine_line_code' => 'SC-01']);
        $this->line('MC (auto)', ['category' => 'Filling']);

        $this->actingAs(User::factory()->admin()->create())->get(route('master-lines.index'))->assertInertia(fn ($page) => $page
            ->has('machineLines', 4)
            ->where('machineLines.0.code', 'HP-01')
            ->where('masterAvailable', true)
            ->where('unlinkedCount', 1)
            ->where('lines.data.0.code', 'MC (auto)'));
    }

    public function test_sync_dry_run_writes_nothing(): void
    {
        $this->line('SC 01');

        $this->artisan('lines:sync-machine-master')->assertSuccessful();

        $this->assertSame(1, MasterLine::count());
        $this->assertNull(MasterLine::first()->machine_line_code);
    }

    public function test_sync_links_updates_creates_and_never_touches_unmatched_lines(): void
    {
        $sc = $this->line('SC 01');
        $ls = $this->line('LS 1', ['machine_line_code' => 'LS-01', 'category' => 'Fillpack', 'area' => 'Old', 'name' => 'Old name']);
        $mc = $this->line('MC (auto)', ['category' => 'Filling', 'area' => 'Make up', 'name' => 'Mascara Auto']);
        $hp = $this->line('HP', ['category' => 'Filling', 'area' => 'Make Up']);

        $this->artisan('lines:sync-machine-master', ['--apply' => true])->assertSuccessful();

        $sc->refresh();
        $this->assertSame('SC-01', $sc->machine_line_code);
        $this->assertSame('SC 01', $sc->code, 'the IPC code on printed reports never changes');
        $this->assertSame('IPC SC 01', $sc->name, 'the IPC name is kept');

        $ls->refresh();
        $this->assertSame(['Filling', 'Make Up', 'Old name', true], [$ls->category, $ls->area, $ls->name, $ls->is_active]);

        $this->assertSame('Mascara Auto', $mc->fresh()->name);
        $this->assertNull($mc->fresh()->machine_line_code);
        $this->assertNull($hp->fresh()->machine_line_code, 'HP-01 is not an IPC line in the master');

        $created = MasterLine::where('code', 'LC-01')->first();
        $this->assertNotNull($created, 'an IPC master line without an IPC row is created');
        $this->assertSame(['LC-01', 'Filling', 'Make Up', 'Lipcream Line 1'], [$created->machine_line_code, $created->category, $created->area, $created->name]);
        $this->assertNotEmpty($created->public_token);
        $this->assertFalse(MasterLine::where('code', 'SC-99')->exists(), 'deleted master lines are not created');

        $this->artisan('lines:sync-machine-master', ['--apply' => true])->assertSuccessful();
        $this->assertSame(5, MasterLine::count(), 'a second sync is idempotent');
    }

    public function test_sync_deactivates_lines_whose_master_line_is_gone_or_no_longer_ipc(): void
    {
        $gone = $this->line('SC 99', ['machine_line_code' => 'SC-99']);
        $notIpc = $this->line('HP', ['machine_line_code' => 'HP-01', 'name' => 'Keep me']);

        app(SyncMasterLines::class)->apply();

        $this->assertFalse($gone->fresh()->is_active);
        $this->assertFalse($notIpc->fresh()->is_active);
        $this->assertSame('Keep me', $notIpc->fresh()->name);
        $this->assertNotSoftDeleted('master_lines', ['id' => $gone->id]);
    }

    public function test_an_mu_code_only_links_when_the_ipc_categories_agree(): void
    {
        $this->master('MU-01', 'Make Up', 'Make Up 01', 'Packing');
        $this->master('MU-02', 'Make Up', 'Filling MU', 'Filling');
        $mu1 = $this->line('MU 01', ['category' => 'Packing', 'area' => 'Make Up']);
        $mu2 = $this->line('MU 02', ['category' => 'Packing', 'area' => 'Make Up']);

        app(SyncMasterLines::class)->apply();

        $this->assertSame('MU-01', $mu1->fresh()->machine_line_code);
        $this->assertNull($mu2->fresh()->machine_line_code);
        $this->assertSame(1, MasterLine::where('code', 'MU-02')->count(), 'the unmatched MU-02 master line gets its own IPC row');
    }

    public function test_a_line_deleted_in_ipc_is_not_recreated(): void
    {
        $this->line('SC 01', ['machine_line_code' => 'SC-01'])->delete();

        app(SyncMasterLines::class)->apply();

        $this->assertSame(0, MasterLine::where('machine_line_code', 'SC-01')->count());
    }

    public function test_an_unreachable_or_old_master_changes_nothing(): void
    {
        $line = $this->line('SC 01', ['machine_line_code' => 'SC-01']);

        config(['database.machine_master_connection' => 'does_not_exist']);
        $this->artisan('lines:sync-machine-master', ['--apply' => true])->assertFailed();
        $this->assertSame([], MachineLineDirectory::options());
        $this->assertFalse(MachineLineDirectory::exists('SC-01'));

        config(['database.machine_master_connection' => config('database.default')]);
        $this->createMaster(withIpcColumn: false);
        $this->assertFalse(app(SyncMasterLines::class)->apply()['available']);
        $this->assertTrue($line->fresh()->is_active);
    }

    public function test_sync_button_runs_the_sync_for_admins_only(): void
    {
        $this->actingAs(User::factory()->create())->post(route('master-lines.sync'))->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->post(route('master-lines.sync'))->assertRedirect()->assertSessionHas('success');

        $this->assertTrue(MasterLine::where('code', 'SC-01')->exists());
    }

    public function test_an_unlinked_line_can_be_linked_by_hand_and_then_follows_the_master(): void
    {
        $this->master('MS-01', 'Make Up', 'Mascara Line 1', 'Filling');
        $mc = $this->line('MC (auto)', ['category' => 'Filling', 'area' => 'Make up']);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->patch(route('master-lines.link', $mc), ['machine_line_code' => 'MS-01'])->assertRedirect()->assertSessionHas('success');

        $mc->refresh();
        $this->assertSame(['MS-01', 'IPC MC (auto)', 'MC (auto)', 'Make Up'], [$mc->machine_line_code, $mc->name, $mc->code, $mc->area]);
    }

    public function test_linking_rejects_unknown_used_or_already_linked_codes(): void
    {
        $admin = User::factory()->admin()->create();
        $linked = $this->line('SC 01', ['machine_line_code' => 'SC-01']);
        $free = $this->line('XX');

        $this->actingAs($admin)->patch(route('master-lines.link', $free), ['machine_line_code' => 'ZZ-01'])->assertSessionHasErrors('machine_line_code');
        $this->actingAs($admin)->patch(route('master-lines.link', $free), ['machine_line_code' => 'SC-99'])->assertSessionHasErrors('machine_line_code');
        $this->actingAs($admin)->patch(route('master-lines.link', $free), ['machine_line_code' => 'SC-01'])->assertSessionHasErrors('machine_line_code');
        $this->actingAs($admin)->patch(route('master-lines.link', $linked), ['machine_line_code' => 'LC-01'])->assertSessionHasErrors('machine_line_code');

        $this->assertNull($free->fresh()->machine_line_code);
        $this->assertSame('SC-01', $linked->fresh()->machine_line_code);
    }

    public function test_suggest_normalises_ipc_codes_to_machine_master_codes(): void
    {
        $known = ['SC-01', 'SC-12', 'LC-01', 'HP-01', 'LS-01', 'LP-01', 'EL-01', 'MU-01'];

        $this->assertSame('SC-01', MachineLineDirectory::suggest('SC 01', $known));
        $this->assertSame('SC-12', MachineLineDirectory::suggest('SC 12', $known));
        $this->assertSame('LC-01', MachineLineDirectory::suggest('LC 1', $known));
        $this->assertSame('LS-01', MachineLineDirectory::suggest('LS 1', $known));
        $this->assertSame('HP-01', MachineLineDirectory::suggest('HP', $known));
        $this->assertSame('LP-01', MachineLineDirectory::suggest('LP', $known));
        $this->assertSame('EL-01', MachineLineDirectory::suggest('Eyeliner', $known));
        $this->assertNull(MachineLineDirectory::suggest('MU 01', $known), 'MU is only linked by the sync, with matching IPC category');
        $this->assertNull(MachineLineDirectory::suggest('SC 20', $known), 'unknown code must not be guessed');
        $this->assertNull(MachineLineDirectory::suggest('MC (auto)', $known));
    }

    public function test_the_map_command_links_only_unlinked_lines_and_never_overwrites(): void
    {
        $this->line('SC 01');
        $this->line('LC 1', ['category' => 'Filling']);
        $this->line('MU 01', ['category' => 'Packing']);
        $this->line('LS 1', ['machine_line_code' => 'HP-01']);

        $this->artisan('lines:map-machine-master')->assertSuccessful();
        $this->assertNull(MasterLine::where('code', 'SC 01')->first()->machine_line_code, 'dry run writes nothing');

        $this->artisan('lines:map-machine-master', ['--apply' => true])->assertSuccessful();

        $this->assertSame('SC-01', MasterLine::where('code', 'SC 01')->first()->machine_line_code);
        $this->assertSame('LC-01', MasterLine::where('code', 'LC 1')->first()->machine_line_code);
        $this->assertNull(MasterLine::where('code', 'MU 01')->first()->machine_line_code);
        $this->assertSame('HP-01', MasterLine::where('code', 'LS 1')->first()->machine_line_code, 'existing link kept');
    }
}
