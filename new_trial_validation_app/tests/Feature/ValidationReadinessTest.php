<?php

use App\Models\AiDraftFeedback;
use App\Models\ImMaster;
use App\Models\ImNumber;
use App\Models\ImRevision;
use App\Models\Product;
use App\Models\Trial;
use App\Models\User;
use App\Models\ValidationAssessment;
use App\Models\ValidationCase;
use App\Models\ValidationCaseLink;
use App\Models\ValidationFeedbackLoop;
use App\Models\ValidationPlan;
use App\Services\Validation\IpcBatchLookup;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/*
 * Trial Validation v2.0 Tahap 9, Paket A: product readiness matrix per FG
 * (PIE / Trial / IM / IPC), derived and read-only.
 */

function rdAdmin(): User
{
    return User::factory()->create(['role' => 'Admin', 'department' => 'PIE']);
}

function rdProduct(string $fg, string $name = 'Readiness Cream'): Product
{
    $product = Product::create(['product_name' => $name.' '.$fg, 'finish_good_code' => $fg]);
    $product->is_active = true;
    $product->save();

    return $product;
}

function rdCase(Product $product): ValidationCase
{
    return ValidationCase::create([
        'case_no' => 'VAL-NPD-2612-'.str_pad((string) (ValidationCase::count() + 1), 3, '0', STR_PAD_LEFT),
        'case_type' => 'NPD',
        'period' => '2612',
        'seq' => ValidationCase::count() + 1,
        'product_id' => $product->id,
        'product_name' => $product->product_name,
        'source' => 'test',
    ]);
}

function rdTrial(ValidationCase $case, Product $product, string $status = 'Approved', bool $notOk = false): Trial
{
    $trial = Trial::create([
        'trial_code' => 'TRIAL-RD-'.uniqid(),
        'product_id' => $product->id,
        'product_name' => $product->product_name,
        'finish_good_code' => $product->finish_good_code,
        'product_type' => 'Tube',
        'validation_category' => 'Trial NPD base on sales forecast',
        'progress_status' => $status,
        'created_by' => 'owner@local.test',
        'revision_no' => 0,
    ]);
    ValidationCaseLink::create(['case_id' => $case->id, 'kind' => 'trial', 'ref_id' => $trial->id, 'ref_key' => (string) $trial->id]);

    if ($notOk) {
        DB::table('trials_results')->insert(['trial_id' => $trial->id, 'parameter_id' => 1, 'decision' => 'NOT OK', 'result_value' => 'x', 'remark' => 'y']);
    }

    return $trial;
}

function rdIm(string $fg, string $status, int $rev = 1): ImRevision
{
    $master = ImMaster::query()->where('fg_code', $fg)->first()
        ?? ImMaster::create(['fg_code' => $fg, 'brand_code' => 'BHM', 'product_part' => 'Part '.$fg, 'product_name' => 'IM '.$fg]);

    return ImRevision::create([
        'master_id' => $master->id,
        'revision_no' => $rev,
        'im_number' => 'IM-BHM-'.$fg.($rev > 1 ? ' V'.$rev : ''),
        'status' => $status,
        'review_round' => 0,
    ]);
}

