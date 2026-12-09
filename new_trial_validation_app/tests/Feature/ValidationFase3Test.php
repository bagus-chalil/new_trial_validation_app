<?php

use App\Models\Improvement;
use App\Models\MasterOption;
use App\Models\MdBulk;
use App\Models\MdFinishedGood;
use App\Models\MdPackagingMaterial;
use App\Models\Product;
use App\Models\Trial;
use App\Models\TrialAttachmentFile;
use App\Models\User;
use App\Models\ValidationAssessment;
use App\Models\ValidationCase;
use App\Models\ValidationCaseLink;
use App\Services\Validation\CaseStatus;
use App\Services\Validation\ImproveNextBatchList;
use Illuminate\Support\Facades\DB;

/*
 * Trial Validation v2.0 Tahap 8a (feedback "Fase 3"): two result axes, client
 * decision by RNI, re-trial reason + 5W, manual Case status, Risk lock,
 * Assessment FG / PM / Bulk rules, Improvement before/after.
 */

function f3User(string $department, string $role = 'Staff'): User
{
    return User::factory()->create(['role' => $role, 'department' => $department]);
}

/** @return array{0: ValidationCase, 1: Trial} */
function f3CaseWithTrial(string $status = 'Approved', bool $notOk = true): array
{
    $product = Product::create(['product_name' => 'F3 Cream '.uniqid(), 'finish_good_code' => 'FG-F3']);
    $product->is_active = true;
    $product->save();

    $trial = Trial::create([
        'trial_code' => 'TRIAL-F3-'.uniqid(),
        'product_id' => $product->id,
        'product_name' => $product->product_name,
        'finish_good_code' => 'FG-F3',
        'product_type' => 'Tube',
        'validation_category' => 'Trial NPD base on sales forecast',
        'progress_status' => $status,
        'current_step' => 'Review',
        'created_by' => 'owner@local.test',
        'validation_date' => '2026-11-20',
        'batch_number' => 'B1',
        'bulk_code' => 'BC1',
        'support_team' => 'QA',
        'initiated_person_team' => 'Someone',
        'reason' => 'Testing',
        'bom' => 'BOM',
        'revision_no' => 0,
    ]);

    if ($notOk) {
        DB::table('trials_results')->insert(['trial_id' => $trial->id, 'parameter_id' => 1, 'decision' => 'NOT OK', 'result_value' => 'x', 'remark' => 'y']);
    }

    test()->artisan('validation:backfill-cases')->assertSuccessful();
    $case = ValidationCase::query()->where('product_id', $product->id)->firstOrFail();

    return [$case, $trial];
}

function f3Evidence(Trial $trial): void
{
    TrialAttachmentFile::create(['trial_id' => $trial->id, 'category' => 'Client', 'file_name' => 'std.png', 'file_path' => $trial->id.'/std.png']);
}

test('only RNI records the client decision and OK needs evidence', function () {
    [$case, $trial] = f3CaseWithTrial();
    $rni = f3User('RNI');

    $this->actingAs(f3User('QA'))->post(route('journey.client-approval', [$case, $trial]), ['decision' => 'OK'])->assertForbidden();

    // No evidence attached yet: OK is refused, nothing stored.
    $this->actingAs($rni)->post(route('journey.client-approval', [$case, $trial]), ['decision' => 'OK', 'note' => 'Surat'])
        ->assertSessionHasErrors('decision');
    expect(DB::table('vd_trial_client_decisions')->count())->toBe(0);

    f3Evidence($trial);
    $this->actingAs($rni)->post(route('journey.client-approval', [$case, $trial]), ['decision' => 'OK', 'note' => 'Surat 12/2026'])->assertRedirect();

    $this->actingAs($rni)->get(route('journey.show', $case))
        ->assertInertia(fn ($page) => $page
            ->where('attempts.0.result', 'Pass with Client Approval')
            ->where('attempts.0.client_decision', 'OK')
            ->where('attempts.0.report_status', 'done'));

    $this->actingAs($rni)->post(route('journey.client-approval', [$case, $trial]), ['decision' => 'NOT OK'])->assertRedirect();
    $this->actingAs($rni)->get(route('journey.show', $case))
        ->assertInertia(fn ($page) => $page->where('attempts.0.result', 'Fail')->where('attempts.0.needs_five_w', true));

    $this->actingAs($rni)->post(route('journey.client-approval', [$case, $trial]), ['decision' => 'clear'])->assertRedirect();
    $this->actingAs($rni)->get(route('journey.show', $case))
        ->assertInertia(fn ($page) => $page->where('attempts.0.result', 'Waiting Client'));
});

