<?php

use App\Actions\Improvements\SaveImprovement;
use App\Actions\Validation\AssignImprovementNumber;
use App\Actions\Validation\CarryOverValidationPlans;
use App\Actions\Validation\LinkCaseImprovement;
use App\Actions\Validation\LinkCaseTooling;
use App\Models\Improvement;
use App\Models\MasterOption;
use App\Models\MdFinishedGood;
use App\Models\Notification;
use App\Models\Product;
use App\Models\Tooling;
use App\Models\Trial;
use App\Models\TrialDeleteRequest;
use App\Models\User;
use App\Models\ValidationAssessment;
use App\Models\ValidationAssessmentItem;
use App\Models\ValidationCase;
use App\Models\ValidationCaseLink;
use App\Models\ValidationPlan;
use App\Services\Validation\CaseTrialPrefill;
use App\Services\Work\PendingActions;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;

/*
 * Trial Validation v2.0 Tahap 2: Validation Assessment register (creates the
 * Case), weekly Validation Plan, Tooling linked to a Case, Improvement numbers,
 * and "create Trial from Case".
 */

function vaUser(string $department, string $role = 'Staff'): User
{
    return User::factory()->create(['role' => $role, 'department' => $department]);
}

function vaProduct(string $name = 'Serum Tube 30ml', string $fg = 'FG-A1'): Product
{
    $product = Product::query()->where('product_name', $name)->first() ?? Product::create(['product_name' => $name, 'finish_good_code' => $fg]);
    $product->is_active = true;
    $product->save();

    return $product;
}

function vaOptions(): void
{
    machineChoice('Line A');
    foreach (['product_type' => 'Tube', 'validation_scope' => 'Retail', 'machine_used' => 'Line A', 'validation_category' => 'Trial NPD base on sales forecast'] as $type => $name) {
        MasterOption::query()->firstOrCreate(['type' => $type, 'name' => $name], ['sort_order' => 0, 'is_active' => true]);
    }
}

function vaFg(string $code = 'FG-A1'): MdFinishedGood
{
    return MdFinishedGood::query()->firstOrCreate(['fg_code' => $code], ['name' => 'Master '.$code, 'is_active' => true]);
}

function vaPayload(array $overrides = []): array
{
    return array_merge([
        'case_type' => 'NPD',
        'product_id' => vaProduct()->id,
        'receive_date' => '2026-11-10',
        'client' => 'Acme Beauty',
        'sales_month' => '2027-02',
        'qty_po' => 5000,
        'packaging_type' => 'Tube',
        'validation_scope' => ['Retail'],
        'recommended_machine' => 'Line A',
        'fg_code' => vaFg()->fg_code,
        'risk_level' => 'High',
    ], $overrides);
}

function vaAssessment(?User $by = null, array $overrides = []): ValidationAssessment
{
    vaOptions();
    $by ??= vaUser('PIE');
    test()->actingAs($by)->post(route('validation.assessments.store'), vaPayload($overrides))->assertSessionHasNoErrors();

    return ValidationAssessment::query()->latest('id')->firstOrFail();
}

beforeEach(function () {
    MasterOption::query()->delete();
});

test('PIE saves an assessment, which creates the Case with its number', function () {
    $pie = vaUser('PIE');
    vaOptions();

    $this->actingAs($pie)->post(route('validation.assessments.store'), vaPayload())->assertRedirect();

    $assessment = ValidationAssessment::firstOrFail();
    $case = ValidationCase::findOrFail($assessment->case_id);

    expect($case->case_no)->toBe('VAL-NPD-2611-001')
        ->and($case->source)->toBe('assessment')
        ->and($case->product_id)->toBe($assessment->product_id)
        ->and($assessment->risk_level)->toBe('High')
        ->and($assessment->validation_scope)->toBe(['Retail'])
        ->and($assessment->created_by_name)->toBe($pie->name);

    // A second Assessment gets the next number, not a duplicate.
    $this->actingAs($pie)->post(route('validation.assessments.store'), vaPayload(['product_id' => vaProduct('Other', 'FG-B2')->id]))->assertRedirect();
    expect(ValidationCase::orderByDesc('id')->first()->case_no)->toBe('VAL-NPD-2611-002');

    expect(DB::table('activity_logs')->where('module', 'VALIDATION_ASSESSMENT')->where('action', 'CREATE')->count())->toBe(2);
});

test('a full Sales Date is stored and keeps sales_month in sync', function () {
    vaOptions();
    $pie = vaUser('PIE');

    $this->actingAs($pie)->post(route('validation.assessments.store'), vaPayload(['sales_month' => null, 'sales_date' => '2027-03-15']))
        ->assertSessionHasNoErrors();

    $a = ValidationAssessment::firstOrFail();
    expect($a->sales_date->toDateString())->toBe('2027-03-15')
        ->and($a->sales_month)->toBe('2027-03');
});

test('the manual QCO number and link are stored and an import without them keeps them', function () {
    vaOptions();
    $pie = vaUser('PIE');

    $this->actingAs($pie)->post(route('validation.assessments.store'), vaPayload(['qco_no' => 'QCO-2026-0042', 'qco_link' => 'https://qco.example/42']))
        ->assertSessionHasNoErrors();

    $a = ValidationAssessment::firstOrFail();
    expect($a->qco_no)->toBe('QCO-2026-0042')->and($a->qco_link)->toBe('https://qco.example/42');

    $this->actingAs($pie)->get(route('validation.assessments.index'))
        ->assertInertia(fn ($page) => $page->where('assessments.data.0.qco_no', 'QCO-2026-0042'));
});

