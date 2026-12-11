<?php

use App\Models\ValidationCase;
use App\Services\Validation\CaseNumbering;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Product Journey phase 1: formal number PJ-{type}-{YYMM}-{seq},
 * the 6-stage pipeline on the Journey page and the "start a new Journey" entry.
 * Reuses the Assessment helpers from ValidationAssessmentTest.
 */

it('issues the formal number from type, month and sequence only', function () {
    $assessment = vaAssessment();

    expect($assessment->case->journey_no)->toBe('PJ-NPD-2611-001')
        ->and($assessment->case->case_no)->toBe('VAL-NPD-2611-001');
});

it('does not depend on the customer, which is optional', function () {
    $assessment = vaAssessment(null, ['client' => '']);

    expect($assessment->case->journey_no)->toBe('PJ-NPD-2611-001');
});

it('keeps the number unique per type and month', function () {
    $first = vaAssessment();
    $second = vaAssessment();

    expect($second->case->journey_no)->not->toBe($first->case->journey_no)
        ->and($second->case->seq)->toBe($first->case->seq + 1);
});

it('shows the journey number and six stages on the Journey page', function () {
    $assessment = vaAssessment();

    $this->actingAs(vaUser('PIE'))
        ->get(route('journey.show', $assessment->case_id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('case.journey_no', $assessment->case->journey_no)
            ->has('stages', 6)
            ->where('stages.0.key', 'confirmation')
            ->where('stages.1.status', 'active')
            ->where('stages.2.status', 'todo'));
});

it('finds a Case by its journey number', function () {
    $assessment = vaAssessment();

    $this->actingAs(vaUser('PIE'))
        ->get(route('journey.index', ['q' => 'PJ-NPD-2611']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('cases.total', 1)
            ->where('cases.data.0.journey_no', $assessment->case->journey_no));
});

it('opens the Assessment dialog straight from "start a new Journey"', function () {
    vaOptions();

    $this->actingAs(vaUser('PIE'))
        ->get(route('validation.assessments.index', ['new' => 1]))
        ->assertInertia(fn (Assert $page) => $page->where('startNew', true));

    $this->actingAs(vaUser('PIE'))
        ->get(route('journey.index'))
        ->assertInertia(fn (Assert $page) => $page->where('canStart', true));
});

it('backfills older Cases without touching case_no and is idempotent', function () {
    $case = app(CaseNumbering::class)->create('NPD', '2610', null, 'Old product', 'backfill');
    ValidationCase::query()->whereKey($case->id)->update(['journey_no' => null]);

    $this->artisan('validation:backfill-journey-numbers')->assertSuccessful();
    expect($case->fresh()->journey_no)->toBeNull();

    $this->artisan('validation:backfill-journey-numbers', ['--apply' => true])->assertSuccessful();
    $fresh = $case->fresh();
    expect($fresh->journey_no)->toBe('PJ-NPD-2610-'.str_pad((string) $fresh->seq, 3, '0', STR_PAD_LEFT))
        ->and($fresh->case_no)->toBe($case->case_no);

    $this->artisan('validation:backfill-journey-numbers', ['--apply' => true])
        ->expectsOutputToContain('Updated 0 Case(s).')
        ->assertSuccessful();
});

it('only offers NPD and Improvement when starting a Journey, never Mixing', function () {
    vaOptions();
    $pie = vaUser('PIE');

    $this->actingAs($pie)
        ->get(route('validation.assessments.index'))
        ->assertInertia(fn (Assert $page) => $page->where('caseTypes', ['NPD', 'IMP']));

    $this->actingAs($pie)
        ->post(route('validation.assessments.store'), vaPayload(['case_type' => 'MIX']))
        ->assertSessionHasErrors('case_type');
});
