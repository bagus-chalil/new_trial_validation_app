<?php

use App\Models\Product;
use App\Models\Trial;
use App\Models\User;
use App\Models\ValidationTrialDate;

/*
 * Piloting feedback #10: one trial, several dated validation runs
 * (Trial 1 Filling, Trial 2 Sealing, ...), each with its own PM date.
 */

beforeEach(function () {
    seedTrialMasterOptions();
});

function runsPayload(array $runs): array
{
    $payload = validTrialPayload(makeTrialProduct());
    unset($payload['validation_date']);

    return $payload + ['validation_dates' => $runs];
}

test('runs are saved in order and the header date follows the first one', function () {
    $staff = User::factory()->create(['email' => 'owner@local.test']);

    $this->actingAs($staff)->post(route('trials.store'), runsPayload([
        ['scope' => 'Filling', 'trial_date' => '2026-12-10', 'pm_date' => '2026-12-08', 'note' => 'first'],
        ['scope' => 'Sealing', 'trial_date' => '2026-12-17', 'pm_date' => null, 'note' => null],
    ]))->assertRedirect();

    $trial = Trial::firstOrFail();
    $rows = ValidationTrialDate::where('trial_id', $trial->id)->orderBy('seq')->get();

    expect($trial->validation_date->toDateString())->toBe('2026-12-10')
        ->and($rows)->toHaveCount(2)
        ->and($rows[0]->scope)->toBe('Filling')
        ->and($rows[0]->pm_date->toDateString())->toBe('2026-12-08')
        ->and($rows[1]->seq)->toBe(2)
        ->and($rows[1]->scope)->toBe('Sealing')
        ->and($rows[1]->pm_date)->toBeNull();
});

test('editing replaces the runs and the edit page returns them', function () {
    $staff = User::factory()->create(['email' => 'owner@local.test']);
    $this->actingAs($staff)->post(route('trials.store'), runsPayload([
        ['scope' => 'Filling', 'trial_date' => '2026-12-10'],
        ['scope' => 'Sealing', 'trial_date' => '2026-12-17'],
    ]));
    $trial = Trial::firstOrFail();

    $update = validTrialPayload(Product::firstOrFail());
    unset($update['validation_date']);
    $this->actingAs($staff)->put(route('trials.update', $trial), $update + ['validation_dates' => [
        ['scope' => 'Packing', 'trial_date' => '2026-12-12'],
    ]])->assertRedirect();

    expect(ValidationTrialDate::where('trial_id', $trial->id)->pluck('scope')->all())->toBe(['Packing'])
        ->and($trial->fresh()->validation_date->toDateString())->toBe('2026-12-12');

    $this->actingAs($staff)->get(route('trials.edit', $trial))
        ->assertInertia(fn ($page) => $page
            ->has('trial.validation_dates', 1)
            ->where('trial.validation_dates.0.scope', 'Packing')
            ->where('trial.validation_dates.0.trial_date', '2026-12-12'));
});

test('a run without a date is rejected and the single date form still works', function () {
    $staff = User::factory()->create(['email' => 'owner@local.test']);

    $this->actingAs($staff)->post(route('trials.store'), runsPayload([
        ['scope' => 'Filling', 'trial_date' => ''],
    ]))->assertSessionHasErrors();
    expect(Trial::count())->toBe(0);

    // Legacy-style post with only validation_date keeps working and adds no runs.
    $this->actingAs($staff)->post(route('trials.store'), validTrialPayload(makeTrialProduct(['product_name' => 'Second'])))->assertRedirect();
    expect(Trial::count())->toBe(1)->and(ValidationTrialDate::count())->toBe(0);
});