test('only PIE or Admin creates; everybody logged in reads', function () {
    vaOptions();

    $this->actingAs(vaUser('PRNI'))->post(route('validation.assessments.store'), vaPayload())->assertForbidden();
    $this->actingAs(vaUser('QA', 'Viewer'))->post(route('validation.assessments.store'), vaPayload())->assertForbidden();
    expect(ValidationAssessment::count())->toBe(0);

    $this->actingAs(vaUser('QA', 'Viewer'))->get(route('validation.assessments.index'))->assertOk();

    $this->actingAs(User::factory()->role('Admin')->create())->post(route('validation.assessments.store'), vaPayload())->assertRedirect();
    expect(ValidationAssessment::count())->toBe(1);
});

test('validation requires a name when the SKU is not in the master, and rejects unknown options', function () {
    vaOptions();
    $pie = vaUser('PIE');

    $this->actingAs($pie)->post(route('validation.assessments.store'), vaPayload(['product_id' => null, 'fg_code' => null, 'risk_level' => 'Low']))
        ->assertSessionHasErrors('sku_name');
    $this->actingAs($pie)->post(route('validation.assessments.store'), vaPayload(['packaging_type' => 'Nope']))
        ->assertSessionHasErrors('packaging_type');
    $this->actingAs($pie)->post(route('validation.assessments.store'), vaPayload(['risk_level' => 'Extreme']))
        ->assertSessionHasErrors('risk_level');
    $this->actingAs($pie)->post(route('validation.assessments.store'), vaPayload(['case_type' => 'XXX']))
        ->assertSessionHasErrors('case_type');
    expect(ValidationCase::count())->toBe(0);

    // A new NPD SKU not in the master is fine with a typed name.
    $this->actingAs($pie)->post(route('validation.assessments.store'), vaPayload(['product_id' => null, 'fg_code' => null, 'risk_level' => 'Low', 'sku_name' => 'Brand New Blush']))
        ->assertSessionHasNoErrors();
    $case = ValidationCase::firstOrFail();
    expect($case->product_id)->toBeNull()->and($case->product_name)->toBe('Brand New Blush');
});

test('editing keeps the case number', function () {
    $pie = vaUser('PIE');
    $assessment = vaAssessment($pie);
    $caseNo = $assessment->case->case_no;

    $this->actingAs($pie)->put(route('validation.assessments.update', $assessment), vaPayload([
        'case_type' => 'IMP', // ignored: the type is fixed by the number
        'client' => 'Changed Client',
        'product_id' => $assessment->product_id,
    ]))->assertRedirect();

    $assessment->refresh();
    expect($assessment->client)->toBe('Changed Client')
        ->and($assessment->case->case_no)->toBe($caseNo)
        ->and($assessment->case->case_type)->toBe('NPD');
});

test('the register filters by type, risk, client and search', function () {
    $pie = vaUser('PIE');
    vaAssessment($pie, ['client' => 'Alpha Co', 'risk_level' => 'Low', 'product_id' => vaProduct('Alpha Cream', 'FG-1')->id]);
    vaAssessment($pie, ['client' => 'Beta Co', 'risk_level' => 'High', 'case_type' => 'IMP', 'product_id' => vaProduct('Beta Serum', 'FG-2')->id]);

    $count = fn (array $query) => $this->actingAs($pie)->get(route('validation.assessments.index', $query))
        ->viewData('page')['props']['assessments']['total'];

    expect($count([]))->toBe(2)
        ->and($count(['case_type' => 'IMP']))->toBe(1)
        ->and($count(['risk_level' => 'Low']))->toBe(1)
        ->and($count(['client' => 'Beta']))->toBe(1)
        ->and($count(['q' => 'Alpha Cream']))->toBe(1)
        ->and($count(['q' => 'FG-2']))->toBe(1);
});

test('the register filters by validation meeting date range and lists the latest meeting first', function () {
    $pie = vaUser('PIE');
    // The latest meeting is created first, so ordering by id alone would fail.
    $new = vaAssessment($pie, ['validation_meeting_date' => '2026-12-15', 'product_id' => vaProduct('Meet B', 'FG-M2')->id]);
    $old = vaAssessment($pie, ['validation_meeting_date' => '2026-12-01', 'product_id' => vaProduct('Meet A', 'FG-M1')->id]);
    $none = vaAssessment($pie, ['product_id' => vaProduct('Meet C', 'FG-M3')->id]);

    $ids = fn (array $query) => collect($this->actingAs($pie)->get(route('validation.assessments.index', $query))
        ->viewData('page')['props']['assessments']['data'])->pluck('id')->all();

    expect($ids([]))->toBe([$new->id, $old->id, $none->id])
        ->and($ids(['meeting_from' => '2026-12-15']))->toBe([$new->id])
        ->and($ids(['meeting_to' => '2026-12-01']))->toBe([$old->id])
        ->and($ids(['meeting_from' => '2026-12-01', 'meeting_to' => '2026-12-15']))->toBe([$new->id, $old->id]);
});

test('admin deletes an assessment and its case, unless a trial is already linked', function () {
    $admin = User::factory()->role('Admin')->create();
    $pie = vaUser('PIE');
    $assessment = vaAssessment($pie);

    $this->actingAs($pie)->delete(route('validation.assessments.destroy', $assessment))->assertForbidden();

    ValidationCaseLink::create(['case_id' => $assessment->case_id, 'kind' => 'trial', 'ref_id' => 999, 'ref_key' => '999']);
    $this->actingAs($admin)->delete(route('validation.assessments.destroy', $assessment))->assertRedirect();
    expect($assessment->fresh()->deleted_at)->toBeNull();

    ValidationCaseLink::query()->delete();
    $this->actingAs($admin)->delete(route('validation.assessments.destroy', $assessment))->assertRedirect();
    expect($assessment->fresh()->deleted_at)->not->toBeNull()
        ->and(ValidationCase::find($assessment->case_id)->deleted_at)->not->toBeNull();
});

