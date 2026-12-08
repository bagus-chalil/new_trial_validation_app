<?php

use App\Actions\Trials\CheckTrialCompleteness;
use App\Models\MasterOption;
use App\Models\MdFinishedGood;
use App\Models\Product;
use App\Models\Trial;
use App\Models\User;
use App\Models\ValidationAssessment;
use App\Models\ValidationAssessmentExtra;
use App\Models\ValidationCaseLink;
use App\Models\ValidationTrialMeta;
use App\Services\Validation\CaseTrialPrefill;

/*
 * Piloting feedback v2.0, phase B (the part that doesn't wait on the user
 * mapping): #5 free-text PO quantity, #6 machine / Bulk / PM codes off the
 * Assessment form, #8 PM / Bulk trial received dates (Bulk may be N/A) kept in
 * sync between Assessment and trial and required before Submit for Review.
 */

function pbOptions(): void
{
    machineChoice('Line A');
    foreach (['product_type' => 'Tube', 'validation_scope' => 'Retail', 'machine_used' => 'Line A', 'validation_category' => 'New Product'] as $type => $name) {
        MasterOption::query()->firstOrCreate(['type' => $type, 'name' => $name], ['sort_order' => 0, 'is_active' => true]);
    }
}

function pbProduct(): Product
{
    $product = Product::query()->where('product_name', 'Pilot Serum')->first() ?? Product::create(['product_name' => 'Pilot Serum', 'finish_good_code' => 'FG-PB1']);
    $product->is_active = true;
    $product->save();

    return $product;
}

function pbAssessmentPayload(array $overrides = []): array
{
    MdFinishedGood::query()->firstOrCreate(['fg_code' => 'FG-PB1'], ['name' => 'Pilot Serum', 'is_active' => true]);

    return array_merge([
        'case_type' => 'NPD',
        'product_id' => pbProduct()->id,
        'receive_date' => '2026-12-01',
        'client' => 'Acme Beauty',
        'qty_po_text' => '5,000/sku',
        'packaging_type' => 'Tube',
        'validation_scope' => ['Retail'],
        'recommended_machine' => '',
        'fg_code' => 'FG-PB1',
        'risk_level' => 'Medium',
    ], $overrides);
}

function pbTrialPayload(array $overrides = []): array
{
    return array_merge([
        'product_id' => pbProduct()->id,
        'product_type' => 'Tube',
        'validation_date' => '2026-12-05',
        'validation_category' => 'New Product',
        'risk_level' => 'Low',
        'validation_scope' => ['Retail'],
        'machine_used' => [machineChoice('Line A')],
        'estimate_qty' => 100,
        'batch_number' => 'B-001',
        'bulk_code' => 'BULK-001',
        'support_team' => 'QA Team',
        'initiated_person_team' => 'John Doe',
        'reason' => 'New product validation',
        'bom' => 'BOM details',
    ], $overrides);
}

function pbTrial(int $caseId, string $status = 'Draft', string $owner = 'owner@local.test'): Trial
{
    $trial = Trial::create([
        'trial_code' => 'TRIAL-PB-'.uniqid(),
        'product_id' => pbProduct()->id,
        'product_name' => 'Pilot Serum',
        'product_type' => 'Tube',
        'progress_status' => $status,
        'current_step' => 'Attachment',
        'created_by' => $owner,
        'batch_number' => 'B1',
        'bulk_code' => 'BC1',
        'support_team' => 'QA',
        'initiated_person_team' => 'Someone',
        'reason' => 'Testing',
        'bom' => 'BOM text',
    ]);
    ValidationCaseLink::create(['case_id' => $caseId, 'kind' => 'trial', 'ref_id' => $trial->id, 'ref_key' => (string) $trial->id]);

    return $trial;
}

beforeEach(function () {
    MasterOption::query()->delete();
    pbOptions();
    $this->pie = User::factory()->create(['role' => 'Staff', 'department' => 'PIE', 'email' => 'owner@local.test']);
});

test('#5 the PO quantity is free text and keeps the number column when it starts with a number', function () {
    $this->actingAs($this->pie)->post(route('validation.assessments.store'), pbAssessmentPayload())->assertSessionHasNoErrors();

    $assessment = ValidationAssessment::query()->latest('id')->firstOrFail();
    expect(ValidationAssessmentExtra::query()->where('assessment_id', $assessment->id)->value('qty_po_text'))->toBe('5,000/sku')
        ->and($assessment->qty_po)->toBe(5000);

    $this->actingAs($this->pie)->put(route('validation.assessments.update', $assessment->id), pbAssessmentPayload(['qty_po_text' => 'TBD per SKU']))->assertSessionHasNoErrors();
    expect($assessment->fresh()->qty_po)->toBeNull();

    $this->actingAs($this->pie)->get(route('validation.assessments.index'))
        ->assertInertia(fn ($page) => $page->where('assessments.data.0.qty_po_text', 'TBD per SKU'));
});