function rdIpc(?array $batches = null): void
{
    config(['database.connections.ipc_system' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]);
    DB::purge('ipc_system');

    $s = Schema::connection('ipc_system');
    $s->create('master_products', function ($t) {
        $t->id();
        $t->string('fg_code');
        $t->string('product_name');
    });
    $s->create('ipc_batches', function ($t) {
        $t->id();
        $t->unsignedBigInteger('master_product_id');
        $t->string('no_batch');
        $t->string('run_id')->nullable();
        $t->unsignedBigInteger('fg_batch_id')->nullable();
        $t->string('current_stage')->default('startup');
        $t->string('flow_type')->default('full');
        $t->date('mixing_date')->nullable();
        $t->date('exp_date')->nullable();
        $t->dateTime('archived_at')->nullable();
        $t->timestamps();
        $t->softDeletes();
    });
    $s->create('startup_checks', function ($t) {
        $t->id();
        $t->unsignedBigInteger('ipc_batch_id');
        $t->string('im_document_number')->nullable();
    });
    $s->create('ipc_batch_im_outcomes', function ($t) {
        $t->id();
        $t->unsignedBigInteger('ipc_batch_id');
        $t->string('rule_key');
        $t->string('outcome');
        $t->string('confirmed_decision')->nullable();
    });
    $s->create('ipc_fg_batches', function ($t) {
        $t->id();
        $t->string('fg_code');
        $t->string('fg_batch_no');
    });
    $s->create('ipc_batch_im_snapshots', function ($t) {
        $t->id();
        $t->unsignedBigInteger('ipc_batch_id');
        $t->string('im_number');
        $t->unsignedInteger('revision_no');
    });

    foreach ($batches ?? [] as [$fg, $no, $stage]) {
        $conn = DB::connection('ipc_system');
        $p = $conn->table('master_products')->where('fg_code', $fg)->first()
            ?? (object) ['id' => $conn->table('master_products')->insertGetId(['fg_code' => $fg, 'product_name' => 'IPC '.$fg])];
        $conn->table('ipc_batches')->insert(['master_product_id' => $p->id, 'no_batch' => $no, 'run_id' => 'RUN-2026-0000'.$no, 'current_stage' => $stage]);
    }
}

/** @return array<string, array<string, mixed>> rows keyed by FG code */
function rdRows(User $user, array $query = []): array
{
    $response = test()->actingAs($user)->get(route('validation.readiness.index', $query))->assertOk();
    $rows = $response->viewData('page')['props']['rows']['data'];

    return collect($rows)->keyBy('fg_code')->all();
}

test('each column derives its state per FG and an unreachable IPC database degrades to unavailable', function () {
    // IPC unreachable on purpose.
    config(['database.connections.ipc_system' => ['driver' => 'sqlite', 'database' => '/nonexistent/dir/ipc.sqlite', 'prefix' => '']]);
    DB::purge('ipc_system');

    $pReady = rdProduct('FG-READY');
    $cReady = rdCase($pReady);
    rdTrial($cReady, $pReady, 'Approved');
    ValidationPlan::create(['case_id' => $cReady->id, 'product_id' => $pReady->id, 'product_name' => $pReady->product_name, 'week_start' => '2026-12-07', 'status' => 'Confirmed']);
    rdIm('FG-READY', 'Effective');

    $pProgress = rdProduct('FG-PROGRESS');
    $cProgress = rdCase($pProgress);
    rdTrial($cProgress, $pProgress, 'In Review');
    ValidationPlan::create(['case_id' => $cProgress->id, 'product_id' => $pProgress->id, 'product_name' => $pProgress->product_name, 'week_start' => '2026-12-07', 'status' => 'Requested']);
    rdIm('FG-PROGRESS', 'In Review');

    $rows = rdRows(rdAdmin());

    expect($rows['FG-READY']['pie']['state'])->toBe('ready')
        ->and($rows['FG-READY']['trial']['state'])->toBe('pass')
        ->and($rows['FG-READY']['im']['state'])->toBe('effective')
        ->and($rows['FG-READY']['ipc']['state'])->toBe('unavailable')
        ->and($rows['FG-PROGRESS']['pie']['state'])->toBe('in_progress')
        ->and($rows['FG-PROGRESS']['trial']['state'])->toBe('in_review')
        ->and($rows['FG-PROGRESS']['im']['state'])->toBe('in_review');
});

test('trial result axes: client approval, waiting client, rejected', function () {
    rdIpc();
    $p1 = rdProduct('FG-T1');
    rdTrial(rdCase($p1), $p1, 'Approved', true);              // internal NOT OK, client silent
    $p2 = rdProduct('FG-T2');
    rdTrial(rdCase($p2), $p2, 'Rejected');
    $p3 = rdProduct('FG-T3');
    rdCase($p3);                                              // Case without any trial

    $rows = rdRows(rdAdmin());

    expect($rows['FG-T1']['trial']['state'])->toBe('waiting_client')
        ->and($rows['FG-T2']['trial']['state'])->toBe('rejected')
        ->and($rows['FG-T3']['trial']['state'])->toBe('pending')
        ->and($rows['FG-T3']['pie']['state'])->toBe('none');
});