test('PIE requests a weekly plan, PPIC confirms, others cannot', function () {
    $pie = vaUser('PIE');
    $ppic = vaUser('PPIC');
    $other = vaUser('QA');
    $assessment = vaAssessment($pie);

    $this->actingAs($other)->post(route('validation.plans.store'), ['case_id' => $assessment->case_id, 'week' => '2026-12-09'])->assertForbidden();

    // Wednesday 2026-12-09 is normalised to the Monday of its week.
    $this->actingAs($pie)->post(route('validation.plans.store'), ['case_id' => $assessment->case_id, 'week' => '2026-12-09', 'notes' => 'Need line A'])->assertRedirect();
    $plan = ValidationPlan::firstOrFail();
    expect($plan->week_start->toDateString())->toBe('2026-12-07')
        ->and($plan->status)->toBe('Requested')
        ->and($plan->product_name)->toBe('Serum Tube 30ml')
        ->and(Notification::where('type', 'validation_plan')->exists())->toBeTrue();

    $this->actingAs($pie)->post(route('validation.plans.confirm', $plan), [])->assertForbidden();
    $this->actingAs($ppic)->post(route('validation.plans.confirm', $plan), ['ppic_note' => 'Slot Tuesday'])->assertRedirect();

    $plan->refresh();
    expect($plan->status)->toBe('Confirmed')
        ->and($plan->ppic_note)->toBe('Slot Tuesday')
        ->and($plan->confirmed_by_name)->toBe($ppic->name);

    // Everybody reads the list; a confirmed plan cannot be cancelled any more.
    $this->actingAs($other)->get(route('validation.plans.index'))->assertOk();
    $this->actingAs($pie)->post(route('validation.plans.cancel', $plan))->assertStatus(422);
});

test('the requester can cancel an open plan, another PIE cannot', function () {
    $pie = vaUser('PIE');
    $assessment = vaAssessment($pie);
    $this->actingAs($pie)->post(route('validation.plans.store'), ['case_id' => $assessment->case_id, 'week' => '2026-12-09']);
    $plan = ValidationPlan::firstOrFail();

    $this->actingAs(vaUser('PIE'))->post(route('validation.plans.cancel', $plan))->assertForbidden();
    $this->actingAs($pie)->post(route('validation.plans.cancel', $plan))->assertRedirect();
    expect($plan->fresh()->status)->toBe('Cancelled');
});

test('a tooling is linked to a Case without writing pm_toolings, and only once', function () {
    $pie = vaUser('PIE');
    $a = vaAssessment($pie);
    $b = vaAssessment($pie, ['product_id' => vaProduct('Second', 'FG-9')->id]);
    $tooling = Tooling::create(['npd_no' => '1300/NPD', 'product_name' => 'Cushion', 'packaging_type' => 'Cushion', 'status' => 'Menunggu']);
    $before = DB::table('pm_toolings')->where('id', $tooling->id)->first();

    $this->actingAs(vaUser('PRNI'))->post(route('journey.toolings.store', $a->case_id), ['tooling_id' => $tooling->id])->assertForbidden();

    $this->actingAs($pie)->post(route('journey.toolings.store', $a->case_id), ['tooling_id' => $tooling->id])->assertRedirect();
    expect(ValidationCaseLink::where('kind', 'tooling')->where('case_id', $a->case_id)->count())->toBe(1)
        ->and(DB::table('pm_toolings')->where('id', $tooling->id)->first())->toEqual($before);

    // Linking it again to the same Case is a no-op; to another Case it is rejected.
    $this->actingAs($pie)->post(route('journey.toolings.store', $a->case_id), ['tooling_id' => $tooling->id])->assertRedirect();
    expect(ValidationCaseLink::where('kind', 'tooling')->count())->toBe(1);
    $this->actingAs($pie)->post(route('journey.toolings.store', $b->case_id), ['tooling_id' => $tooling->id])->assertSessionHasErrors('tooling_id');

    // The Case page lists it, then unlink frees it.
    $this->actingAs($pie)->get(route('journey.show', $a->case_id))
        ->assertInertia(fn ($page) => $page->has('toolings', 1)->where('assessment.client', 'Acme Beauty')->where('canManageCase', true));

    $this->actingAs($pie)->delete(route('journey.toolings.destroy', [$a->case_id, $tooling->id]))->assertRedirect();
    expect(ValidationCaseLink::where('kind', 'tooling')->count())->toBe(0);
});

test('improvements get their own sequential IMP-YYYY number once', function () {
    $owner = User::factory()->role('Staff')->create();
    $make = fn (string $title, string $at) => tap(Improvement::create(['title' => $title, 'submitted_by_user_id' => $owner->id, 'status' => 'Baru', 'decision' => 'Pending']), function ($i) use ($at) {
        DB::table('pm_improvements')->where('id', $i->id)->update(['submitted_at' => $at]);
    })->fresh();

    $first = $make('One', '2026-03-01 10:00:00');
    $second = $make('Two', '2026-04-01 10:00:00');
    $nextYear = $make('Three', '2027-01-05 10:00:00');

    $assign = app(AssignImprovementNumber::class);
    expect($assign($first))->toBe('IMP-2026-001')
        ->and($assign($second))->toBe('IMP-2026-002')
        ->and($assign($first))->toBe('IMP-2026-001')
        ->and($assign($nextYear))->toBe('IMP-2027-001');

    expect(AssignImprovementNumber::numbersFor([$first->id, $second->id]))->toBe([$first->id => 'IMP-2026-001', $second->id => 'IMP-2026-002']);
});