test('#8 Assessment received dates fill the editable trials of its Case, not the submitted ones', function () {
    $this->actingAs($this->pie)->post(route('validation.assessments.store'), pbAssessmentPayload())->assertSessionHasNoErrors();
    $assessment = ValidationAssessment::query()->latest('id')->firstOrFail();

    $draft = pbTrial($assessment->case_id);
    $approved = pbTrial($assessment->case_id, 'Approved');

    $this->actingAs($this->pie)->put(route('validation.assessments.update', $assessment->id), pbAssessmentPayload([
        'pm_received_date' => '2026-12-03',
        'bulk_na' => '1',
    ]))->assertSessionHasNoErrors();

    $assessment->refresh();
    expect($assessment->pm_received_date?->toDateString())->toBe('2026-12-03')
        ->and($assessment->bulk_na)->toBeTrue()
        ->and($assessment->bulk_received_date)->toBeNull();

    $meta = ValidationTrialMeta::query()->where('trial_id', $draft->id)->firstOrFail();
    expect($meta->pm_ready_date?->toDateString())->toBe('2026-12-03')
        ->and($meta->bulk_ready_na)->toBeTrue()
        ->and(ValidationTrialMeta::query()->where('trial_id', $approved->id)->exists())->toBeFalse();
});

test('#8 dates saved on the trial form go back to the Case Assessment', function () {
    $this->actingAs($this->pie)->post(route('validation.assessments.store'), pbAssessmentPayload(['pm_received_date' => '2026-12-01']))->assertSessionHasNoErrors();
    $assessment = ValidationAssessment::query()->latest('id')->firstOrFail();

    // New trial made from the Case.
    $this->actingAs($this->pie)->post(route('trials.store'), pbTrialPayload([
        'case_id' => $assessment->case_id,
        'pm_ready_date' => '2026-12-04',
        'bulk_ready_date' => '2026-12-06',
    ]))->assertSessionHasNoErrors();

    $assessment->refresh();
    expect($assessment->pm_received_date?->toDateString())->toBe('2026-12-04')
        ->and($assessment->bulk_received_date?->toDateString())->toBe('2026-12-06')
        ->and($assessment->bulk_na)->toBeFalse();

    // Editing the trial: Bulk becomes N/A.
    $trial = Trial::query()->latest('id')->firstOrFail();
    $this->actingAs($this->pie)->put(route('trials.update', $trial->id), pbTrialPayload([
        'pm_ready_date' => '2026-12-04',
        'bulk_ready_na' => '1',
    ]))->assertSessionHasNoErrors();

    $assessment->refresh();
    expect($assessment->bulk_na)->toBeTrue()
        ->and($assessment->bulk_received_date)->toBeNull()
        ->and(ValidationTrialMeta::query()->where('trial_id', $trial->id)->value('bulk_ready_na'))->toBeTruthy();
});

test('#8 Submit for Review needs the PM date, and the Bulk date unless Bulk is N/A', function () {
    $this->actingAs($this->pie)->post(route('validation.assessments.store'), pbAssessmentPayload())->assertSessionHasNoErrors();
    $assessment = ValidationAssessment::query()->latest('id')->firstOrFail();
    $trial = pbTrial($assessment->case_id);
    $check = app(CheckTrialCompleteness::class);

    $errors = $check($trial);
    expect($errors)->toContain(__('messages.completeness.pm_received_missing'))
        ->toContain(__('messages.completeness.bulk_received_missing'));

    ValidationTrialMeta::create(['trial_id' => $trial->id, 'pm_ready_date' => '2026-12-02', 'bulk_ready_na' => true]);

    $errors = $check($trial);
    expect($errors)->not->toContain(__('messages.completeness.pm_received_missing'))
        ->not->toContain(__('messages.completeness.bulk_received_missing'));
});

test('#8 a trial made from a Case starts with the Assessment Bulk N/A', function () {
    $this->actingAs($this->pie)->post(route('validation.assessments.store'), pbAssessmentPayload(['pm_received_date' => '2026-12-02', 'bulk_na' => '1']))->assertSessionHasNoErrors();
    $assessment = ValidationAssessment::query()->latest('id')->firstOrFail();

    $prefill = app(CaseTrialPrefill::class)->build($assessment->case);

    expect($prefill['pm_ready_date'])->toBe('2026-12-02')
        ->and($prefill['bulk_ready_date'])->toBeNull()
        ->and($prefill['bulk_ready_na'])->toBeTrue();
});

test('#6 saving the Assessment without the hidden fields keeps the old machine and codes', function () {
    $this->actingAs($this->pie)->post(route('validation.assessments.store'), pbAssessmentPayload(['recommended_machine' => 'Line A']))->assertSessionHasNoErrors();
    $assessment = ValidationAssessment::query()->latest('id')->firstOrFail();

    // The form now posts the old value back through a hidden input.
    $this->actingAs($this->pie)->put(route('validation.assessments.update', $assessment->id), pbAssessmentPayload(['recommended_machine' => 'Line A', 'notes' => 'edited']))->assertSessionHasNoErrors();

    expect($assessment->fresh()->recommended_machine)->toBe('Line A');
});