test('an FG that only exists in IM or IPC is listed with N/A for PIE and Trial', function () {
    rdIpc([['FG-IPC-ONLY', '1', 'filling']]);
    rdIm('FG-IM-ONLY', 'Effective');

    $rows = rdRows(rdAdmin());

    expect($rows['FG-IPC-ONLY']['pie']['state'])->toBe('na')
        ->and($rows['FG-IPC-ONLY']['trial']['state'])->toBe('na')
        ->and($rows['FG-IPC-ONLY']['ipc']['state'])->toBe('active')
        ->and($rows['FG-IM-ONLY']['im']['state'])->toBe('effective')
        ->and($rows['FG-IM-ONLY']['ipc']['state'])->toBe('not_started');
});

test('IPC is active while any batch is open and complete when all are completed, and failing outcomes are counted', function () {
    rdIpc([
        ['FG-A', '1', 'completed'],
        ['FG-A', '2', 'filling'],
        ['FG-B', '3', 'completed'],
    ]);
    DB::connection('ipc_system')->table('ipc_batch_im_outcomes')->insert([
        ['ipc_batch_id' => 2, 'rule_key' => 'filling_weight', 'outcome' => 'fail'],
        ['ipc_batch_id' => 2, 'rule_key' => 'exp', 'outcome' => 'pass'],
    ]);

    $rows = rdRows(rdAdmin());

    expect($rows['FG-A']['ipc']['state'])->toBe('active')
        ->and($rows['FG-A']['ipc']['total'])->toBe(2)
        ->and($rows['FG-A']['ipc']['fail'])->toBe(1)
        ->and($rows['FG-A']['ipc']['last_run_id'])->toBe('RUN-2026-00002')
        ->and($rows['FG-B']['ipc']['state'])->toBe('complete');
});

test('non QA viewers only see Effective or Superseded IM revisions', function () {
    rdIpc();
    rdIm('FG-DRAFT', 'Draft');
    rdIm('FG-EFF', 'Effective');

    $staff = User::factory()->create(['role' => 'Staff', 'department' => 'PRD']);
    $rows = rdRows($staff);

    expect($rows['FG-EFF']['im']['state'])->toBe('effective')
        ->and($rows)->not->toHaveKey('FG-DRAFT');

    expect(rdRows(rdAdmin())['FG-DRAFT']['im']['state'])->toBe('draft');
});

test('filters narrow rows by state, risk and text while the cards follow the base filters', function () {
    rdIpc();
    $a = rdProduct('FG-FA');
    $caseA = rdCase($a);
    rdTrial($caseA, $a, 'Approved');
    $b = rdProduct('FG-FB');
    $caseB = rdCase($b);
    rdTrial($caseB, $b, 'Rejected');
    ValidationAssessment::create([
        'case_id' => $caseB->id, 'product_id' => $b->id, 'product_name' => $b->product_name, 'risk_level' => 'High',
        'client' => 'C', 'packaging_type' => 'Tube', 'recommended_machine' => 'M', 'created_by_name' => 'x',
    ]);

    $admin = rdAdmin();

    expect(array_keys(rdRows($admin, ['trial' => 'pass'])))->toBe(['FG-FA'])
        ->and(array_keys(rdRows($admin, ['risk' => 'High'])))->toBe(['FG-FB'])
        ->and(array_keys(rdRows($admin, ['q' => 'fg-fa'])))->toBe(['FG-FA'])
        ->and(array_keys(rdRows($admin, ['trial' => 'bogus'])))->toBe(['FG-FA', 'FG-FB']);

    $page = test()->actingAs($admin)->get(route('validation.readiness.index', ['trial' => 'pass']))->viewData('page')['props'];
    expect($page['cards']['tracked'])->toBe(2);
});

test('numeric FG codes stay strings through the matrix', function () {
    rdIpc([['651702009', '1', 'filling']]);
    $product = rdProduct('651702009');
    rdCase($product);

    $rows = rdRows(rdAdmin());

    expect($rows)->toHaveKey('651702009')
        ->and($rows['651702009']['fg_code'])->toBeString()
        ->and($rows['651702009']['ipc']['state'])->toBe('active')
        ->and($rows['651702009']['pie']['state'])->toBe('none');
});