test('submitting an improvement numbers it, and the backfill command is idempotent with a dry run', function () {
    $owner = User::factory()->role('Staff')->create();

    $created = app(SaveImprovement::class)(null, ['title' => 'Fresh idea'], $owner);
    $year = Carbon::now()->format('Y');
    expect(AssignImprovementNumber::numbersFor([$created->id])[$created->id])->toBe("IMP-{$year}-001");

    $old = Improvement::create(['title' => 'Old one', 'submitted_by_user_id' => $owner->id, 'status' => 'Baru', 'decision' => 'Pending']);

    $this->artisan('validation:number-improvements', ['--dry-run' => true])->assertSuccessful();
    expect(AssignImprovementNumber::numbersFor([$old->id]))->toBe([]);

    $this->artisan('validation:number-improvements')->assertSuccessful();
    $numbers = AssignImprovementNumber::numbersFor([$created->id, $old->id]);
    expect($numbers)->toHaveCount(2)->and($numbers[$created->id])->toBe("IMP-{$year}-001");

    $this->artisan('validation:number-improvements')->assertSuccessful();
    expect(AssignImprovementNumber::numbersFor([$created->id, $old->id]))->toBe($numbers);
});

test('creating a trial from a Case pre-fills from the assessment and joins that Case', function () {
    $pie = vaUser('PIE');
    $assessment = vaAssessment($pie);
    $case = $assessment->case;

    $this->actingAs($pie)->get(route('trials.create', ['case' => $case->id]))
        ->assertInertia(fn ($page) => $page
            ->where('caseRef.case_no', $case->case_no)
            ->where('prefill.product_id', $assessment->product_id)
            ->where('prefill.product_type', 'Tube')
            ->where('prefill.risk_level', 'High')
            ->where('prefill.validation_scope', ['Retail'])
            ->where('prefill.machine_used', [machineChoice('Line A')])
            ->where('prefill.validation_category', 'Trial NPD base on sales forecast')
            ->where('prefill.pm_ready_date', null));

    // The Assignment picker lists Cases that have an Assessment.
    $this->actingAs($pie)->get(route('trials.create'))
        ->assertInertia(fn ($page) => $page
            ->where('caseOptions.0.value', (string) $case->id)
            ->where('prefill', null));

    // Bulk / PM codes and the notes of the Assessment flow into the trial form.
    ValidationAssessmentItem::create(['assessment_id' => $assessment->id, 'kind' => 'bulk', 'code' => 'BLK-001']);
    ValidationAssessmentItem::create(['assessment_id' => $assessment->id, 'kind' => 'pm', 'code' => 'PM-001']);
    ValidationAssessmentItem::create(['assessment_id' => $assessment->id, 'kind' => 'pm', 'code' => 'PM-002']);
    $assessment->update(['notes' => 'Client minta uji ulang']);

    $this->actingAs($pie)->get(route('trials.create', ['case' => $case->id]))
        ->assertInertia(fn ($page) => $page
            ->where('prefill.bulk_code', 'BLK-001')
            ->where('prefill.bom', 'PM-001, PM-002')
            ->where('prefill.reason', 'Client minta uji ulang'));

    // An unknown Case sends the user back with an error toast, not a broken form.
    $this->actingAs($pie)->get(route('trials.create', ['case' => 99999]))->assertRedirect();

    $this->actingAs($pie)->post(route('trials.store'), [
        'case_id' => $case->id,
        'product_id' => $assessment->product_id,
        'product_type' => 'Tube',
        'validation_date' => '2026-12-01',
        'validation_category' => 'Trial NPD base on sales forecast',
        'risk_level' => 'High',
        'validation_scope' => ['Retail'],
        'machine_used' => [machineChoice('Line A')],
        'estimate_qty' => 100,
        'batch_number' => 'B-1',
        'bulk_code' => 'BULK-1',
        'support_team' => 'PIE',
        'initiated_person_team' => 'Zahra',
        'reason' => 'New',
        'bom' => 'BOM',
    ])->assertRedirect();

    $trial = Trial::firstOrFail();
    $links = ValidationCaseLink::where('kind', 'trial')->where('ref_key', (string) $trial->id)->get();
    expect($links)->toHaveCount(1)
        ->and((int) $links->first()->case_id)->toBe($case->id)
        // Still a Draft, so not counted as an attempt yet.
        ->and($links->first()->attempt_no)->toBeNull();

    // No second Case was made behind the user's back.
    expect(ValidationCase::count())->toBe(1);
});

test('a trial created for a Case of another type still joins the chosen Case', function () {
    $pie = vaUser('PIE');
    $assessment = vaAssessment($pie, ['case_type' => 'IMP']);

    // The trial's own category says NPD, so the automatic grouping would open an NPD Case first.
    $this->actingAs($pie)->post(route('trials.store'), [
        'case_id' => $assessment->case_id,
        'product_id' => $assessment->product_id,
        'product_type' => 'Tube',
        'validation_date' => '2026-12-01',
        'validation_category' => 'Trial NPD base on sales forecast',
        'risk_level' => 'Low',
        'validation_scope' => ['Retail'],
        'machine_used' => [machineChoice('Line A')],
        'estimate_qty' => 1,
        'batch_number' => 'B',
        'bulk_code' => 'C',
        'support_team' => 'PIE',
        'initiated_person_team' => 'Z',
        'reason' => 'r',
        'bom' => 'b',
    ])->assertRedirect();

    $trial = Trial::firstOrFail();
    $link = ValidationCaseLink::where('kind', 'trial')->where('ref_key', (string) $trial->id)->firstOrFail();
    expect((int) $link->case_id)->toBe($assessment->case_id);
});

test('assessment lang group has id en ko parity', function () {
    $keys = fn (string $locale) => array_keys(Arr::dot(require lang_path("{$locale}/assessment.php")));

    expect($keys('en'))->toBe($keys('id'))->and($keys('ko'))->toBe($keys('id'));
});

