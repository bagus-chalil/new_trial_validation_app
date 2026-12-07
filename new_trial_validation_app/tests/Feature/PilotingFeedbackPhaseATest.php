<?php

use App\Models\MdFinishedGood;
use App\Models\MdPackagingMaterial;
use App\Models\Product;
use App\Models\Tooling;
use App\Models\Trial;
use App\Models\TrialLineConfigurationReport;
use App\Models\User;
use App\Models\ValidationCaseLink;

/*
 * Piloting feedback Trial Validation v2.0, Fase A (2026-12): dashboard
 * breakdown without Mixing, My Work product type + Check Tooling link,
 * Line Configuration report without customer, "Waiting on" tab.
 */

function pfaTrial(string $status = 'In Review', string $productType = 'Tube', string $owner = 'pfa.owner@local.test'): Trial
{
    $product = Product::create(['product_name' => 'PFA Cream '.uniqid(), 'finish_good_code' => 'FG-PFA']);
    $product->is_active = true;
    $product->save();

    $trial = Trial::create([
        'trial_code' => 'TRIAL-PFA-'.uniqid(),
        'product_id' => $product->id,
        'product_name' => $product->product_name,
        'finish_good_code' => 'FG-PFA',
        'product_type' => $productType,
        'validation_category' => 'Trial NPD base on sales forecast',
        'progress_status' => $status,
        'current_step' => $status === 'Draft' ? 'Validation' : 'Review',
        'created_by' => $owner,
        'validation_date' => '2026-12-01',
        'batch_number' => 'B1',
        'bulk_code' => 'BC1',
        'support_team' => 'QA',
        'initiated_person_team' => 'Someone',
        'reason' => 'Testing',
        'bom' => 'BOM',
        'revision_no' => 0,
    ]);

    test()->artisan('validation:backfill-cases')->assertSuccessful();

    return $trial;
}

function pfaLinkTooling(Trial $trial, string $npdNo): Tooling
{
    $caseId = ValidationCaseLink::where('kind', 'trial')->where('ref_id', $trial->id)->value('case_id');
    $tooling = Tooling::create(['npd_no' => $npdNo, 'product_name' => 'X']);
    ValidationCaseLink::create(['case_id' => $caseId, 'kind' => 'tooling', 'ref_id' => $tooling->id, 'ref_key' => (string) $tooling->id]);

    return $tooling;
}

test('the product type breakdown leaves out legacy Mixing trials', function () {
    $admin = User::factory()->create(['role' => 'Super Admin', 'department' => 'PIE']);
    pfaTrial('In Review', 'Tube');
    pfaTrial('In Review', 'Mixing');

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn ($p) => $p
            ->where('overview.productTypeBreakdown', fn ($rows) => collect($rows)->pluck('label')->doesntContain('Mixing')
                && collect($rows)->pluck('label')->contains('Tube'))
            ->where('overview.productTypePie', fn ($rows) => collect($rows)->pluck('label')->doesntContain('Mixing')));
});

test('My Work trial cards carry the product type and the linked Check Tooling form', function () {
    $owner = User::factory()->create(['role' => 'Staff', 'department' => 'PIE', 'email' => 'pfa.owner@local.test']);
    $trial = pfaTrial('Draft', 'Cushion');
    $tooling = pfaLinkTooling($trial, 'TLG-2026-777');

    $this->actingAs($owner)->get(route('my-work'))
        ->assertOk()
        ->assertInertia(fn ($p) => $p
            ->where('myWork.draftTrials.0.id', $trial->id)
            ->where('myWork.draftTrials.0.product_type', 'Cushion')
            ->where('myWork.draftTrials.0.toolings.0.id', $tooling->id)
            ->where('myWork.draftTrials.0.toolings.0.npd_no', 'TLG-2026-777'));
});