test('an approver Reject stays Reject and is never a trial result', function () {
    [$case] = f3CaseWithTrial('Rejected');

    $this->actingAs(f3User('QA'))->get(route('journey.show', $case))
        ->assertInertia(fn ($page) => $page->where('attempts.0.report_status', 'reject')->where('attempts.0.result', 'Pending'));
});

test('the improve-next list holds only Pass with Client Approval trials', function () {
    [$caseA, $ok] = f3CaseWithTrial();
    [, $waiting] = f3CaseWithTrial();
    f3Evidence($ok);
    $rni = f3User('RNI');
    $this->actingAs($rni)->post(route('journey.client-approval', [$caseA, $ok]), ['decision' => 'OK', 'note' => 'STD'])->assertRedirect();

    $rows = app(ImproveNextBatchList::class)->rows();
    expect($rows)->toHaveCount(1)
        ->and($rows[0]['trial_id'])->toBe($ok->id)
        ->and($rows[0]['case_no'])->toBe($caseA->case_no);

    expect(app(ImproveNextBatchList::class)->rows(['q' => 'nothing-matches']))->toHaveCount(0);
    // The page itself arrives in 8b; here only the derived rows are checked.
    expect($waiting->fresh())->not->toBeNull();
});

test('re-trial reason is saved and 5W is mandatory once the trial failed', function () {
    [$case, $trial] = f3CaseWithTrial();
    $pie = f3User('PIE');
    $rni = f3User('RNI');

    $this->actingAs($pie)->put(route('journey.reason.update', [$case, $trial]), ['category' => 'pm_improvement'])->assertRedirect();
    expect(DB::table('vd_attempt_reasons')->where('trial_id', $trial->id)->value('category'))->toBe('pm_improvement');

    $this->actingAs($pie)->put(route('journey.reason.update', [$case, $trial]), ['category' => 'bogus'])->assertSessionHasErrors('category');
    $this->actingAs($pie)->put(route('journey.reason.update', [$case, $trial]), ['category' => 'other'])->assertSessionHasErrors('detail');

    // Make it a Fail (internal NOT OK + client NOT OK): 5W becomes required.
    $this->actingAs($rni)->post(route('journey.client-approval', [$case, $trial]), ['decision' => 'NOT OK'])->assertRedirect();
    $this->actingAs($pie)->put(route('journey.reason.update', [$case, $trial]), ['category' => 'machine_unsuccessful'])
        ->assertSessionHasErrors('five_w.what');

    $this->actingAs($pie)->put(route('journey.reason.update', [$case, $trial]), [
        'category' => 'machine_unsuccessful',
        'five_w' => ['what' => 'Seal leak', 'why' => 'Temp low', 'who' => 'PROD', 'when' => '2026-11-20', 'where' => 'Line A'],
    ])->assertRedirect();
    expect(DB::table('vd_attempt_reasons')->where('trial_id', $trial->id)->value('five_w'))->toContain('Seal leak');

    $this->actingAs(f3User('QA', 'Viewer'))->put(route('journey.reason.update', [$case, $trial]), ['category' => 'other', 'detail' => 'x'])->assertForbidden();
});

