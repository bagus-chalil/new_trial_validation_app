<?php

use App\Models\Trial;
use App\Models\User;
use App\Models\ValidationAssessment;
use App\Models\ValidationCase;
use App\Models\ValidationCaseLink;
use App\Models\ValidationPlan;
use App\Models\ValidationTrialDate;
use App\Models\ValidationTrialMeta;
use App\Services\Validation\TrialTimeline;

/*
 * Piloting feedback #15: the Timeline block of the Report Summary (Sales Date,
 * Trial Request Date = Assessment Receive Date, actual PM / Bulk / Trial dates,
 * category, result, plan / remarks), shared by the page, the PDF and the Excel.
 */

beforeEach(function () {
    seedTrialMasterOptions();
});

function timelineTrial(): Trial
{
    $staff = User::factory()->create(['email' => 'owner@local.test']);
    test()->actingAs($staff)->post(route('trials.store'), validTrialPayload(makeTrialProduct()))->assertRedirect();

    return Trial::firstOrFail();
}

test('the timeline prefers the full sales date over the month', function () {
    $trial = timelineTrial();
    $case = ValidationCase::findOrFail(ValidationCaseLink::where('kind', 'trial')->where('ref_key', (string) $trial->id)->value('case_id'));
    ValidationAssessment::create([
        'case_id' => $case->id, 'product_name' => 'x', 'receive_date' => '2026-12-01', 'sales_month' => '2027-02', 'sales_date' => '2027-02-18',
    ]);

    expect(TrialTimeline::for($trial)['sales_date'])->toBe('2027-02-18');
});

test('the timeline reads the assessment, the trial meta, the dated runs and the plan', function () {
    $trial = timelineTrial();
    // Saving a trial already opens its Case and links it.
    $case = ValidationCase::findOrFail(ValidationCaseLink::where('kind', 'trial')->where('ref_key', (string) $trial->id)->value('case_id'));
    ValidationAssessment::create([
        'case_id' => $case->id, 'product_name' => 'x', 'receive_date' => '2026-12-01', 'sales_month' => '2027-02',
    ]);
    ValidationTrialMeta::create(['trial_id' => $trial->id, 'pm_ready_date' => '2026-12-03', 'bulk_ready_date' => '2026-12-04']);
    ValidationTrialDate::create(['trial_id' => $trial->id, 'seq' => 1, 'scope' => 'Filling', 'trial_date' => '2026-12-08', 'note' => 'ok']);
    ValidationPlan::create([
        'case_id' => $case->id, 'product_name' => 'x', 'week_start' => '2026-12-07', 'status' => 'Requested', 'requested_by_name' => 'pie',
    ]);

    $tl = TrialTimeline::for($trial);

    expect($tl['sales_date'])->toBe('2027-02')
        ->and($tl['trial_request_date'])->toBe('2026-12-01')
        ->and($tl['actual_pm_date'])->toBe('2026-12-03')
        ->and($tl['actual_bulk_date'])->toBe('2026-12-04')
        ->and($tl['runs'])->toHaveCount(1)
        ->and($tl['runs'][0]['trial_date'])->toBe('2026-12-08')
        ->and($tl['plan_week'])->toBe('2026-12-07')
        ->and($tl['remarks'])->toBe('Trial 1: ok')
        ->and($tl['result'])->toBe('Pending');
});

test('a trial without a case still gets an empty timeline, and bulk N/A is reported', function () {
    $trial = timelineTrial();
    ValidationTrialMeta::create(['trial_id' => $trial->id, 'bulk_ready_na' => true]);

    $tl = TrialTimeline::for($trial);

    expect($tl['sales_date'])->toBeNull()
        ->and($tl['trial_request_date'])->toBeNull()
        ->and($tl['actual_bulk_na'])->toBeTrue()
        ->and($tl['actual_bulk_date'])->toBeNull()
        ->and($tl['runs'])->toBe([]);
});

test('the timeline reaches the report page, the PDF and the Excel export', function () {
    $trial = timelineTrial();
    $owner = User::where('email', 'owner@local.test')->firstOrFail();

    $this->actingAs($owner)->get(route('trials.report.show', $trial))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('timeline.result')->where('timeline.runs', []));
    $this->actingAs($owner)->get(route('trials.report.pdf', $trial))->assertOk();
    $this->actingAs($owner)->get(route('trials.report.excel', $trial))->assertOk();
});
