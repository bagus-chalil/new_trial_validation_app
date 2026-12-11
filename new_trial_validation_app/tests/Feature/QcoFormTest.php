<?php

use App\Models\MdFinishedGood;
use App\Models\QcoForm;
use App\Models\QcoNumber;
use App\Models\RiskAssessment;
use App\Models\User;
use App\Models\ValidationAssessment;
use App\Models\ValidationCase;
use App\Models\ValidationCaseLink;

/*
 * Product Journey phase 9: the QCO form (NPD) starts a Journey. QA fills it.
 */

function qfUser(string $department, string $role = 'Staff'): User
{
    return User::factory()->create(['role' => $role, 'department' => $department]);
}

function qfPayload(array $overrides = []): array
{
    return array_merge([
        'type_of_order' => 'BSTS',
        'issue_date' => '2026-07-21',
        'mkt_staff_name' => 'Faizah',
        'client_name' => 'Dr Cute International Sdn Bhd',
        'client_code' => 'CMY-DCI',
        'brand' => 'DC Skin',
        'product_name' => 'DC Skin MoonGlow Booster Serum',
        'order_qty' => '10,000',
        'pm_items' => [
            'primary' => [['name' => 'Bottle+plug', 'source' => 'import', 'risk' => '', 'note' => '']],
            'secondary' => [],
            'tertiary' => [['name' => 'Partition 1/48', 'source' => 'local', 'risk' => 'L', 'note' => '']],
        ],
        'approvals' => [['key' => 'qa', 'status' => 'Approve', 'comment' => 'ok', 'signed_by' => 'Tin K', 'signed_at' => '2026-08-26']],
    ], $overrides);
}

it('lets QA start a Journey from the QCO form', function () {
    $qa = qfUser('QA');

    $response = $this->actingAs($qa)->post(route('validation.qco-forms.store'), qfPayload());

    $form = QcoForm::query()->firstOrFail();
    $response->assertRedirect(route('journey.show', ['case' => $form->case_id, 'tab' => 'qco']));

    expect($form->qco_number)->toMatch('/^QCO-\d{4}-\d{4}$/')
        ->and($form->client_name)->toBe('Dr Cute International Sdn Bhd')
        ->and($form->pm_items['primary'][0]['name'])->toBe('Bottle+plug')
        ->and($form->pm_items['secondary'])->toBe([])
        ->and(collect($form->approvals)->firstWhere('key', 'qa')['status'])->toBe('Approve')
        // Rows the client did not send still exist from the template.
        ->and(collect($form->approvals)->pluck('key')->all())->toContain('prni', 'logistic');

    $case = ValidationCase::query()->findOrFail($form->case_id);
    expect($case->case_type)->toBe('NPD')
        ->and(ValidationAssessment::query()->where('case_id', $case->id)->value('client'))->toBe('Dr Cute International Sdn Bhd')
        ->and(QcoNumber::query()->where('number', $form->qco_number)->exists())->toBeTrue()
        ->and(ValidationCaseLink::query()->where('case_id', $case->id)->where('kind', 'qco')->where('ref_key', $form->qco_number)->exists())->toBeTrue()
        ->and(RiskAssessment::query()->where('case_id', $case->id)->exists())->toBeTrue();
});

it('accepts an FG that is not in the master by keeping the typed product name', function () {
    $this->actingAs(qfUser('QA'))->post(route('validation.qco-forms.store'), qfPayload())->assertSessionHasNoErrors();

    expect(QcoForm::query()->first()->fg_code)->toBeNull();
});

it('keeps the FG when it exists in the central master', function () {
    MdFinishedGood::query()->create(['fg_code' => 'FG-QF1', 'name' => 'Master QF1', 'is_active' => true]);

    $this->actingAs(qfUser('QA'))->post(route('validation.qco-forms.store'), qfPayload(['fg_code' => 'FG-QF1']))->assertSessionHasNoErrors();

    expect(QcoForm::query()->first()->fg_code)->toBe('FG-QF1')
        ->and(ValidationAssessment::query()->first()->extra->fg_code)->toBe('FG-QF1');
});

it('requires client, product, and a valid order type', function () {
    $this->actingAs(qfUser('QA'))
        ->post(route('validation.qco-forms.store'), qfPayload(['client_name' => '', 'product_name' => '', 'type_of_order' => 'XX']))
        ->assertSessionHasErrors(['client_name', 'product_name', 'type_of_order']);

    expect(QcoForm::query()->count())->toBe(0)->and(QcoNumber::query()->count())->toBe(0);
});

