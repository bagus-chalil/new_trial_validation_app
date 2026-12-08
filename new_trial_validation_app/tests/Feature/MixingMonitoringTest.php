<?php

use App\Models\Mixing;
use App\Models\User;

/*
 * Piloting feedback #16 (Fase E): 1st batch mixing follow-up by RNI.
 */

function mmMixing(array $attrs = []): Mixing
{
    static $n = 0;
    $n++;

    return Mixing::create($attrs + [
        'mixing_code' => 'MIX-TEST-'.$n,
        'product_name' => 'Base Cream '.$n,
        'mixing_type' => 'first_batch',
        'batch_no' => 'B'.$n,
        'mixing_date' => '2026-03-10',
        'progress_status' => 'Approved',
        'created_by' => 'someone@local.test',
    ]);
}

function mmRni(): User
{
    return User::factory()->role('Staff', 'RNI')->create();
}

test('RNI records the follow-up of a 1st batch', function () {
    $m = mmMixing();

    $this->actingAs(mmRni())
        ->put("/mixings/{$m->id}/monitoring", [
            'first_batch_result' => 'Pass',
            'br_change' => 'Change',
            'br_action_status' => 'Done',
        ])->assertRedirect();

    $m->refresh();
    expect($m->first_batch_result)->toBe('Pass')
        ->and($m->br_change)->toBe('Change')
        ->and($m->br_action_status)->toBe('Done')
        ->and($m->br_action_done_date)->not->toBeNull()
        ->and($m->first_batch_updated_by)->not->toBeNull();
});

test('No change clears the batch record action', function () {
    $m = mmMixing(['br_change' => 'Change', 'br_action_status' => 'On progress']);

    $this->actingAs(mmRni())
        ->put("/mixings/{$m->id}/monitoring", [
            'first_batch_result' => 'Fail',
            'br_change' => 'No change',
            'br_action_status' => 'Done',
        ])->assertRedirect();

    expect($m->fresh()->br_action_status)->toBeNull()
        ->and($m->fresh()->br_action_done_date)->toBeNull();
});

test('other departments cannot update and invalid values are rejected', function () {
    $m = mmMixing();
    $prod = User::factory()->role('Staff', 'PROD')->create();

    $this->actingAs($prod)->put("/mixings/{$m->id}/monitoring", ['first_batch_result' => 'Pass'])->assertForbidden();

    $this->actingAs(mmRni())
        ->put("/mixings/{$m->id}/monitoring", ['first_batch_result' => 'Maybe'])
        ->assertSessionHasErrors('first_batch_result');
});

test('PIE can record the follow-up too', function () {
    $m = mmMixing();
    $pie = User::factory()->role('Staff', 'PIE')->create();

    $this->actingAs($pie)->put("/mixings/{$m->id}/monitoring", ['first_batch_result' => 'Pass'])->assertRedirect();

    expect($m->fresh()->first_batch_result)->toBe('Pass');
    $this->actingAs($pie)->get('/mixings/monitoring')->assertInertia(fn ($page) => $page->where('canUpdate', true));
});

test('a Draft mixing cannot be followed up', function () {
    $m = mmMixing(['progress_status' => 'Draft']);

    $this->actingAs(mmRni())->put("/mixings/{$m->id}/monitoring", ['first_batch_result' => 'Pass'])->assertForbidden();
});

test('monitoring page lists 1st batches of the year with weekly and yearly counts', function () {
    mmMixing(['first_batch_result' => 'Pass', 'br_change' => 'Change', 'br_action_status' => 'Done']);
    mmMixing(['first_batch_result' => 'Fail', 'br_change' => 'Change', 'br_action_status' => 'On progress']);
    mmMixing(['mixing_type' => 'pilot']);
    mmMixing(['progress_status' => 'Draft']);

    $this->actingAs(mmRni())
        ->get('/mixings/monitoring?year=2026')
        ->assertInertia(fn ($page) => $page
            ->component('mixing/monitoring')
            ->where('canUpdate', true)
            ->has('rows', 2)
            ->where('weekly.0.executed', 2)
            ->where('weekly.0.pass', 1)
            ->where('weekly.0.fail', 1)
            ->where('yearly.0.percent_done', 50));
});

test('the monitoring page renders when 1st batch rows exist', function () {
    mmMixing(['mixing_date' => '2026-03-10']);
    mmMixing(['mixing_date' => '2025-07-01']);

    $this->actingAs(mmRni())
        ->get('/mixings/monitoring?year=2026')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('year', 2026)
            ->where('years', fn ($years) => collect($years)->contains(2025) && collect($years)->contains(2026))
            ->has('rows', 1));
});

test('the monitoring page renders when there are no dated 1st batch rows at all', function () {
    // Regression: an empty Eloquent collection stays Eloquent after map(), so
    // pushing the current year and calling unique() crashed with a 500.
    $this->actingAs(mmRni())
        ->get('/mixings/monitoring')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('years', [Carbon\Carbon::now()->year])
            ->has('rows', 0));
});
