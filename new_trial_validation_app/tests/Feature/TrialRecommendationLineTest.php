<?php

use App\Models\Product;
use App\Models\Trial;
use App\Models\User;
use App\Models\ValidationTrialMeta;

/*
 * Piloting feedback #6: Recommendation Line lives on the trial report form
 * (side table vd_trial_meta), not in the Assessment.
 */

beforeEach(function () {
    seedTrialMasterOptions();
});

test('the recommendation line is saved, returned on edit, shown on the report and can be cleared', function () {
    $staff = User::factory()->create(['email' => 'owner@local.test']);

    $this->actingAs($staff)->post(route('trials.store'), validTrialPayload(makeTrialProduct()) + ['recommendation_line' => 'Line TB-01'])
        ->assertRedirect();
    $trial = Trial::firstOrFail();

    expect(ValidationTrialMeta::where('trial_id', $trial->id)->value('recommendation_line'))->toBe('Line TB-01');

    $this->actingAs($staff)->get(route('trials.edit', $trial))
        ->assertInertia(fn ($page) => $page->where('trial.recommendation_line', 'Line TB-01'));

    $this->actingAs($staff)->get(route('trials.report.show', $trial))
        ->assertInertia(fn ($page) => $page->where('trial.recommendation_line', 'Line TB-01'));

    $this->actingAs($staff)->put(route('trials.update', $trial), validTrialPayload(Product::firstOrFail()) + ['recommendation_line' => ''])
        ->assertRedirect();

    expect(ValidationTrialMeta::where('trial_id', $trial->id)->value('recommendation_line'))->toBeNull();
});

test('an update that does not send the field keeps the stored line', function () {
    $staff = User::factory()->create(['email' => 'owner@local.test']);
    $this->actingAs($staff)->post(route('trials.store'), validTrialPayload(makeTrialProduct()) + ['recommendation_line' => 'Line TB-01']);
    $trial = Trial::firstOrFail();

    $this->actingAs($staff)->put(route('trials.update', $trial), validTrialPayload(Product::firstOrFail()))->assertRedirect();

    expect(ValidationTrialMeta::where('trial_id', $trial->id)->value('recommendation_line'))->toBe('Line TB-01');
});