/* ---- Paket B: full Journey (timeline, search, stakeholder PDF) ---- */

test('the Case timeline orders events across modules and carries the IPC Run ID, FG batch and IM outcome', function () {
    rdIpc();
    $product = rdProduct('FG-TL');
    $case = rdCase($product);
    $trial = rdTrial($case, $product, 'Approved');
    $trial->validation_date = '2026-11-20';
    $trial->save();
    ValidationPlan::create(['case_id' => $case->id, 'product_id' => $product->id, 'product_name' => $product->product_name, 'week_start' => '2026-11-09', 'status' => 'Confirmed']);

    $ipc = DB::connection('ipc_system');
    $fgBatch = $ipc->table('ipc_fg_batches')->insertGetId(['fg_code' => 'FG-TL', 'fg_batch_no' => 'FGB-001']);
    $p = $ipc->table('master_products')->insertGetId(['fg_code' => 'FG-TL', 'product_name' => 'IPC FG-TL']);
    $batch = $ipc->table('ipc_batches')->insertGetId([
        'master_product_id' => $p, 'no_batch' => 'B-TL-1', 'run_id' => 'RUN-2026-00001', 'fg_batch_id' => $fgBatch,
        'current_stage' => 'filling', 'created_at' => '2026-12-01 08:00:00',
    ]);
    $ipc->table('ipc_batch_im_snapshots')->insert(['ipc_batch_id' => $batch, 'im_number' => 'IM-BHM-TL', 'revision_no' => 2]);
    $ipc->table('ipc_batch_im_outcomes')->insert(['ipc_batch_id' => $batch, 'rule_key' => 'filling_weight', 'outcome' => 'fail']);

    $props = test()->actingAs(rdAdmin())->get(route('journey.show', $case))->assertOk()->viewData('page')['props'];

    $kinds = array_column($props['timeline'], 'kind');
    expect($kinds)->toBe(['plan', 'trial', 'ipc']);

    $batchProp = $props['ipc']['batches'][0];
    expect($batchProp['run_id'])->toBe('RUN-2026-00001')
        ->and($batchProp['fg_batch_no'])->toBe('FGB-001')
        ->and($batchProp['im_snapshot'])->toBe(['im_number' => 'IM-BHM-TL', 'revision_no' => 2])
        ->and($batchProp['im_outcomes'][0]['outcome'])->toBe('FAIL');

    $ipcEvent = $props['timeline'][2];
    expect($ipcEvent['detail'])->toContain('RUN-2026-00001')->toContain('FGB-001')->toContain('IM: FAIL')
        ->and($props['timeline'][1]['href'])->toBe(route('trials.report.show', $trial->id, false));
});

test('an older ipc_system without the 7b / 7c tables still shows plain batches', function () {
    config(['database.connections.ipc_system' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]);
    DB::purge('ipc_system');
    $s = Schema::connection('ipc_system');
    $s->create('master_products', function ($t) {
        $t->id();
        $t->string('fg_code');
        $t->string('product_name');
    });
    $s->create('ipc_batches', function ($t) {
        $t->id();
        $t->unsignedBigInteger('master_product_id');
        $t->string('no_batch');
        $t->string('current_stage')->default('startup');
        $t->string('flow_type')->default('full');
        $t->date('mixing_date')->nullable();
        $t->date('exp_date')->nullable();
        $t->timestamps();
        $t->softDeletes();
    });
    $s->create('startup_checks', function ($t) {
        $t->id();
        $t->unsignedBigInteger('ipc_batch_id');
        $t->string('im_document_number')->nullable();
    });
    $p = DB::connection('ipc_system')->table('master_products')->insertGetId(['fg_code' => 'FG-OLD', 'product_name' => 'Old']);
    DB::connection('ipc_system')->table('ipc_batches')->insert(['master_product_id' => $p, 'no_batch' => 'B-OLD']);

    $case = rdCase(rdProduct('FG-OLD'));
    $result = app(IpcBatchLookup::class)->forCase($case);

    expect($result['available'])->toBeTrue()
        ->and($result['batches'][0]['run_id'])->toBeNull()
        ->and($result['batches'][0]['im_snapshot'])->toBeNull()
        ->and($result['batches'][0]['im_outcomes'])->toBe([]);
});

