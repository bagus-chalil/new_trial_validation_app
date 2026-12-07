<?php

namespace Tests\Feature;

use App\Actions\ImRules\RefreshBatchImRules;
use App\Models\FillingCheck;
use App\Models\FillingCheckRevision;
use App\Models\FillingCheckRevisionSample;
use App\Models\FinishedCheck;
use App\Models\ImEvent;
use App\Models\ImOutcome;
use App\Models\ImSnapshot;
use App\Models\IpcBatch;
use App\Models\MasterLine;
use App\Models\MasterProduct;
use App\Models\PackingCheck;
use App\Models\StartupCheck;
use App\Models\User;
use App\Services\ImRules\ImRuleEvaluator;
use App\Services\ImRules\ImRulesPanel;
use App\Services\ImRules\ImSnapshotService;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Trial Validation v2.0 Tahap 7c: IM snapshot per batch, PASS/FAIL/REVIEW rule outcomes, QC
 * confirmation and the QA decision when the IM changes mid-run. The QA master is faked as vd_im_*
 * tables on a separate sqlite connection (production: read-only machine_master).
 */
class ImRulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.connections.central_fake' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'database.machine_master_connection' => 'central_fake',
        ]);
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
            $t->string('category', 80)->nullable();
            $t->text('description')->nullable();
            $t->text('specification')->nullable();
            $t->string('frequency', 255)->nullable();
            $t->decimal('value_min', 12, 3)->nullable();
            $t->decimal('value_max', 12, 3)->nullable();
            $t->string('unit', 20)->nullable();
        });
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

    /** Adds a revision (and the master once) for FG-1 with the given weight limit rows. */
    private function addRevision(int $no, string $status, array $weightRows = [['code' => 'FG-1', 'min' => 100, 'max' => 110, 'unit' => 'g']]): int
    {
        $masterId = $this->centre()->table('vd_im_masters')->where('fg_code', 'FG-1')->value('id')
            ?? $this->centre()->table('vd_im_masters')->insertGetId(['fg_code' => 'FG-1']);
        $revisionId = $this->centre()->table('vd_im_revisions')->insertGetId([
            'master_id' => $masterId, 'revision_no' => $no, 'im_number' => "IM-A REV{$no}", 'status' => $status, 'effective_from' => '2026-11-01',
        ]);
        foreach ($weightRows as $row) {
            $this->centre()->table('vd_im_parameters')->insert([
                'revision_id' => $revisionId, 'section' => 'weight', 'code' => $row['code'], 'name' => 'Berat',
                'value_min' => $row['min'], 'value_max' => $row['max'], 'unit' => $row['unit'],
            ]);
        }

        return $revisionId;
    }

    private function makeBatch(array $attributes = []): IpcBatch
    {
        $product = MasterProduct::query()->firstOrCreate(['fg_code' => 'FG-1'], ['product_name' => 'Product', 'is_active' => true]);
        $line = MasterLine::query()->firstOrCreate(['code' => 'L1'], ['name' => 'Line 1', 'category' => 'Skincare', 'area' => 'A', 'is_active' => true]);

        return IpcBatch::create($attributes + [
            'master_product_id' => $product->id,
            'no_batch' => '26X001/AAA',
            'master_line_id' => $line->id,
            'created_by' => User::factory()->create()->id,
            'current_stage' => IpcBatch::STAGE_FILLING,
            'flow_type' => IpcBatch::FLOW_FULL,
            'mixing_date' => '2026-11-10',
            'shelf_life_months' => 36,
            'exp_date' => '2029-11-10',
        ]);
    }

    /** @param list<float> $weights */
    private function addFillingSamples(IpcBatch $batch, array $weights): void
    {
        $check = FillingCheck::create(['ipc_batch_id' => $batch->id, 'user_id' => $batch->created_by, 'save_count' => 1]);
        $revision = FillingCheckRevision::create(['filling_check_id' => $check->id, 'revision_no' => 1, 'finalize' => false, 'user_id' => $batch->created_by]);
        foreach ($weights as $i => $weight) {
            FillingCheckRevisionSample::create(['filling_check_revision_id' => $revision->id, 'sample_no' => $i + 1, 'weight_value' => $weight]);
        }
    }

    private function outcome(IpcBatch $batch, string $rule): ImOutcome
    {
        return ImOutcome::query()->where('ipc_batch_id', $batch->id)->where('rule_key', $rule)->firstOrFail();
    }

    public function test_snapshot_is_captured_once_and_never_follows_later_revisions(): void
    {
        $this->addRevision(1, 'Effective');
        $batch = $this->makeBatch();

        $service = app(ImSnapshotService::class);
        $first = $service->capture($batch);
        $this->assertSame('IM-A REV1', $first->im_number);
        $this->assertSame(1, ImEvent::where('event', 'snapshot_taken')->count());

        $this->centre()->table('vd_im_revisions')->where('revision_no', 1)->update(['status' => 'Superseded']);
        $this->addRevision(2, 'Effective');

        $again = $service->capture($batch);
        $this->assertSame($first->id, $again->id);
        $this->assertSame('IM-A REV1', ImSnapshot::where('ipc_batch_id', $batch->id)->value('im_number'));
        $this->assertSame(1, ImEvent::where('event', 'snapshot_taken')->count());
    }

    public function test_no_snapshot_and_no_outcomes_without_an_effective_im(): void
    {
        $this->addRevision(1, 'Draft');
        $batch = $this->makeBatch();

        $this->assertNull(app(ImSnapshotService::class)->capture($batch));
        $this->assertSame([], app(ImRuleEvaluator::class)->recompute($batch));
        $this->assertSame(0, ImOutcome::count());
    }

    public function test_weight_rule_passes_fails_and_asks_for_review(): void
    {
        $this->addRevision(1, 'Effective');
        $batch = $this->makeBatch();
        app(ImSnapshotService::class)->capture($batch);

        app(ImRuleEvaluator::class)->recompute($batch);
        $this->assertSame('review', $this->outcome($batch, 'weight_filling')->outcome, 'no samples yet');

        $this->addFillingSamples($batch, [101.5, 105, 109.9]);
        app(ImRuleEvaluator::class)->recompute($batch);
        $this->assertSame('pass', $this->outcome($batch, 'weight_filling')->outcome);
        $this->assertSame('100 – 110 g', $this->outcome($batch, 'weight_filling')->expected);

        $revision = FillingCheckRevision::query()->firstOrFail();
        FillingCheckRevisionSample::create(['filling_check_revision_id' => $revision->id, 'sample_no' => 4, 'weight_value' => 111.2]);
        app(ImRuleEvaluator::class)->recompute($batch);
        $this->assertSame('fail', $this->outcome($batch, 'weight_filling')->outcome);
        $this->assertStringContainsString('1 sampel', (string) $this->outcome($batch, 'weight_filling')->detail);
    }

    public function test_weight_rule_is_review_for_several_unmatched_limits_or_a_non_gram_unit(): void
    {
        $this->addRevision(1, 'Effective', [
            ['code' => 'OTHER-1', 'min' => 1, 'max' => 2, 'unit' => 'g'],
            ['code' => 'OTHER-2', 'min' => 3, 'max' => 4, 'unit' => 'g'],
        ]);
        $batch = $this->makeBatch();
        app(ImSnapshotService::class)->capture($batch);
        $this->addFillingSamples($batch, [1.5]);

        app(ImRuleEvaluator::class)->recompute($batch);
        $this->assertSame('review', $this->outcome($batch, 'weight_filling')->outcome);
        $this->assertStringContainsString('beberapa batas berat', (string) $this->outcome($batch, 'weight_filling')->detail);

        // A single row in ml is never compared as grams.
        $other = $this->makeBatch(['no_batch' => '26X002/AAA']);
        $this->centre()->table('vd_im_parameters')->delete();
        $this->centre()->table('vd_im_revisions')->delete();
        $this->addRevision(5, 'Effective', [['code' => 'FG-1', 'min' => 100, 'max' => 110, 'unit' => 'ml']]);
        ImSnapshot::query()->delete();
        app(ImSnapshotService::class)->capture($other);
        app(ImRuleEvaluator::class)->recompute($other);
        $this->assertSame('review', $this->outcome($other, 'weight_filling')->outcome);
        $this->assertStringContainsString('bukan gram', (string) $this->outcome($other, 'weight_filling')->detail);
    }

    public function test_exp_rule_checks_the_batch_consistency(): void
    {
        $this->addRevision(1, 'Effective');
        $batch = $this->makeBatch();
        app(ImSnapshotService::class)->capture($batch);

        app(ImRuleEvaluator::class)->recompute($batch);
        $this->assertSame('pass', $this->outcome($batch, 'exp_formula')->outcome);

        $batch->update(['exp_date' => '2029-12-01']);
        app(ImRuleEvaluator::class)->recompute($batch->fresh());
        $this->assertSame('fail', $this->outcome($batch, 'exp_formula')->outcome);

        $batch->update(['exp_date' => null]);
        app(ImRuleEvaluator::class)->recompute($batch->fresh());
        $this->assertSame('review', $this->outcome($batch, 'exp_formula')->outcome);
    }

    public function test_a_newer_effective_im_marks_the_batch_and_qa_can_keep_or_switch(): void
    {
        $this->addRevision(1, 'Effective');
        $batch = $this->makeBatch();
        $service = app(ImSnapshotService::class);
        $service->capture($batch);
        $this->assertFalse($service->state($batch)['change_pending']);

        $this->centre()->table('vd_im_revisions')->where('revision_no', 1)->update(['status' => 'Superseded']);
        $this->addRevision(2, 'Effective');
        $qa = User::factory()->approver()->create();

        $this->assertTrue($service->state($batch)['change_pending']);

        $service->disposition($batch->load('masterProduct'), $qa, 'keep', 'Run sudah berjalan');
        $this->assertFalse($service->state($batch)['change_pending']);
        $this->assertSame('IM-A REV1', ImSnapshot::where('ipc_batch_id', $batch->id)->value('im_number'));

        // A third revision asks again; this time QA switches and outcomes follow the new snapshot.
        $this->centre()->table('vd_im_revisions')->where('revision_no', 2)->update(['status' => 'Superseded']);
        $this->addRevision(3, 'Effective', [['code' => 'FG-1', 'min' => 50, 'max' => 60, 'unit' => 'g']]);
        $this->addFillingSamples($batch, [55]);
        $this->assertTrue($service->state($batch)['change_pending']);

        $service->disposition($batch->load('masterProduct'), $qa, 'switch', 'Batch belum filling penuh');
        $this->assertSame('IM-A REV3', ImSnapshot::where('ipc_batch_id', $batch->id)->value('im_number'));
        $this->assertSame('pass', $this->outcome($batch, 'weight_filling')->outcome);
        $this->assertSame(['snapshot_taken', 'disposition_keep', 'disposition_switch'], ImEvent::orderBy('id')->pluck('event')->all());
    }

    public function test_refresh_never_throws_even_when_the_master_is_unreadable(): void
    {
        config(['database.machine_master_connection' => 'does_not_exist']);
        $batch = $this->makeBatch();

        app(RefreshBatchImRules::class)->handle($batch, null, capture: true);

        $this->assertSame(0, ImSnapshot::count());
    }

    public function test_only_approver_l1_or_admin_can_confirm_and_a_changed_outcome_drops_the_confirmation(): void
    {
        $this->addRevision(1, 'Effective');
        $batch = $this->makeBatch(['current_stage' => IpcBatch::STAGE_APPROVAL]); // approvers only see batches at Approval
        app(ImSnapshotService::class)->capture($batch);
        app(ImRuleEvaluator::class)->recompute($batch);
        $url = "/batches/{$batch->id}/im-rules/weight_filling/confirm";

        $this->actingAs(User::factory()->create())->post($url, ['decision' => 'pass', 'reason' => 'x'])->assertForbidden();

        $approver = User::factory()->approver()->create();
        $this->actingAs($approver)->post($url, ['decision' => 'pass'])->assertSessionHasErrors('reason');
        $this->actingAs($approver)->post($url, ['decision' => 'pass', 'reason' => 'Timbangan dikalibrasi ulang'])->assertSessionHas('success');

        $outcome = $this->outcome($batch, 'weight_filling');
        $this->assertTrue($outcome->isConfirmed());
        $this->assertSame($approver->id, $outcome->confirmed_by);
        $this->assertSame(1, ImEvent::where('event', 'outcome_confirmed')->count());

        // New samples turn REVIEW into FAIL: the old confirmation no longer counts.
        $this->addFillingSamples($batch, [200]);
        app(ImRuleEvaluator::class)->recompute($batch);
        $this->assertFalse($this->outcome($batch, 'weight_filling')->isConfirmed());
    }

    public function test_a_passing_rule_cannot_be_confirmed(): void
    {
        $this->addRevision(1, 'Effective');
        $batch = $this->makeBatch(['current_stage' => IpcBatch::STAGE_APPROVAL]); // approvers only see batches at Approval
        app(ImSnapshotService::class)->capture($batch);
        app(ImRuleEvaluator::class)->recompute($batch);

        $this->actingAs(User::factory()->approver()->create())
            ->post("/batches/{$batch->id}/im-rules/exp_formula/confirm", ['decision' => 'fail', 'reason' => 'x'])
            ->assertSessionHas('error');
        $this->assertFalse($this->outcome($batch, 'exp_formula')->isConfirmed());
    }

    public function test_batch_page_exposes_snapshot_outcomes_and_pending_change(): void
    {
        $this->addRevision(1, 'Effective');
        $batch = $this->makeBatch(['current_stage' => IpcBatch::STAGE_APPROVAL]); // approvers only see batches at Approval
        app(ImSnapshotService::class)->capture($batch);
        app(ImRuleEvaluator::class)->recompute($batch);
        $this->centre()->table('vd_im_revisions')->where('revision_no', 1)->update(['status' => 'Superseded']);
        $this->addRevision(2, 'Effective');

        $this->actingAs(User::factory()->approver()->create())->get("/batches/{$batch->id}")->assertOk()->assertInertia(
            fn ($page) => $page->where('imRules.snapshot.im_number', 'IM-A REV1')
                ->where('imRules.change_pending', true)
                ->where('imRules.can_decide', true)
                ->where('imRules.current.revision_no', 2)
                ->has('imRules.outcomes', 2),
        );
    }

    public function test_approval_pages_carry_the_im_rules_card_where_the_report_has_the_box(): void
    {
        $this->addRevision(1, 'Effective');
        $batch = $this->makeBatch(['current_stage' => IpcBatch::STAGE_APPROVAL]);
        app(ImSnapshotService::class)->capture($batch);
        app(ImRuleEvaluator::class)->recompute($batch);
        $approver = User::factory()->approver()->create();
        foreach ([StartupCheck::class, FillingCheck::class, PackingCheck::class, FinishedCheck::class] as $check) {
            $check::create(['ipc_batch_id' => $batch->id, 'user_id' => $batch->created_by, 'completed_at' => now()]);
        }

        $this->actingAs($approver)->get("/batches/{$batch->id}/approval")->assertOk()->assertInertia(
            fn ($page) => $page->where('imRules.snapshot.im_number', 'IM-A REV1')->where('imRules.can_decide', true)->has('imRules.outcomes', 2),
        );
        $this->actingAs($approver)->get("/batches/{$batch->id}/approval/startup")->assertOk()->assertInertia(
            fn ($page) => $page->where('imRules.snapshot.revision_no', 1),
        );
        $this->actingAs($approver)->get("/batches/{$batch->id}/approval/filling_packing_fg")->assertOk()->assertInertia(
            fn ($page) => $page->where('imRules.snapshot.revision_no', 1),
        );
        $this->actingAs($approver)->get("/batches/{$batch->id}/approval/finished")->assertOk()->assertInertia(
            fn ($page) => $page->missing('imRules'),
        );
    }

    public function test_pdf_box_is_only_on_startup_and_filling_reports_and_shows_outcomes_and_confirmation(): void
    {
        $this->addRevision(1, 'Effective');
        $batch = $this->makeBatch();
        $this->addFillingSamples($batch, [105, 120]);
        app(ImSnapshotService::class)->capture($batch);
        app(ImRuleEvaluator::class)->recompute($batch);
        $qc = User::factory()->approver()->create(['name' => 'QC Satu']);
        ImOutcome::query()->where('ipc_batch_id', $batch->id)->where('rule_key', 'weight_filling')->update([
            'confirmed_decision' => 'pass', 'confirmed_for_outcome' => 'fail', 'confirmed_reason' => 'Ditimbang ulang', 'confirmed_by' => $qc->id, 'confirmed_at' => now(),
        ]);

        $this->assertTrue(ImRulesPanel::pdfShowsBox($batch, 'startup'));
        $this->assertTrue(ImRulesPanel::pdfShowsBox($batch, 'filling'));
        $this->assertTrue(ImRulesPanel::pdfShowsBox($batch, 'filling_packing_fg'));
        $this->assertFalse(ImRulesPanel::pdfShowsBox($batch, 'packing'));
        $this->assertFalse(ImRulesPanel::pdfShowsBox($batch, 'finished'));
        $batch->flow_type = IpcBatch::FLOW_PACKING_FG;
        $this->assertFalse(ImRulesPanel::pdfShowsBox($batch, 'filling_packing_fg'));

        $data = app(ImRulesPanel::class)->forPdf($batch);
        $this->assertSame('IM-A REV1', $data['im_number']);
        $this->assertSame('01/11/2026', $data['effective_from']);

        $html = view('pdf._im-outcomes', ['imRulesPdf' => $data])->render();
        $this->assertStringContainsString('Hasil Aturan IM', $html);
        $this->assertStringContainsString('FAIL', $html);
        $this->assertStringContainsString('Dikonfirmasi PASS oleh QC Satu', $html);
        $this->assertStringContainsString('Ditimbang ulang', $html);
    }

    public function test_pdf_box_is_absent_for_a_batch_without_a_pinned_im(): void
    {
        $batch = $this->makeBatch();

        $this->assertNull(app(ImRulesPanel::class)->forPdf($batch));
    }
}