test('a Line Configuration report can be submitted without a customer', function () {
    $user = User::factory()->create(['role' => 'Admin', 'department' => 'PIE']);
    $trial = pfaTrial('In Review');

    $payload = [
        'intent' => 'submit',
        'report_date' => '2026-12-07',
        'pic' => 'PIC',
        'operator' => 'Operator',
        'validation_name' => 'Press powder',
        'total_qty' => '50',
        'setting_qty' => 'N/A',
        'pass_qty' => '50',
        'ng_qty' => '0%',
        'production_standard' => [['line' => 'F', 'workers' => '1', 'capacity' => '70', 'remark' => 'Standard']],
        'line_configuration' => [['equipment' => 'SC Tube 10', 'process' => 'Supply Tube', 'worker' => '1', 'trial_status' => 'Pass', 'remark' => '-']],
        'opinion' => 'OK',
    ];

    $response = $this->actingAs($user)->put(route('trials.line-configuration.update', $trial->id), $payload);

    $response->assertSessionDoesntHaveErrors('client_name');
});

test('the Line Configuration list says who a document waits on and has a Waiting on me tab', function () {
    $maker = User::factory()->create(['role' => 'Staff', 'department' => 'PIE', 'email' => 'pfa.owner@local.test']);
    $other = User::factory()->create(['role' => 'Staff', 'department' => 'PIE']);

    $mine = pfaTrial('In Review');
    $theirs = pfaTrial('In Review', 'Tube', 'someone.else@local.test');
    TrialLineConfigurationReport::create(['trial_id' => $mine->id, 'version' => 1]);
    TrialLineConfigurationReport::create(['trial_id' => $theirs->id, 'version' => 1, 'submitted_at' => now(), 'checked_prod' => true]);

    $this->actingAs($maker)->get(route('validation.line-configuration.index'))
        ->assertOk()
        ->assertInertia(fn ($p) => $p
            ->where('counts.waiting_on_me', 1)
            ->where('rows', fn ($rows) => collect($rows)->firstWhere('trial_id', $mine->id)['waiting_on'] === 'maker'
                && collect($rows)->firstWhere('trial_id', $theirs->id)['waiting_on'] === 'approved_pie')
            ->has('lanes.approved_pie'));

    $this->actingAs($maker)->get(route('validation.line-configuration.index', ['status' => 'waiting_on_me']))
        ->assertInertia(fn ($p) => $p->has('rows', 1)->where('rows.0.trial_id', $mine->id)->where('rows.0.waiting_on_me', true));

    $this->actingAs($other)->get(route('validation.line-configuration.index', ['status' => 'waiting_on_me']))
        ->assertInertia(fn ($p) => $p->has('rows', 0));
});

test('the Assessment page offers the inline FG form only to master data editors and loads PM options on demand', function () {
    $admin = User::factory()->create(['role' => 'Admin', 'department' => 'PIE']);
    $viewer = User::factory()->create(['role' => 'Viewer', 'department' => 'QA']);
    MdPackagingMaterial::create(['pm_code' => 'PM-PFA-1', 'name' => 'Tube 30ml', 'is_active' => true]);

    $this->actingAs($admin)->get(route('validation.assessments.index'))
        ->assertOk()
        ->assertInertia(fn ($p) => $p
            ->where('can.manageMasterData', true)
            ->missing('fgPmOptions')
            ->reloadOnly('fgPmOptions', fn ($r) => $r->where('fgPmOptions.0.value', 'PM-PFA-1')));

    $this->actingAs($viewer)->get(route('validation.assessments.index'))
        ->assertInertia(fn ($p) => $p->where('can.manageMasterData', false));
});

test('an FG saved from the Assessment page lands in the central master and returns to the page', function () {
    $admin = User::factory()->create(['role' => 'Admin', 'department' => 'PIE']);

    $this->actingAs($admin)
        ->from(route('validation.assessments.index'))
        ->post(route('master-data.fg.store'), ['fg_code' => ' pfa-new-01 ', 'name' => 'PFA New Cream'])
        ->assertRedirect(route('validation.assessments.index'));

    expect(MdFinishedGood::where('fg_code', 'PFA-NEW-01')->value('name'))->toBe('PFA New Cream');
});