test('a Draft IM revision is only linked in the timeline for QA viewers', function () {
    rdIpc();
    $product = rdProduct('FG-IMT');
    $case = rdCase($product);
    $rev = rdIm('FG-IMT', 'Draft');
    $number = ImNumber::create(['number' => $rev->im_number, 'brand_code' => 'BHM', 'product_part' => 'Part', 'status' => 'Active']);
    ValidationCaseLink::create(['case_id' => $case->id, 'kind' => 'im', 'ref_id' => $number->id, 'ref_key' => $number->number]);

    $imEvent = fn (User $u) => collect(test()->actingAs($u)->get(route('journey.show', $case))->viewData('page')['props']['timeline'])->firstWhere('kind', 'im');

    $staff = User::factory()->create(['role' => 'Staff', 'department' => 'PRD']);
    expect($imEvent($staff)['href'])->toBe(route('validation.im.index', [], false));

    expect($imEvent(rdAdmin())['href'])->toBe(route('validation.im-revisions.show', $rev->id, false));
});

test('the Journey list finds a Case by IM number, IPC batch number or Run ID', function () {
    rdIpc();
    $product = rdProduct('FG-SRCH');
    $case = rdCase($product);
    $other = rdCase(rdProduct('FG-OTHER'));
    $number = ImNumber::create(['number' => 'IM-BHM-SEARCHME 100ML', 'brand_code' => 'BHM', 'product_part' => 'Part', 'status' => 'Active']);
    ValidationCaseLink::create(['case_id' => $case->id, 'kind' => 'im', 'ref_id' => $number->id, 'ref_key' => $number->number]);
    $p = DB::connection('ipc_system')->table('master_products')->insertGetId(['fg_code' => 'FG-OTHER', 'product_name' => 'x']);
    DB::connection('ipc_system')->table('ipc_batches')->insert(['master_product_id' => $p, 'no_batch' => 'BATCH-ZZ9', 'run_id' => 'RUN-2026-00777', 'current_stage' => 'filling']);

    $ids = fn (string $q) => collect(test()->actingAs(rdAdmin())->get(route('journey.index', ['q' => $q]))->assertOk()->viewData('page')['props']['cases']['data'])->pluck('id')->all();

    expect($ids('searchme'))->toBe([$case->id])
        ->and($ids('BATCH-ZZ9'))->toBe([$other->id])
        ->and($ids('RUN-2026-00777'))->toBe([$other->id]);
});

test('the stakeholder PDF is rendered per requested language and carries no personal names', function () {
    rdIpc();
    $product = rdProduct('FG-PDF');
    $case = rdCase($product);
    $trial = rdTrial($case, $product, 'Approved');
    $trial->created_by = 'secret.person@local.test';
    $trial->save();

    $admin = rdAdmin();
    $html = fn (string $locale) => test()->actingAs($admin)->get(route('journey.pdf', [$case, 'locale' => $locale]))
        ->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();

    expect($html('ko'))->toContain('제품 여정')->toContain($case->case_no)->not->toContain('secret.person')
        ->and($html('en'))->toContain('Cross-module timeline')
        ->and($html('id'))->toContain('Linimasa lintas modul');

    // Unknown locale falls back to the viewer's own language instead of failing.
    test()->actingAs($admin)->get(route('journey.pdf', [$case, 'locale' => 'xx']))->assertOk();
});

test('a user who may not view the Case cannot download its PDF', function () {
    $case = rdCase(rdProduct('FG-NOPDF'));
    $case->delete();

    test()->actingAs(rdAdmin())->get(route('journey.pdf', $case))->assertNotFound();
});

/* ---- Paket C: conditional quality feedback loop, Paket D: Low Risk metric ---- */

function rdAssessment(ValidationCase $case, Product $product, string $risk): ValidationAssessment
{
    return ValidationAssessment::create([
        'case_id' => $case->id, 'product_id' => $product->id, 'product_name' => $product->product_name, 'risk_level' => $risk,
        'client' => 'Client X', 'packaging_type' => 'Tube', 'recommended_machine' => 'M', 'created_by_name' => 'x',
    ]);
}