test('manual case status overrides the derived one and can be cleared', function () {
    [$case] = f3CaseWithTrial('Approved', false);
    $pie = f3User('PIE');

    expect(CaseStatus::forCase($case)['status'])->toBe(CaseStatus::ALL_TRIAL_DONE);

    $this->actingAs($pie)->put(route('journey.status.update', $case), ['status' => 'hold', 'note' => 'PO pending'])->assertRedirect();
    expect(CaseStatus::forCase($case))->toMatchArray(['status' => 'hold', 'manual' => true, 'note' => 'PO pending']);

    $this->actingAs($pie)->put(route('journey.status.update', $case), ['status' => 'bogus'])->assertSessionHasErrors('status');
    $this->actingAs(f3User('QA'))->put(route('journey.status.update', $case), ['status' => 'hold'])->assertForbidden();

    $this->actingAs($pie)->put(route('journey.status.update', $case), ['status' => ''])->assertRedirect();
    expect(CaseStatus::forCase($case)['status'])->toBe(CaseStatus::ALL_TRIAL_DONE);
});

test('derived case status follows the trials', function () {
    [$waitingCase] = f3CaseWithTrial();
    expect(CaseStatus::forCase($waitingCase)['status'])->toBe(CaseStatus::WAITING_CLIENT);

    [$progress] = f3CaseWithTrial('In Review', false);
    expect(CaseStatus::forCase($progress)['status'])->toBe(CaseStatus::ON_PROGRESS_TRIAL);

    [$revision] = f3CaseWithTrial('Need Revision', false);
    expect(CaseStatus::forCase($revision)['status'])->toBe(CaseStatus::ON_PROGRESS_RETRIAL);
});

function f3Payload(array $overrides = []): array
{
    machineChoice('Line A');
    foreach (['product_type' => 'Tube', 'validation_scope' => 'Retail', 'machine_used' => 'Line A'] as $type => $name) {
        MasterOption::query()->firstOrCreate(['type' => $type, 'name' => $name], ['sort_order' => 0, 'is_active' => true]);
    }
    MdFinishedGood::query()->firstOrCreate(['fg_code' => 'FG-M1'], ['name' => 'Master One', 'is_active' => true]);

    return array_merge([
        'case_type' => 'NPD',
        'sku_name' => 'Meeting SKU',
        'fg_code' => 'FG-M1',
        'receive_date' => '2026-12-01',
        'client' => 'Acme',
        'packaging_type' => 'Tube',
        'validation_scope' => ['Retail'],
        'risk_level' => 'High',
    ], $overrides);
}

test('FG is required for Medium and High risk but not for Low', function () {
    $pie = f3User('PIE');

    foreach (['Medium', 'High'] as $risk) {
        $this->actingAs($pie)->post(route('validation.assessments.store'), f3Payload(['fg_code' => null, 'risk_level' => $risk]))
            ->assertSessionHasErrors('fg_code');
    }
    $this->actingAs($pie)->post(route('validation.assessments.store'), f3Payload(['fg_code' => 'FG-UNKNOWN']))->assertSessionHasErrors('fg_code');
    expect(ValidationCase::count())->toBe(0);

    $this->actingAs($pie)->post(route('validation.assessments.store'), f3Payload(['fg_code' => null, 'risk_level' => 'Low']))->assertSessionHasNoErrors();
    expect(ValidationAssessment::count())->toBe(1);
});