test('an improvement is tied to one Case, shown on both pages, and its Project inherits the Case on To Project', function () {
    $pie = vaUser('PIE');
    $a = vaAssessment($pie);
    $b = vaAssessment($pie, ['product_id' => vaProduct('Second', 'FG-9')->id]);
    $owner = User::factory()->role('Staff')->create();
    $improvement = Improvement::create([
        'title' => 'Faster filling',
        'department' => 'PROD',
        'submitted_by_user_id' => $owner->id,
        'status' => 'Review PI',
        'decision' => 'Pending',
    ]);

    $this->actingAs(vaUser('PRNI'))->post(route('journey.improvements.store', $a->case_id), ['improvement_id' => $improvement->id])->assertForbidden();

    $this->actingAs($pie)->post(route('journey.improvements.store', $a->case_id), ['improvement_id' => $improvement->id])->assertRedirect();
    expect(ValidationCaseLink::where('kind', 'improvement')->where('case_id', $a->case_id)->count())->toBe(1);

    // Once only: same Case is a no-op, another Case is rejected.
    $this->actingAs($pie)->post(route('journey.improvements.store', $a->case_id), ['improvement_id' => $improvement->id])->assertRedirect();
    expect(ValidationCaseLink::where('kind', 'improvement')->count())->toBe(1);
    $this->actingAs($pie)->post(route('journey.improvements.store', $b->case_id), ['improvement_id' => $improvement->id])->assertSessionHasErrors('improvement_id');

    $this->actingAs($pie)->get(route('journey.show', $a->case_id))
        ->assertInertia(fn ($page) => $page->has('improvements', 1)->where('improvements.0.title', 'Faster filling'));
    $this->actingAs($pie)->get(route('projects.improvements.show', $improvement))
        ->assertInertia(fn ($page) => $page->where('validationCase.case_no', $a->case->case_no));

    // "To Project" ties the new Project to the same Case.
    $this->actingAs($pie)->post(route('projects.improvements.convert', $improvement))->assertRedirect();
    $projectId = $improvement->fresh()->project_id;
    $link = ValidationCaseLink::where('kind', 'project')->where('ref_key', (string) $projectId)->firstOrFail();
    expect((int) $link->case_id)->toBe($a->case_id);

    $this->actingAs($pie)->delete(route('journey.improvements.destroy', [$a->case_id, $improvement->id]))->assertRedirect();
    expect(ValidationCaseLink::where('kind', 'improvement')->count())->toBe(0);
});

test('an improvement linked after it became a Project brings that Project along', function () {
    $pie = vaUser('PIE');
    $a = vaAssessment($pie);
    $owner = User::factory()->role('Staff')->create();
    $improvement = Improvement::create(['title' => 'Late link', 'submitted_by_user_id' => $owner->id, 'status' => 'Review PI', 'decision' => 'Pending']);

    $this->actingAs($pie)->post(route('projects.improvements.convert', $improvement))->assertRedirect();
    $projectId = $improvement->fresh()->project_id;
    expect(ValidationCaseLink::where('kind', 'project')->count())->toBe(0);

    $this->actingAs($pie)->post(route('journey.improvements.store', $a->case_id), ['improvement_id' => $improvement->id])->assertRedirect();
    expect((int) ValidationCaseLink::where('kind', 'project')->where('ref_key', (string) $projectId)->value('case_id'))->toBe($a->case_id);
});

test('an older Case without an Assessment can be completed, keeping its number', function () {
    vaOptions();
    $pie = vaUser('PIE');
    $product = vaProduct('Backfilled Cream', 'FG-77');
    $case = ValidationCase::create([
        'case_no' => 'VAL-IMP-2610-007', 'case_type' => 'IMP', 'period' => '2610', 'seq' => 7,
        'product_id' => $product->id, 'product_name' => $product->product_name, 'source' => 'backfill',
    ]);

    // The Case page offers it, and the register opens the dialog for it.
    $this->actingAs($pie)->get(route('journey.show', $case->id))
        ->assertInertia(fn ($page) => $page->where('assessment', null)->where('canEditAssessment', true));
    $this->actingAs($pie)->get(route('validation.assessments.index', ['complete' => $case->id]))
        ->assertInertia(fn ($page) => $page->where('completeCase.case_no', 'VAL-IMP-2610-007')->where('completeCase.product_id', $product->id));

    $payload = vaPayload(['product_id' => $product->id]);
    unset($payload['case_type']);
    $this->actingAs(vaUser('PRNI'))->post(route('validation.assessments.store'), $payload + ['case_id' => $case->id])->assertForbidden();
    $this->actingAs($pie)->post(route('validation.assessments.store'), $payload + ['case_id' => $case->id])->assertRedirect();

    $assessment = ValidationAssessment::firstOrFail();
    expect((int) $assessment->case_id)->toBe($case->id)
        ->and(ValidationCase::count())->toBe(1)
        ->and($case->fresh()->case_no)->toBe('VAL-IMP-2610-007');

    // A Case can only be completed once, and a done Case is not offered again.
    $this->actingAs($pie)->post(route('validation.assessments.store'), $payload + ['case_id' => $case->id])->assertSessionHasErrors('case_id');
    $this->actingAs($pie)->get(route('validation.assessments.index', ['complete' => $case->id]))
        ->assertInertia(fn ($page) => $page->where('completeCase', null));

    // Without a Case to complete, the type is still required.
    $this->actingAs($pie)->post(route('validation.assessments.store'), $payload)->assertSessionHasErrors('case_type');
});