/** A Case whose FG has one IPC batch carrying the given IM outcome. */
function rdLoopCase(string $fg, string $outcome = 'FAIL'): ValidationCase
{
    rdIpc();
    $product = rdProduct($fg);
    $case = rdCase($product);
    $ipc = DB::connection('ipc_system');
    $p = $ipc->table('master_products')->insertGetId(['fg_code' => $fg, 'product_name' => 'IPC '.$fg]);
    $batch = $ipc->table('ipc_batches')->insertGetId(['master_product_id' => $p, 'no_batch' => 'B-'.$fg, 'current_stage' => 'filling']);
    $ipc->table('ipc_batch_im_outcomes')->insert(['ipc_batch_id' => $batch, 'rule_key' => 'filling_weight', 'outcome' => strtolower($outcome)]);

    return $case;
}

test('Low Risk is counted separately: total, without a trial, and avoided once already in use', function () {
    rdIpc([['FG-LOW2', '1', 'filling']]);

    $a = rdProduct('FG-LOW1');                       // Low, no trial, nothing in use yet
    rdAssessment(rdCase($a), $a, 'Low');
    $b = rdProduct('FG-LOW2');                       // Low, no trial, IPC batch exists -> avoided
    rdAssessment(rdCase($b), $b, 'Low');
    $c = rdProduct('FG-LOW3');                       // Low but trialled anyway
    $caseC = rdCase($c);
    rdAssessment($caseC, $c, 'Low');
    rdTrial($caseC, $c, 'Approved');
    $d = rdProduct('FG-HIGH');                       // High is not Low Risk
    rdAssessment(rdCase($d), $d, 'High');

    $props = test()->actingAs(rdAdmin())->get(route('validation.readiness.index'))->assertOk()->viewData('page')['props'];

    expect($props['lowRisk'])->toBe(['total' => 3, 'no_trial' => 2, 'avoided' => 1]);
});

test('PIE or QA open a loop from an IPC FAIL outcome and only for a batch that really carries it', function () {
    $case = rdLoopCase('FG-LP1', 'FAIL');
    $admin = rdAdmin();

    // Wrong outcome kind for that batch, and an unknown batch: both refused.
    test()->actingAs($admin)->post(route('journey.loops.store', $case), ['trigger_type' => 'ipc_review', 'ipc_batch_no' => 'B-FG-LP1'])->assertSessionHasErrors('ipc_batch_no');
    test()->actingAs($admin)->post(route('journey.loops.store', $case), ['trigger_type' => 'ipc_fail', 'ipc_batch_no' => 'B-NOPE'])->assertSessionHasErrors('ipc_batch_no');
    expect(ValidationFeedbackLoop::count())->toBe(0);

    test()->actingAs($admin)->post(route('journey.loops.store', $case), ['trigger_type' => 'ipc_fail', 'ipc_batch_no' => 'B-FG-LP1', 'trigger_note' => 'Weight out of range'])->assertRedirect();
    $loop = ValidationFeedbackLoop::firstOrFail();
    expect($loop->status)->toBe('Open')->and($loop->fg_code)->toBe('FG-LP1')->and($loop->ipc_batch_no)->toBe('B-FG-LP1');

    // A manual loop needs no batch (and ignores one if sent).
    test()->actingAs($admin)->post(route('journey.loops.store', $case), ['trigger_type' => 'manual', 'ipc_batch_no' => 'ignored'])->assertRedirect();
    expect(ValidationFeedbackLoop::where('trigger_type', 'manual')->first()->ipc_batch_no)->toBeNull();

    $stranger = User::factory()->create(['role' => 'Staff', 'department' => 'PRD']);
    test()->actingAs($stranger)->post(route('journey.loops.store', $case), ['trigger_type' => 'manual'])->assertForbidden();
});