it('blocks users who are not QA from creating a QCO form', function () {
    $this->actingAs(qfUser('PIE'))->get(route('validation.qco-forms.create'))->assertForbidden();
    $this->actingAs(qfUser('PIE'))->post(route('validation.qco-forms.store'), qfPayload())->assertForbidden();
});

it('shows the form to everybody but only QA can change it, and editing keeps the number', function () {
    $qa = qfUser('QA');
    $this->actingAs($qa)->post(route('validation.qco-forms.store'), qfPayload());
    $form = QcoForm::query()->firstOrFail();
    $number = $form->qco_number;

    $this->actingAs(qfUser('PIE'))->get(route('validation.qco-forms.show', $form->id))
        ->assertRedirect(route('journey.show', ['case' => $form->case_id, 'tab' => 'qco']));

    $this->actingAs(qfUser('PIE'))->get(route('journey.show', $form->case_id))
        ->assertInertia(fn ($page) => $page->where('qcoPanel.canEdit', false)->where('qcoPanel.form.id', $form->id));

    $this->actingAs(qfUser('PIE'))->put(route('validation.qco-forms.update', $form->id), qfPayload())->assertForbidden();

    $this->actingAs($qa)->put(route('validation.qco-forms.update', $form->id), qfPayload(['order_qty' => '12,000']))->assertSessionHasNoErrors();

    $form->refresh();
    expect($form->order_qty)->toBe('12,000')
        ->and($form->qco_number)->toBe($number)
        ->and(QcoNumber::query()->count())->toBe(1)
        ->and(ValidationCase::query()->count())->toBe(1);
});

it('puts the QCO form inside the Journey tabs and shows the start button', function () {
    $qa = qfUser('QA');
    $this->actingAs($qa)->post(route('validation.qco-forms.store'), qfPayload());
    $form = QcoForm::query()->firstOrFail();

    $this->actingAs($qa)->get(route('journey.index'))->assertInertia(fn ($page) => $page->where('canStartQco', true));
    $this->actingAs($qa)->get(route('journey.show', $form->case_id))->assertInertia(fn ($page) => $page->where('qcoPanel.form.id', $form->id)->where('stages.0.key', 'qco')->where('stages.1.key', 'trial'));
});

it('carries an FG picked while editing the form over to the Case and Assessment', function () {
    $qa = qfUser('QA');
    MdFinishedGood::query()->create(['fg_code' => 'FG-QF2', 'name' => 'Master QF2', 'is_active' => true]);

    $this->actingAs($qa)->post(route('validation.qco-forms.store'), qfPayload())->assertSessionHasNoErrors();
    $form = QcoForm::query()->firstOrFail();
    expect(ValidationCase::query()->findOrFail($form->case_id)->product_id)->toBeNull();

    $this->actingAs($qa)->put(route('validation.qco-forms.update', $form->id), qfPayload(['fg_code' => 'FG-QF2']))->assertSessionHasNoErrors();

    $case = ValidationCase::query()->findOrFail($form->case_id);
    $assessment = ValidationAssessment::query()->where('case_id', $case->id)->firstOrFail();
    expect($case->product_id)->not->toBeNull()
        ->and($assessment->product_id)->toBe($case->product_id)
        ->and($assessment->extra->fg_code)->toBe('FG-QF2');
});

it('does not replace the product of a Case that already has one when the FG changes later', function () {
    $qa = qfUser('QA');
    MdFinishedGood::query()->create(['fg_code' => 'FG-QF3', 'name' => 'Master QF3', 'is_active' => true]);
    MdFinishedGood::query()->create(['fg_code' => 'FG-QF4', 'name' => 'Master QF4', 'is_active' => true]);

    $this->actingAs($qa)->post(route('validation.qco-forms.store'), qfPayload(['fg_code' => 'FG-QF3']))->assertSessionHasNoErrors();
    $form = QcoForm::query()->firstOrFail();
    $before = ValidationCase::query()->findOrFail($form->case_id)->product_id;

    $this->actingAs($qa)->put(route('validation.qco-forms.update', $form->id), qfPayload(['fg_code' => 'FG-QF4']))->assertSessionHasNoErrors();

    expect(ValidationCase::query()->findOrFail($form->case_id)->product_id)->toBe($before);
});