test('an Assessment can start from a Check Tooling and links it to the new Case', function () {
    vaOptions();
    $pie = vaUser('PIE');
    $tooling = Tooling::create([
        'npd_no' => 'TLG-001', 'doc_code' => 'FR.PRNI.002.00', 'product_name' => 'Serum Tube 30ml', 'client_code' => 'Acme',
        'packaging_type' => 'Tube', 'product_type' => 'Tube', 'quantity_po' => '5.000 pcs', 'recommended_machine' => 'Line A',
        'risk_level' => 'High', 'status' => 'Draft', 'submitted_by_user_id' => $pie->id, 'production_note' => 'Cek nozzle',
    ]);

    $this->actingAs($pie)->get(route('validation.assessments.index', ['from_tooling' => $tooling->id]))
        ->assertInertia(fn ($page) => $page
            ->where('source.kind', 'tooling')
            ->where('source.values.sku_name', 'Serum Tube 30ml')
            ->where('source.values.client', 'Acme')
            ->where('source.values.qty_po', 5000)
            ->where('source.values.packaging_type', 'Tube')
            ->where('source.values.risk_level', 'High')
            ->where('source.existing_case_id', null));

    $this->actingAs($pie)->post(route('validation.assessments.store'), vaPayload(['from_tooling_id' => $tooling->id]))
        ->assertSessionHasNoErrors();

    $assessment = ValidationAssessment::firstOrFail();
    expect(ValidationCaseLink::query()->where('kind', 'tooling')->where('ref_key', (string) $tooling->id)->value('case_id'))
        ->toBe($assessment->case_id);

    // The tooling now belongs to a Case: no second Assessment can start from it.
    $this->actingAs($pie)->get(route('validation.assessments.index', ['from_tooling' => $tooling->id]))
        ->assertInertia(fn ($page) => $page->where('source', null));
    $this->actingAs($pie)->post(route('validation.assessments.store'), vaPayload(['from_tooling_id' => $tooling->id]))
        ->assertSessionHasErrors('from_tooling_id');

    // The trial form of that Case now falls back on the tooling for missing data.
    $this->actingAs($pie)->get(route('trials.create', ['case' => $assessment->case_id]))
        ->assertInertia(fn ($page) => $page->where('prefill.machine_used', [machineChoice('Line A')]));
});

test('an Assessment can start from an Improvement and links it to the new Case', function () {
    vaOptions();
    $pie = vaUser('PIE');
    $improvement = Improvement::create(['title' => 'Nozzle lebih rapat', 'issue' => 'Bocor', 'submitted_by_user_id' => $pie->id, 'status' => 'Baru', 'decision' => 'Pending']);

    $this->actingAs($pie)->get(route('validation.assessments.index', ['from_improvement' => $improvement->id]))
        ->assertInertia(fn ($page) => $page->where('source.kind', 'improvement')->where('source.label', 'Nozzle lebih rapat'));

    $this->actingAs($pie)->post(route('validation.assessments.store'), vaPayload(['from_improvement_id' => $improvement->id]))
        ->assertSessionHasNoErrors();

    expect(ValidationCaseLink::query()->where('kind', 'improvement')->where('ref_key', (string) $improvement->id)->exists())->toBeTrue();

    // Only PIE can open the dialog from a source.
    $staff = vaUser('PRD');
    $this->actingAs($staff)->get(route('validation.assessments.index', ['from_improvement' => $improvement->id]))
        ->assertInertia(fn ($page) => $page->where('source', null));
});

function vaTooling(User $by, string $npdNo = 'TLG-002'): Tooling
{
    return Tooling::create([
        'npd_no' => $npdNo, 'doc_code' => 'FR.PRNI.002.00', 'product_name' => 'Serum Tube 30ml', 'client_code' => 'Acme',
        'packaging_type' => 'Tube', 'product_type' => 'Tube', 'quantity_po' => '5.000 pcs', 'recommended_machine' => 'Line A',
        'risk_level' => 'High', 'status' => 'Draft', 'submitted_by_user_id' => $by->id,
    ]);
}