test('assessment stores SKU name, FG, PM codes and bulk codes linked to the FG', function () {
    $pie = f3User('PIE');
    $payload = f3Payload();

    MdBulk::create(['bulk_code' => 'BLK-1', 'name' => 'Bulk 1']);
    MdBulk::create(['bulk_code' => 'BLK-2', 'name' => 'Bulk 2']);
    DB::table('md_fg_bulks')->insert(['fg_code' => 'FG-M1', 'bulk_code' => 'BLK-1', 'is_primary' => true, 'created_at' => now(), 'updated_at' => now()]);
    MdPackagingMaterial::create(['pm_code' => 'PM-1', 'name' => 'Tube 50ml', 'pm_type' => 'primary']);

    // BLK-2 is not linked to FG-M1: refused.
    $this->actingAs($pie)->post(route('validation.assessments.store'), $payload + ['bulk_codes' => ['BLK-2']])->assertSessionHasErrors('bulk_codes');
    $this->actingAs($pie)->post(route('validation.assessments.store'), $payload + ['pm_codes' => ['PM-NOPE']])->assertSessionHasErrors('pm_codes.0');

    $this->actingAs($pie)->post(route('validation.assessments.store'), $payload + ['bulk_codes' => ['BLK-1'], 'pm_codes' => ['PM-1']])->assertRedirect();

    $assessment = ValidationAssessment::with(['extra', 'items'])->firstOrFail();
    expect($assessment->extra->fg_code)->toBe('FG-M1')
        // The central FG master is the source of truth: its name wins over the typed SKU name.
        ->and($assessment->extra->sku_name)->toBe('Meeting SKU')
        ->and($assessment->product_name)->toBe('Master One')
        ->and($assessment->items->where('kind', 'pm')->pluck('code')->all())->toBe(['PM-1'])
        ->and($assessment->items->where('kind', 'bulk')->pluck('code')->all())->toBe(['BLK-1']);

    // Editing replaces the chosen codes.
    $this->actingAs($pie)->put(route('validation.assessments.update', $assessment), $payload + ['bulk_codes' => [], 'pm_codes' => ['PM-1']])->assertRedirect();
    expect($assessment->items()->where('kind', 'bulk')->count())->toBe(0);

    $this->actingAs($pie)->get(route('validation.assessments.index'))
        ->assertInertia(fn ($page) => $page->where('assessments.data.0.fg_code', 'FG-M1')->where('assessments.data.0.pm_codes', ['PM-1']));
});

test('an existing product keeps its name and is found through the FG code', function () {
    $pie = f3User('PIE');
    $product = Product::create(['product_name' => 'Old Name', 'finish_good_code' => 'FG-M1']);
    $product->is_active = true;
    $product->save();

    $this->actingAs($pie)->post(route('validation.assessments.store'), f3Payload())->assertRedirect();

    expect(ValidationAssessment::firstOrFail()->product_id)->toBe($product->id)
        ->and(ValidationAssessment::firstOrFail()->product_name)->toBe('Old Name');
});

test('risk is locked once the first trial of the case was submitted', function () {
    $pie = f3User('PIE');
    $this->actingAs($pie)->post(route('validation.assessments.store'), f3Payload())->assertRedirect();
    $assessment = ValidationAssessment::firstOrFail();

    // No trial yet: Risk can still change.
    $this->actingAs($pie)->put(route('validation.assessments.update', $assessment), f3Payload(['risk_level' => 'Medium']))->assertSessionHasNoErrors();
    expect($assessment->fresh()->risk_level)->toBe('Medium');

    // A Draft trial does not lock it.
    $trial = Trial::create([
        'trial_code' => 'TRIAL-LOCK-1', 'product_name' => 'x', 'finish_good_code' => 'FG-M1', 'product_type' => 'Tube',
        'validation_category' => 'Trial NPD base on sales forecast', 'progress_status' => 'Draft', 'current_step' => 'Validation',
        'created_by' => 'owner@local.test', 'validation_date' => '2026-12-02', 'batch_number' => 'B', 'bulk_code' => 'C',
        'support_team' => 'QA', 'initiated_person_team' => 'S', 'reason' => 'r', 'bom' => 'b', 'revision_no' => 0,
    ]);
    ValidationCaseLink::create(['case_id' => $assessment->case_id, 'kind' => 'trial', 'ref_id' => $trial->id, 'ref_key' => (string) $trial->id]);
    $this->actingAs($pie)->put(route('validation.assessments.update', $assessment), f3Payload(['risk_level' => 'Low', 'fg_code' => null]))->assertSessionHasNoErrors();

    // Once submitted, a change is refused; the same value is fine.
    $trial->progress_status = 'In Review';
    $trial->save();
    $this->actingAs($pie)->put(route('validation.assessments.update', $assessment), f3Payload(['risk_level' => 'High']))->assertSessionHasErrors('risk_level');
    expect($assessment->fresh()->risk_level)->toBe('Low');
    $this->actingAs($pie)->put(route('validation.assessments.update', $assessment), f3Payload(['risk_level' => 'Low', 'client' => 'New Client']))->assertSessionHasNoErrors();
    expect($assessment->fresh()->client)->toBe('New Client');
});