test('a step is linked to this Case only, skipping needs a reason, and the loop closes only when every step is set', function () {
    $case = rdLoopCase('FG-LP2', 'REVIEW');
    $admin = rdAdmin();
    $product = $case->product;
    $trial = rdTrial($case, $product, 'Approved');
    $otherCase = rdCase(rdProduct('FG-LP2-OTHER'));
    $otherTrial = rdTrial($otherCase, $otherCase->product, 'Approved');

    test()->actingAs($admin)->post(route('journey.loops.store', $case), ['trigger_type' => 'ipc_review', 'ipc_batch_no' => 'B-FG-LP2'])->assertRedirect();
    $loop = ValidationFeedbackLoop::firstOrFail();
    $step = fn (string $s, array $data) => test()->actingAs($admin)->put(route('journey.loops.step', [$case, $loop, $s]), $data);

    // Another Case's trial cannot be linked; neither can a skip without a reason.
    $step('revalidation', ['state' => 'done', 'ref_id' => $otherTrial->id])->assertSessionHasErrors('ref_id');
    $step('assessment', ['state' => 'skipped'])->assertSessionHasErrors('note');

    // Closing early is refused.
    test()->actingAs($admin)->post(route('journey.loops.close', [$case, $loop]))->assertSessionHasErrors('status');

    $step('revalidation', ['state' => 'done', 'ref_id' => $trial->id])->assertSessionHasNoErrors();
    $step('assessment', ['state' => 'skipped', 'note' => 'Not needed, root cause is the line'])->assertSessionHasNoErrors();
    $step('improvement', ['state' => 'done', 'note' => 'Handled outside the system'])->assertSessionHasNoErrors();
    $step('im_revision', ['state' => 'skipped', 'note' => 'IM limits are still right'])->assertSessionHasNoErrors();

    $props = test()->actingAs($admin)->get(route('journey.show', $case))->viewData('page')['props'];
    $loopProp = $props['feedbackLoops'][0];
    expect($loopProp['can_close'])->toBeTrue()
        ->and(collect($loopProp['steps'])->firstWhere('step', 'revalidation')['ref_label'])->toContain($trial->trial_code)
        ->and(collect($loopProp['steps'])->pluck('state')->all())->toBe(['skipped', 'done', 'done', 'skipped']);

    test()->actingAs($admin)->post(route('journey.loops.close', [$case, $loop]), ['close_note' => 'Resolved'])->assertRedirect();
    expect($loop->fresh()->status)->toBe('Closed');

    // A closed loop is read-only.
    $step('assessment', ['state' => 'pending'])->assertSessionHasErrors('state');
});

test('open loops show up per FG in the readiness matrix', function () {
    $case = rdLoopCase('FG-LP3', 'FAIL');
    test()->actingAs(rdAdmin())->post(route('journey.loops.store', $case), ['trigger_type' => 'manual'])->assertRedirect();

    expect(rdRows(rdAdmin())['FG-LP3']['loops_open'])->toBe(1);
});

test('a feedback loop is bound to its own Case', function () {
    $case = rdLoopCase('FG-LP4', 'FAIL');
    $other = rdCase(rdProduct('FG-LP4-OTHER'));
    $admin = rdAdmin();
    test()->actingAs($admin)->post(route('journey.loops.store', $case), ['trigger_type' => 'manual'])->assertRedirect();
    $loop = ValidationFeedbackLoop::firstOrFail();

    test()->actingAs($admin)->put(route('journey.loops.step', [$other, $loop, 'assessment']), ['state' => 'skipped', 'note' => 'x'])->assertNotFound();
    test()->actingAs($admin)->put(route('journey.loops.step', [$case, $loop, 'bogus']), ['state' => 'skipped', 'note' => 'x'])->assertNotFound();
});

test('readiness lang group has id en ko parity', function () {
    $keys = fn (string $locale) => array_keys(Arr::dot(require lang_path("{$locale}/readiness.php")));

    expect($keys('en'))->toBe($keys('id'))->and($keys('ko'))->toBe($keys('id'));
});

