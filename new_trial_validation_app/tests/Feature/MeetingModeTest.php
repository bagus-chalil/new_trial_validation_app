<?php

use App\Models\RiskAssessment;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Product Journey phase 3: Meeting Mode (Meeting by Exception). Reuses the
 * helpers from ValidationAssessmentTest and RiskAssessmentTest.
 */

it('lists only the Journeys that need discussion on the meeting screen', function () {
    $high = vaAssessment()->case;
    raCloseAll($this, $high, ['pie' => ['risk' => 'High']]);

    $direct = vaAssessment()->case;
    raCloseAll($this, $direct);

    $waiting = vaAssessment()->case;

    $this->actingAs(vaUser('PIE'))->get(route('validation.meeting.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('validation/meeting/index')
            ->has('meeting', 1)
            ->where('meeting.0.case_id', $high->id)
            ->where('meeting.0.reasons', ['high', 'differ'])
            ->has('direct', 1)
            ->where('direct.0.case_id', $direct->id)
            ->has('waitingCt', 1)
            ->where('waitingCt.0.case_id', $waiting->id)
            ->where('canConfirm', true));
});

it('lets PIE adjust a recommendation and confirm via meeting', function () {
    $case = vaAssessment()->case;
    raCloseAll($this, $case, ['rni_ct' => ['ct_conclusion' => 'NOT COMPATIBLE']]);

    $pie = vaUser('PIE');
    $this->actingAs($pie)->put(route('journey.risk.adjust', [$case->id, 'prni']), ['trial_recommendation' => 'Trial 1 batch pilot'])
        ->assertSessionHasNoErrors();

    $this->actingAs($pie)->get(route('validation.meeting.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('meeting.0.reasons', ['not_compatible'])
            ->where('meeting.0.cards.0.trial_recommendation', 'Trial 1 batch pilot'));

    $this->actingAs($pie)->post(route('journey.risk.confirm', $case->id), [
        'final_risk' => 'Medium',
        'final_trial_scope' => 'PRNI: Trial 1 batch pilot',
        'via_meeting' => 1,
    ])->assertSessionHasNoErrors();

    $ra = RiskAssessment::where('case_id', $case->id)->first();
    expect($ra->confirmed_via)->toBe('meeting')->and($ra->final_risk)->toBe('Medium');

    $this->actingAs($pie)->get(route('validation.meeting.index'))
        ->assertInertia(fn (Assert $page) => $page->has('meeting', 0));
});

it('only lets PIE adjust recommendations and never an empty one', function () {
    $case = vaAssessment()->case;
    raCloseAll($this, $case);

    $this->actingAs(vaUser('PRNI'))->put(route('journey.risk.adjust', [$case->id, 'prni']), ['trial_recommendation' => 'x'])->assertForbidden();
    $this->actingAs(vaUser('PIE'))->put(route('journey.risk.adjust', [$case->id, 'prni']), ['trial_recommendation' => ''])
        ->assertSessionHasErrors('trial_recommendation');
});

it('marks what is waiting for me per card and in the stage ribbon', function () {
    $case = vaAssessment()->case;
    raClose($this, $case, 'prni', vaUser('PRNI'));

    $this->actingAs(vaUser('PRNI'))->get(route('journey.show', $case->id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('riskAssessment.waiting_me', [])
            ->where('stages.0.waiting_me', false));

    $this->actingAs(vaUser('RNI'))->get(route('journey.show', $case->id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('riskAssessment.waiting_me', ['rni_formulator', 'rni_ct'])
            ->where('riskAssessment.cards.2.waiting_me', true)
            ->where('riskAssessment.cards.0.waiting_me', false)
            ->where('stages.0.waiting_me', true));
});

it('asks PIE to confirm once every card is closed and shows it in My Work', function () {
    $case = vaAssessment()->case;
    raCloseAll($this, $case);

    $this->actingAs(vaUser('PIE'))->get(route('journey.show', $case->id))
        ->assertInertia(fn (Assert $page) => $page->where('riskAssessment.waiting_me', ['confirm']));

    $this->actingAs(vaUser('PIE'))->get(route('my-work'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('pending.todo', function ($todo) use ($case) {
                $risk = collect($todo)->where('doc', 'risk')->values();

                return $risk->count() === 1
                    && $risk[0]['action'] === 'confirm'
                    && $risk[0]['journey_url'] === route('journey.show', $case->id);
            }));
});