test('improvement is evaluated before vs after on quality and productivity', function () {
    $pie = f3User('PIE');
    $owner = f3User('PRD');
    $improvement = Improvement::create(['title' => 'Faster seal', 'submitted_by_user_id' => $owner->id, 'status' => 'Review PI', 'decision' => 'Pending']);

    $this->actingAs($owner)->put(route('validation.improvements.evaluation', $improvement), ['aspects' => ['quality' => ['before_condition' => 'x']]])->assertForbidden();

    $this->actingAs($pie)->put(route('validation.improvements.evaluation', $improvement), ['aspects' => [
        'quality' => ['before_condition' => '3% reject', 'improvement' => 'New seal bar', 'after_condition' => '0.5% reject', 'trial_date' => '2026-12-01'],
        'productivity' => ['before_condition' => '40 pcs/min', 'after_condition' => '55 pcs/min'],
    ]])->assertRedirect();

    expect(DB::table('vd_improvement_evaluations')->where('improvement_id', $improvement->id)->count())->toBe(2)
        ->and(DB::table('vd_improvement_evaluations')->where('aspect', 'quality')->value('after_condition'))->toBe('0.5% reject');

    // A fully blank aspect is removed again.
    $this->actingAs($pie)->put(route('validation.improvements.evaluation', $improvement), ['aspects' => [
        'quality' => ['before_condition' => '3% reject'],
        'productivity' => ['before_condition' => '', 'improvement' => '', 'after_condition' => ''],
    ]])->assertRedirect();
    expect(DB::table('vd_improvement_evaluations')->where('improvement_id', $improvement->id)->count())->toBe(1);

    $this->actingAs($pie)->put(route('validation.improvements.evaluation', $improvement), ['aspects' => ['quality' => ['trial_date' => 'not-a-date']]])
        ->assertSessionHasErrors('aspects.quality.trial_date');
});

test('FG typeahead and detail feed the Assessment form from the central master', function () {
    $pie = f3User('PIE');
    MdFinishedGood::create(['fg_code' => 'FG-S1', 'name' => 'Searchable Serum', 'is_active' => true, 'is_verified' => true]);
    MdFinishedGood::create(['fg_code' => 'FG-S2', 'name' => 'Inactive Serum', 'is_active' => false]);
    MdBulk::create(['bulk_code' => 'BLK-S1', 'name' => 'Serum bulk']);
    DB::table('md_fg_bulks')->insert(['fg_code' => 'FG-S1', 'bulk_code' => 'BLK-S1', 'is_primary' => true, 'created_at' => now(), 'updated_at' => now()]);

    $this->actingAs($pie)->getJson(route('validation.fg.search', ['q' => 'serum']))
        ->assertOk()->assertJsonCount(1)->assertJsonPath('0.fg_code', 'FG-S1')->assertJsonPath('0.is_verified', true);

    $this->actingAs($pie)->getJson(route('validation.fg.detail', 'FG-S1'))
        ->assertOk()->assertJsonPath('bulks.0.code', 'BLK-S1')->assertJsonPath('pms', [])
        ->assertJsonPath('missing', ['product_type', 'pm']);

    $this->actingAs($pie)->getJson(route('validation.fg.detail', 'FG-NOPE'))->assertNotFound();
});

test('the improve-next page renders for any logged-in user', function () {
    $this->actingAs(f3User('QA', 'Viewer'))->get(route('validation.improve-next.index'))
        ->assertOk()->assertInertia(fn ($page) => $page->component('validation/improve-next/index')->has('rows', 0));
});
