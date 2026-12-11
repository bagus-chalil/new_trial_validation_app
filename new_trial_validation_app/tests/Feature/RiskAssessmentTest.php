<?php

use App\Actions\Validation\RiskAssessmentWorkflow;
use App\Models\Notification;
use App\Models\RiskAssessment;
use App\Models\User;
use App\Models\ValidationPlan;
use App\Services\Work\PendingActions;
use Illuminate\Support\Arr;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Product Journey phase 2: Risk Assessment (QCO Light). Reuses the Assessment
 * helpers from ValidationAssessmentTest.
 */

function raClose($test, $case, string $dept, $user, array $extra = []): void
{
    $base = ['close' => '1', 'risk' => 'Low', 'trial_recommendation' => 'Tidak perlu trial'];
    $per = match ($dept) {
        'prni', 'rni_formulator' => ['same_as_existing' => '1', 'existing_sku' => 'SKU LAMA'],
        'rni_ct' => ['ct_conclusion' => 'COMPATIBLE'],
        'pie' => ['tooling_result' => 'NO NEED INVEST'],
    };
    $test->actingAs($user)->put(route('journey.risk.save', [$case->id, $dept]), array_merge($base, $per, $extra))->assertSessionHasNoErrors();
}

function raCloseAll($test, $case, array $override = []): void
{
    raClose($test, $case, 'prni', vaUser('PRNI'), $override['prni'] ?? []);
    raClose($test, $case, 'rni_formulator', vaUser('RNI'), $override['rni_formulator'] ?? []);
    raClose($test, $case, 'rni_ct', vaUser('RNI'), $override['rni_ct'] ?? []);
    raClose($test, $case, 'pie', vaUser('PIE'), $override['pie'] ?? []);
}