test('a tooling or improvement can only belong to one Case, also when a save races past the check', function () {
    $pie = vaUser('PIE');
    $caseA = vaAssessment($pie)->case;
    $caseB = vaAssessment($pie, ['product_id' => vaProduct('Other Tube', 'FG-B1')->id, 'fg_code' => vaFg('FG-B1')->fg_code])->case;
    $tooling = vaTooling($pie);
    $improvement = Improvement::create(['title' => 'Nozzle', 'issue' => 'Bocor', 'submitted_by_user_id' => $pie->id, 'status' => 'Baru', 'decision' => 'Pending']);

    $linkTooling = app(LinkCaseTooling::class);
    $linkImprovement = app(LinkCaseImprovement::class);

    // Same Case again is idempotent; another Case is refused.
    $linkTooling->link($caseA, $tooling, $pie);
    $linkTooling->link($caseA, $tooling, $pie);
    expect(fn () => $linkTooling->link($caseB, $tooling, $pie))->toThrow(ValidationException::class);
    $linkImprovement->link($caseA, $improvement, $pie);
    expect(fn () => $linkImprovement->link($caseB, $improvement, $pie))->toThrow(ValidationException::class);
    expect(ValidationCaseLink::query()->where('kind', 'tooling')->where('ref_key', (string) $tooling->id)->count())->toBe(1);

    // Race: a competing save inserts the link after our check but before our insert.
    $tooling2 = vaTooling($pie, 'TLG-003');
    $improvement2 = Improvement::create(['title' => 'Cap', 'issue' => 'Longgar', 'submitted_by_user_id' => $pie->id, 'status' => 'Baru', 'decision' => 'Pending']);
    $racing = true;
    ValidationCaseLink::creating(function (ValidationCaseLink $link) use ($caseA, &$racing) {
        if ($racing && in_array($link->kind, ['tooling', 'improvement'], true) && (int) $link->case_id !== $caseA->id) {
            DB::table('vd_case_links')->insert([
                'case_id' => $caseA->id, 'kind' => $link->kind, 'ref_id' => $link->ref_id, 'ref_key' => $link->ref_key,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    });

    expect(fn () => $linkTooling->link($caseB, $tooling2, $pie))->toThrow(ValidationException::class);
    expect(fn () => $linkImprovement->link($caseB, $improvement2, $pie))->toThrow(ValidationException::class);
    expect(ValidationCaseLink::query()->where('kind', 'tooling')->where('ref_key', (string) $tooling2->id)->value('case_id'))->toBe($caseA->id);
    $racing = false;
});

test('the trial reason does not repeat the Check Tooling number when the Assessment notes already name it', function () {
    $pie = vaUser('PIE');
    $assessment = vaAssessment($pie, ['notes' => 'Dari Check Tooling TLG-010, cek nozzle']);
    $case = $assessment->case;
    $prefill = app(CaseTrialPrefill::class);

    // (c) no tooling linked: only the notes.
    expect($prefill->build($case)['reason'])->toBe('Dari Check Tooling TLG-010, cek nozzle');

    // (a) the notes already carry the number: still one line.
    app(LinkCaseTooling::class)->link($case, vaTooling($pie, 'TLG-010'), $pie);
    expect($prefill->build($case)['reason'])->toBe('Dari Check Tooling TLG-010, cek nozzle');

    // (b) the notes do not carry it: the tooling line is added.
    $assessment->notes = 'Catatan PIE';
    $assessment->save();
    expect($prefill->build($case->fresh())['reason'])->toBe("Catatan PIE\nCheck Tooling TLG-010");
});

test('carry-over copies an unexecuted past plan into this week, skips executed ones and runs once', function () {
    $pie = vaUser('PIE');
    $a1 = vaAssessment($pie);
    $a2 = vaAssessment($pie, ['product_name' => 'Other Serum']);

    $old = fn ($a) => ValidationPlan::create([
        'case_id' => $a->case_id, 'product_id' => $a->product_id, 'product_name' => 'P',
        'week_start' => '2026-12-07', 'status' => 'Confirmed', 'requested_by_user_id' => $pie->id, 'requested_by_name' => $pie->name,
    ]);
    $p1 = $old($a1);
    $p2 = $old($a2);
    $a1->pm_received_date = null;
    $a1->pm_na = false;
    $a1->bulk_received_date = Carbon::parse('2026-12-01');
    $a1->save();

    // Plan 2 was executed: a linked trial left Draft.
    $trial = Trial::create([
        'trial_code' => 'TRIAL-CO-1', 'product_name' => 'P', 'finish_good_code' => 'FG-A1', 'product_type' => 'Tube',
        'progress_status' => 'In Review', 'revision_no' => 0, 'created_by' => $pie->email,
    ]);
    ValidationCaseLink::create(['case_id' => $a2->case_id, 'kind' => 'trial', 'ref_id' => $trial->id, 'ref_key' => (string) $trial->id]);

    $this->artisan('validation:plans-carry-over', ['--dry-run' => true])->assertSuccessful();
    expect(ValidationPlan::count())->toBe(2);

    $created = app(CarryOverValidationPlans::class)(Carbon::parse('2026-12-14'));
    expect($created)->toBe(1);

    $copy = ValidationPlan::where('carried_from_id', $p1->id)->firstOrFail();
    expect($copy->week_start->toDateString())->toBe('2026-12-14')
        ->and($copy->status)->toBe('Confirmed')
        ->and($copy->carry_reason)->toBe('PM belum diterima')
        ->and($p1->fresh()->carried_over_at)->not->toBeNull()
        ->and(ValidationPlan::where('carried_from_id', $p2->id)->exists())->toBeFalse();

    // Second run is a no-op for the origin, and the new plan is not past yet.
    expect(app(CarryOverValidationPlans::class)(Carbon::parse('2026-12-14')))->toBe(0);

    // PIE completes the reason; a non-PIE cannot.
    $this->actingAs($pie)->post(route('validation.plans.reason', $copy), ['carry_reason' => 'Line penuh'])->assertRedirect();
    expect($copy->fresh()->carry_reason)->toBe('Line penuh');
    $this->actingAs(vaUser('QA'))->post(route('validation.plans.reason', $copy), ['carry_reason' => 'x'])->assertForbidden();
    $this->actingAs($pie)->post(route('validation.plans.reason', $p2), ['carry_reason' => 'x'])->assertStatus(422);
});

test('an assessment can be saved without customer or brand', function () {
    $pie = vaUser('PIE');
    vaOptions();

    $this->actingAs($pie)->post(route('validation.assessments.store'), vaPayload(['client' => '', 'brand' => '']))
        ->assertSessionHasNoErrors();

    expect(ValidationAssessment::firstOrFail()->client)->toBe('');
});

// ------------------------------------------- weekly plan table (piloting #12)

function vaPlanFor(ValidationAssessment $assessment, string $week = '2026-12-09'): ValidationPlan
{
    test()->actingAs(vaUser('PIE'))->post(route('validation.plans.store'), ['case_id' => $assessment->case_id, 'week' => $week])->assertRedirect();

    return ValidationPlan::query()->where('case_id', $assessment->case_id)->latest('id')->firstOrFail();
}

test('the weekly plan table carries the assessment data and derives PM and Bulk readiness from the received dates', function () {
    $assessment = vaAssessment(null, [
        'qty_po_text' => '5,000/sku',
        'pm_received_date' => now()->subDay()->toDateString(),
        'bulk_received_date' => now()->addDays(5)->toDateString(),
    ]);
    vaPlanFor($assessment);

    $this->actingAs(vaUser('QA'))->get(route('validation.plans.index'))
        ->assertOk()
        ->assertInertia(fn ($p) => $p
            ->where('plans.data.0.week_label', 'W50')
            ->where('plans.data.0.client', 'Acme Beauty')
            ->where('plans.data.0.qty', '5,000/sku')
            ->where('plans.data.0.sales_month', fn ($m) => str_contains((string) $m, '2027'))
            ->where('plans.data.0.pm.state', 'ready')
            ->where('plans.data.0.bulk.state', 'expected')
            ->where('plans.data.0.bulk.date', now()->addDays(5)->toDateString()));
});

test('a missing PM date is pending and Bulk N/A is not a pending item', function () {
    $assessment = vaAssessment(null, ['bulk_na' => true]);
    vaPlanFor($assessment);

    $this->actingAs(vaUser('QA'))->get(route('validation.plans.index'))
        ->assertInertia(fn ($p) => $p
            ->where('plans.data.0.pm.state', 'pending')
            ->where('plans.data.0.pm.date', null)
            ->where('plans.data.0.bulk.state', 'na'));
});

test('the plan Excel export has the W50 columns, every matching row, and follows the filters', function () {
    $first = vaAssessment(null, ['qty_po_text' => '1,000/sku', 'pm_received_date' => now()->subDay()->toDateString()]);
    $planOne = vaPlanFor($first);
    $second = vaAssessment(null, ['client' => 'Other Client', 'product_id' => vaProduct('Lotion Bottle', 'FG-B2')->id, 'fg_code' => vaFg('FG-B2')->fg_code]);
    vaPlanFor($second, '2026-12-16');
    $planOne->status = 'Confirmed';
    $planOne->save();

    $user = vaUser('QA');

    $load = function (array $query) use ($user) {
        $response = $this->actingAs($user)->get(route('validation.plans.export', $query));
        $response->assertOk();
        expect($response->headers->get('content-type'))->toContain('spreadsheetml');
        $path = tempnam(sys_get_temp_dir(), 'plan').'.xlsx';
        file_put_contents($path, $response->streamedContent());
        $sheet = IOFactory::load($path)->getActiveSheet()->toArray();
        unlink($path);

        return $sheet;
    };

    $all = $load([]);
    expect($all)->toHaveCount(3)
        ->and($all[0][0])->toBe(__('assessment.plan.columns.no'))
        ->and($all[0][9])->toBe(__('assessment.plan.columns.remark'))
        // oldest week first
        ->and($all[1][1])->toBe('W50')->and($all[2][1])->toBe('W51')
        ->and($all[1][3])->toBe('Acme Beauty')->and($all[1][5])->toBe('1,000/sku')
        ->and($all[1][6])->toContain(__('assessment.plan.state.ready'));

    $confirmed = $load(['status' => 'Confirmed']);
    expect($confirmed)->toHaveCount(2)->and($confirmed[1][3])->toBe('Acme Beauty');
});

test('the plan PDF export renders for anyone who can read the plan', function () {
    vaPlanFor(vaAssessment());

    $this->actingAs(vaUser('QA'))->get(route('validation.plans.pdf'))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

test('PendingActions lists plans to confirm for PPIC, the requester waits, improvements go to PIE and delete requests to Admin', function () {
    $assessment = vaAssessment();
    $requester = User::findOrFail(vaPlanFor($assessment)->requested_by_user_id);

    $ppic = vaUser('PPIC');
    $pie = vaUser('PIE');
    $admin = User::factory()->role('Admin')->create();

    $owner = User::factory()->role('Staff')->create();
    Improvement::create(['title' => 'Tube neck', 'submitted_by_user_id' => $owner->id, 'status' => 'Baru', 'source' => 'other_department']);

    $trial = Trial::create([
        'trial_code' => 'T-DEL', 'product_name' => 'P', 'finish_good_code' => 'FG-1', 'product_type' => 'Tube',
        'progress_status' => 'In Review', 'revision_no' => 0, 'created_by' => $owner->email,
    ]);
    TrialDeleteRequest::create([
        'trial_id' => $trial->id, 'reason' => 'Wrong SKU', 'status' => 'Pending',
        'requested_by_user_id' => $owner->id, 'requested_by_name' => $owner->name,
    ]);

    $docs = fn (User $u, string $list = 'todo') => collect(PendingActions::for($u)[$list])->pluck('action', 'doc')->all();

    expect($docs($ppic))->toMatchArray(['plan' => 'confirm'])
        ->and($docs($pie))->toMatchArray(['improvement' => 'review'])
        ->and($docs($requester, 'waiting'))->toMatchArray(['plan' => 'waiting'])
        ->and($docs($admin))->toMatchArray(['delete' => 'decide'])
        ->and($docs($owner, 'waiting'))->toMatchArray(['delete' => 'waiting'])
        ->and($docs($owner))->not->toHaveKey('improvement');
});

test('an edit from the form keeps the stored customer, brand, QCO and received dates', function () {
    $pie = vaUser('PIE');
    vaOptions();
    $payload = vaPayload(['client' => 'Acme Beauty', 'brand' => 'Acme', 'qco_no' => 'QCO-1', 'pm_received_date' => '2026-12-01']);
    $this->actingAs($pie)->post(route('validation.assessments.store'), $payload)->assertSessionHasNoErrors();
    $assessment = ValidationAssessment::query()->latest('id')->firstOrFail();

    $this->actingAs($pie)->put(route('validation.assessments.update', $assessment), Arr::except($payload, ['client', 'brand', 'qco_no', 'pm_received_date']))
        ->assertSessionHasNoErrors();

    expect($assessment->refresh())
        ->client->toBe('Acme Beauty')
        ->brand->toBe('Acme')
        ->qco_no->toBe('QCO-1')
        ->and($assessment->pm_received_date?->toDateString())->toBe('2026-12-01');
});

test('the validation meeting date is saved and filters and sorts the Product Journey list', function () {
    $pie = vaUser('PIE');
    $old = vaAssessment($pie, ['validation_meeting_date' => '2026-12-01', 'product_id' => vaProduct('Meet A', 'FG-M1')->id]);
    $new = vaAssessment($pie, ['validation_meeting_date' => '2026-12-15', 'product_id' => vaProduct('Meet B', 'FG-M2')->id]);
    $none = vaAssessment($pie, ['product_id' => vaProduct('Meet C', 'FG-M3')->id]);

    $ids = fn (array $query) => collect($this->actingAs($pie)->get(route('journey.index', $query))
        ->viewData('page')['props']['cases']['data'])->pluck('id')->all();

    expect($ids([]))->toBe([$new->case_id, $old->case_id, $none->case_id])
        ->and($ids(['meeting_from' => '2026-12-10']))->toBe([$new->case_id])
        ->and($ids(['meeting_to' => '2026-12-10']))->toBe([$old->case_id]);
});