test('AI draft for an open loop is off by default, advisory-only and sends facts without people names', function () {
    $case = rdLoopCase('FG-AI1', 'FAIL');
    $admin = rdAdmin();
    test()->actingAs($admin)->post(route('journey.loops.store', $case), ['trigger_type' => 'ipc_fail', 'ipc_batch_no' => 'B-FG-AI1', 'trigger_note' => 'Berat isi di bawah batas'])->assertRedirect();
    $loop = ValidationFeedbackLoop::firstOrFail();
    $url = route('journey.loops.ai-draft', [$case, $loop]);

    config(['ai.insights.enabled' => false]);
    test()->actingAs($admin)->postJson($url)->assertNotFound();

    config(['ai.insights.enabled' => true, 'ai.insights.base_url' => 'http://vision.test']);
    Http::fake(['vision.test/*' => Http::response(['status' => 'OK', 'text' => 'Draf uji.'], 200)]);

    test()->actingAs($admin)->postJson($url)->assertOk()->assertJson(['ok' => true, 'text' => 'Draf uji.']);

    Http::assertSent(function ($request) use ($admin) {
        $body = json_encode($request['facts']);

        return str_ends_with($request->url(), '/api/insights/summarize')
            && $request['kind'] === 'feedback_loop_draft'
            && str_contains($body, 'B-FG-AI1')
            && str_contains($body, 'filling_weight: FAIL')
            && str_contains($body, 'Berat isi di bawah batas')
            && ! str_contains($body, (string) $admin->name);
    });

    $stranger = User::factory()->create(['role' => 'Staff', 'department' => 'PRD']);
    test()->actingAs($stranger)->postJson($url)->assertForbidden();
});

test('AI draft reports a Vision Service failure as a readable error and refuses a closed loop', function () {
    $case = rdLoopCase('FG-AI2', 'REVIEW');
    $admin = rdAdmin();
    test()->actingAs($admin)->post(route('journey.loops.store', $case), ['trigger_type' => 'manual'])->assertRedirect();
    $loop = ValidationFeedbackLoop::firstOrFail();

    config(['ai.insights.enabled' => true, 'ai.insights.base_url' => 'http://vision.test']);
    Http::fake(['vision.test/*' => Http::response('', 500)]);

    test()->actingAs($admin)->postJson(route('journey.loops.ai-draft', [$case, $loop]))->assertOk()->assertJson(['ok' => false]);

    $loop->status = 'Closed';
    $loop->save();
    test()->actingAs($admin)->postJson(route('journey.loops.ai-draft', [$case, $loop]))->assertStatus(422);
});

test('AI draft is logged, can be rated with a correction, and only thumbs-up rows reach the golden export', function () {
    $case = rdLoopCase('FG-AI3', 'FAIL');
    $admin = rdAdmin();
    test()->actingAs($admin)->post(route('journey.loops.store', $case), ['trigger_type' => 'ipc_fail', 'ipc_batch_no' => 'B-FG-AI3'])->assertRedirect();
    $loop = ValidationFeedbackLoop::firstOrFail();

    config(['ai.insights.enabled' => true, 'ai.insights.base_url' => 'http://vision.test']);
    Http::fake(['vision.test/*' => Http::response(['status' => 'OK', 'text' => 'Draf bagus.'], 200)]);

    $draftId = test()->actingAs($admin)->postJson(route('journey.loops.ai-draft', [$case, $loop]))->assertOk()->json('draft_id');
    expect($draftId)->not->toBeNull();

    $rate = route('journey.loops.ai-draft.rate', [$case, $loop, $draftId]);
    test()->actingAs($admin)->postJson($rate, ['rating' => 5])->assertStatus(422);
    test()->actingAs($admin)->postJson($rate, ['rating' => -1, 'correction' => 'Kurang menyebut bulk'])->assertOk();

    $row = AiDraftFeedback::findOrFail($draftId);
    expect($row->rating)->toBe(-1)->and($row->correction)->toBe('Kurang menyebut bulk')->and($row->rated_by_ref)->not->toBe($admin->email);

    $this->artisan('ai:export-golden')->assertSuccessful();
    expect(Storage::disk('local')->allFiles('ai-golden'))->not->toBeEmpty();
    $golden = Storage::disk('local')->get(Storage::disk('local')->allFiles('ai-golden')[0]);
    expect(trim($golden))->toBe('');

    test()->actingAs($admin)->postJson($rate, ['rating' => 1])->assertOk();
    Storage::disk('local')->deleteDirectory('ai-golden');
    $this->artisan('ai:export-golden')->assertSuccessful();
    expect(Storage::disk('local')->get(Storage::disk('local')->allFiles('ai-golden')[0]))->toContain('Draf bagus.');
    Storage::disk('local')->deleteDirectory('ai-golden');
});