it('starts a Risk Assessment automatically for a new Assessment and keeps stage 1 active', function () {
    $assessment = vaAssessment();

    expect(RiskAssessment::where('case_id', $assessment->case_id)->exists())->toBeTrue();

    $this->actingAs(vaUser('PIE'))->get(route('journey.show', $assessment->case_id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('riskAssessment.exists', true)
            ->where('riskAssessment.agenda', 'waiting_ct')
            ->where('stages.0.status', 'active'));

    expect(Notification::where('type', 'risk_assessment')->count())->toBeGreaterThan(0);
});

it('lets only the matching department fill its own card', function () {
    $case = vaAssessment()->case;

    $this->actingAs(vaUser('PRNI'))->put(route('journey.risk.save', [$case->id, 'rni_ct']), ['risk' => 'Low'])->assertForbidden();
    $this->actingAs(vaUser('RNI'))->put(route('journey.risk.save', [$case->id, 'rni_ct']), ['risk' => 'Low'])->assertSessionHasNoErrors();
});

it('refuses to close a card without its required fields', function () {
    $case = vaAssessment()->case;

    $this->actingAs(vaUser('RNI'))
        ->put(route('journey.risk.save', [$case->id, 'rni_ct']), ['close' => '1', 'risk' => 'Low', 'trial_recommendation' => 'x'])
        ->assertSessionHasErrors('ct_conclusion');
});

it('says a Journey can be confirmed directly when all four agree on Low', function () {
    $case = vaAssessment()->case;
    raCloseAll($this, $case);

    $this->actingAs(vaUser('PIE'))->get(route('journey.show', $case->id))
        ->assertInertia(fn (Assert $page) => $page->where('riskAssessment.agenda', 'direct'));

    $this->actingAs(vaUser('PIE'))->post(route('journey.risk.confirm', $case->id), [])->assertSessionHasNoErrors();

    $ra = RiskAssessment::where('case_id', $case->id)->first();
    expect($ra->status)->toBe('final')->and($ra->final_risk)->toBe('Low')->and($ra->confirmed_via)->toBe('direct');

    $this->actingAs(vaUser('PIE'))->get(route('journey.show', $case->id))
        ->assertInertia(fn (Assert $page) => $page->where('stages.0.status', 'action'));
});

it('puts High risk or a not compatible CT on the meeting agenda and needs a scope', function () {
    $case = vaAssessment()->case;
    raCloseAll($this, $case, ['rni_ct' => ['ct_conclusion' => 'NOT COMPATIBLE', 'risk' => 'High']]);

    $this->actingAs(vaUser('PIE'))->get(route('journey.show', $case->id))
        ->assertInertia(fn (Assert $page) => $page->where('riskAssessment.agenda', 'meeting')->where('riskAssessment.suggested_risk', 'High'));

    $this->actingAs(vaUser('PIE'))->post(route('journey.risk.confirm', $case->id), ['via_meeting' => '1'])
        ->assertSessionHasErrors('final_trial_scope');

    $this->actingAs(vaUser('PIE'))->post(route('journey.risk.confirm', $case->id), ['via_meeting' => '1', 'final_trial_scope' => '2x trial di Line A'])
        ->assertSessionHasNoErrors();
    expect(RiskAssessment::where('case_id', $case->id)->first()->confirmed_via)->toBe('meeting');
});

it('only PIE confirms and only after every department closed', function () {
    $case = vaAssessment()->case;

    $this->actingAs(vaUser('PIE'))->post(route('journey.risk.confirm', $case->id), [])->assertSessionHasErrors('risk');
    $this->actingAs(vaUser('RNI'))->post(route('journey.risk.confirm', $case->id), [])->assertForbidden();
});

it('blocks edits after final until it is reopened', function () {
    $case = vaAssessment()->case;
    raCloseAll($this, $case);
    $this->actingAs(vaUser('PIE'))->post(route('journey.risk.confirm', $case->id), []);

    $this->actingAs(vaUser('RNI'))->put(route('journey.risk.save', [$case->id, 'rni_ct']), ['risk' => 'High'])->assertSessionHasErrors('dept');

    $this->actingAs(vaUser('PIE'))->post(route('journey.risk.reopen', $case->id));
    expect(RiskAssessment::where('case_id', $case->id)->first()->status)->toBe('open');
});

it('uses the confirmed trial scope as the draft note of a Validation Plan', function () {
    $case = vaAssessment()->case;
    raCloseAll($this, $case, ['pie' => ['risk' => 'Medium']]);
    $this->actingAs(vaUser('PIE'))->post(route('journey.risk.confirm', $case->id), ['final_trial_scope' => '3 trial Fillpack']);

    expect(RiskAssessmentWorkflow::scopeDraft($case))->toBe('3 trial Fillpack');

    $this->actingAs(vaUser('PIE'))->post(route('validation.plans.store'), ['case_id' => $case->id, 'week' => '2026-11-16'])
        ->assertSessionHasNoErrors();
    expect(ValidationPlan::where('case_id', $case->id)->first()->notes)->toBe('3 trial Fillpack');
});

it('keeps old Cases without a Risk Assessment as done and lets PIE start one', function () {
    $case = vaAssessment()->case;
    RiskAssessment::where('case_id', $case->id)->delete();

    $this->actingAs(vaUser('PIE'))->get(route('journey.show', $case->id))
        ->assertInertia(fn (Assert $page) => $page->where('riskAssessment.exists', false)->where('stages.0.status', 'action'));

    $this->actingAs(vaUser('PIE'))->post(route('journey.risk.start', $case->id))->assertSessionHasNoErrors();
    expect(RiskAssessment::where('case_id', $case->id)->exists())->toBeTrue();
});

it('has the same risk language keys in id, en and ko', function () {
    $keys = fn ($l) => array_keys(Arr::dot(require base_path("lang/{$l}/risk.php")));

    expect($keys('en'))->toBe($keys('id'))->and($keys('ko'))->toBe($keys('id'));
});

/*
 * Product Journey phase 4: changes recorded after final.
 */

function raFinal($test): object
{
    $case = vaAssessment()->case;
    raCloseAll($test, $case);
    $test->actingAs(vaUser('PIE'))->post(route('journey.risk.confirm', $case->id), [])->assertSessionHasNoErrors();

    return $case;
}

it('sends the formula card and CT back for review when a formula change is recorded after final', function () {
    $case = raFinal($this);

    $this->actingAs(vaUser('RNI'))
        ->post(route('journey.risk.change', $case->id), ['change_type' => 'formula', 'note' => 'Viscosity naik'])
        ->assertSessionHasNoErrors();

    $ra = RiskAssessment::where('case_id', $case->id)->first();
    expect($ra->status)->toBe('open')->and($ra->confirmed_at)->toBeNull();

    $closed = $ra->depts()->whereNotNull('closed_at')->pluck('dept')->all();
    expect($closed)->toEqualCanonicalizing(['prni', 'pie']);
    expect(Notification::where('title', 'Risk Assessment Needs Review')->count())->toBeGreaterThan(0);

    $this->actingAs(vaUser('PIE'))->get(route('journey.show', $case->id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('riskAssessment.agenda', 'waiting_ct')
            ->where('riskAssessment.changes.0.type', 'formula')
            ->where('riskAssessment.changes.0.previous_final_risk', 'Low')
            ->where('riskAssessment.cards.1.needs_review', true)
            ->where('riskAssessment.cards.2.needs_review', true)
            ->where('riskAssessment.cards.0.needs_review', false));

    // Closing the cards again clears the "needs review" flag.
    raClose($this, $case, 'rni_formulator', vaUser('RNI'));
    raClose($this, $case, 'rni_ct', vaUser('RNI'));
    $this->actingAs(vaUser('PIE'))->get(route('journey.show', $case->id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('riskAssessment.agenda', 'direct')
            ->where('riskAssessment.cards.1.needs_review', false)
            ->where('riskAssessment.cards.2.needs_review', false));
});

it('sends only the PIE card back for a tooling change and PRNI and CT for a PM change', function () {
    $case = raFinal($this);

    $this->actingAs(vaUser('PIE'))->post(route('journey.risk.change', $case->id), ['change_type' => 'tooling', 'note' => 'Nozzle diganti'])->assertSessionHasNoErrors();
    $ra = RiskAssessment::where('case_id', $case->id)->first();
    expect($ra->depts()->whereNull('closed_at')->pluck('dept')->all())->toBe(['pie']);

    raClose($this, $case, 'pie', vaUser('PIE'));
    $this->actingAs(vaUser('PIE'))->post(route('journey.risk.confirm', $case->id), [])->assertSessionHasNoErrors();
    $this->actingAs(vaUser('PRNI'))->post(route('journey.risk.change', $case->id), ['change_type' => 'pm', 'note' => 'Cap baru'])->assertSessionHasNoErrors();
    expect($ra->depts()->whereNull('closed_at')->pluck('dept')->all())->toEqualCanonicalizing(['prni', 'rni_ct']);
});

it('only lets the owning department record a change type and only on a final assessment', function () {
    $case = vaAssessment()->case;

    $this->actingAs(vaUser('PIE'))->post(route('journey.risk.change', $case->id), ['change_type' => 'formula', 'note' => 'x'])
        ->assertSessionHasErrors('change_type');

    raCloseAll($this, $case);
    $this->actingAs(vaUser('PIE'))->post(route('journey.risk.confirm', $case->id), []);

    $this->actingAs(vaUser('PRNI'))->post(route('journey.risk.change', $case->id), ['change_type' => 'formula', 'note' => 'x'])->assertForbidden();
    $this->actingAs(vaUser('RNI'))->post(route('journey.risk.change', $case->id), ['change_type' => 'tooling', 'note' => 'x'])->assertForbidden();
    $this->actingAs(vaUser('RNI'))->post(route('journey.risk.change', $case->id), ['change_type' => 'formula', 'note' => ''])->assertSessionHasErrors('note');
});

it('keeps Risk Assessment cards out of the Admin inbox but lists them for the matching department', function () {
    vaAssessment();

    $admin = User::factory()->role('Admin')->create();
    $docs = fn ($u) => collect(PendingActions::for($u)['todo'])->where('doc', 'risk');

    expect($docs($admin))->toBeEmpty()
        ->and($docs(vaUser('PRNI'))->pluck('detail')->all())->toBe(['PRNI']);
});
