<?php

use App\Models\Trial;
use App\Models\TrialReview;
use App\Models\User;
use App\Models\ValidationCase;
use App\Models\ValidationCaseLink;
use Illuminate\Support\Carbon;

/**
 * Piloting feedback #2: clicking a dashboard chart category lists the SKUs
 * behind it, scoped exactly like the chart's own count.
 */
function drillTrial(array $attributes = []): Trial
{
    $createdAt = $attributes['created_at'] ?? null;
    unset($attributes['created_at']);

    $trial = Trial::create(array_merge([
        'trial_code' => 'TRIAL-'.uniqid(),
        'product_name' => 'Sample Product',
        'finish_good_code' => 'FG-001',
        'product_type' => 'Tube',
        'progress_status' => 'Approved',
        'revision_no' => 0,
        'created_by' => 'owner@local.test',
    ], $attributes));

    if ($createdAt !== null) {
        Trial::query()->whereKey($trial->id)->update(['created_at' => $createdAt]);
    }

    return $trial;
}

function drillUrl(string $chart, string $value, array $extra = []): string
{
    return route('dashboard.drilldown', array_merge(['chart' => $chart, 'value' => $value], $extra));
}

test('packaging type drill-down groups the trials per SKU and matches the chart count', function () {
    $admin = User::factory()->create(['role' => 'Super Admin']);
    drillTrial(['finish_good_code' => 'FG-A', 'product_name' => 'Cream A', 'trial_code' => 'TRIAL-A-OLD', 'created_at' => '2026-11-01 08:00:00']);
    drillTrial(['finish_good_code' => 'FG-A', 'product_name' => 'Cream A', 'trial_code' => 'TRIAL-A-NEW', 'created_at' => '2026-11-05 08:00:00', 'progress_status' => 'In Review']);
    drillTrial(['finish_good_code' => 'FG-B', 'product_name' => 'Cream B']);
    drillTrial(['finish_good_code' => 'FG-C', 'product_type' => 'Cushion']);
    drillTrial(['finish_good_code' => 'FG-M', 'product_type' => 'Mixing']);

    $chartCount = collect(Trial::productTypeBreakdown($admin, 6, null))->firstWhere('label', 'Tube')['count'];

    $this->actingAs($admin)
        ->getJson(drillUrl('packaging_type', 'Tube'))
        ->assertOk()
        ->assertJsonPath('records', $chartCount)
        ->assertJsonPath('records', 3)
        ->assertJsonPath('skus', 2)
        ->assertJsonPath('rows.0.fg_code', 'FG-A')
        ->assertJsonPath('rows.0.count', 2)
        ->assertJsonPath('rows.0.latest.code', 'TRIAL-A-NEW')
        ->assertJsonPath('rows.0.latest.status', 'In Review');
});

test('the Other bucket lists every packaging type outside the chart top N, without Mixing', function () {
    $admin = User::factory()->create(['role' => 'Super Admin']);
    foreach (['Tube' => 4, 'Jar' => 3, 'Bottle' => 2, 'Sachet' => 1, 'Lip' => 1] as $type => $n) {
        foreach (range(1, $n) as $i) {
            drillTrial(['product_type' => $type, 'finish_good_code' => "FG-{$type}-{$i}"]);
        }
    }
    drillTrial(['product_type' => 'Mixing', 'finish_good_code' => 'FG-MIX']);

    $this->actingAs($admin)
        ->getJson(drillUrl('packaging_type_share', 'Lainnya'))
        ->assertOk()
        ->assertJsonPath('records', 2)
        ->assertJsonPath('rows', fn ($rows) => collect($rows)->pluck('packaging_type')->sort()->values()->all() === ['Lip', 'Sachet']);
});

test('status drill-down counts a rejected final decision as Rejected, like the summary card', function () {
    $admin = User::factory()->create(['role' => 'Super Admin']);
    drillTrial(['progress_status' => 'Rejected', 'finish_good_code' => 'FG-1']);
    drillTrial(['progress_status' => 'Approved', 'final_decision' => 'Rejected', 'finish_good_code' => 'FG-2']);
    drillTrial(['progress_status' => 'Approved', 'finish_good_code' => 'FG-3']);

    $this->actingAs($admin)
        ->getJson(drillUrl('status', 'Rejected'))
        ->assertOk()
        ->assertJsonPath('records', 2);
});

test('the drill-down follows the active dashboard period', function () {
    $admin = User::factory()->create(['role' => 'Super Admin']);
    drillTrial(['finish_good_code' => 'FG-IN', 'created_at' => '2026-11-10 09:00:00']);
    drillTrial(['finish_good_code' => 'FG-OUT', 'created_at' => '2026-10-10 09:00:00']);

    $this->actingAs($admin)
        ->getJson(drillUrl('packaging_type', 'Tube', ['period_from' => '2026-11-01', 'period_to' => '2026-11-30']))
        ->assertOk()
        ->assertJsonPath('records', 1)
        ->assertJsonPath('rows.0.fg_code', 'FG-IN');
});

test('the drill-down never shows trials the viewer may not see', function () {
    $staff = User::factory()->create(['role' => 'Staff', 'email' => 'me@local.test']);
    drillTrial(['progress_status' => 'Draft', 'created_by' => 'someone@local.test', 'finish_good_code' => 'FG-SECRET']);
    drillTrial(['progress_status' => 'Draft', 'created_by' => 'me@local.test', 'finish_good_code' => 'FG-MINE']);

    $this->actingAs($staff)
        ->getJson(drillUrl('status', 'Draft'))
        ->assertOk()
        ->assertJsonPath('records', 1)
        ->assertJsonPath('rows.0.fg_code', 'FG-MINE');
});

test('pending review drill-down lists only trials pending in the current round for that department', function () {
    $admin = User::factory()->create(['role' => 'Super Admin']);
    $current = drillTrial(['progress_status' => 'In Review', 'finish_good_code' => 'FG-NOW']);
    $stale = drillTrial(['progress_status' => 'In Review', 'revision_no' => 1, 'finish_good_code' => 'FG-OLD']);
    $done = drillTrial(['progress_status' => 'In Review', 'finish_good_code' => 'FG-DONE']);
    TrialReview::create(['trial_id' => $current->id, 'department' => 'QAC', 'review_round' => 1, 'status' => 'Pending']);
    TrialReview::create(['trial_id' => $stale->id, 'department' => 'QAC', 'review_round' => 1, 'status' => 'Pending']);
    TrialReview::create(['trial_id' => $done->id, 'department' => 'QAC', 'review_round' => 1, 'status' => 'Reviewed']);

    $this->actingAs($admin)
        ->getJson(drillUrl('department_pending', 'QAC'))
        ->assertOk()
        ->assertJsonPath('records', 1)
        ->assertJsonPath('rows.0.fg_code', 'FG-NOW');
});

test('NPD status drill-down lists the Case trials and groups placeholder FG codes by SKU name', function () {
    $admin = User::factory()->create(['role' => 'Super Admin']);
    $case = ValidationCase::create([
        'case_no' => 'VAL-NPD-2611-001', 'case_type' => 'NPD', 'period' => '2611', 'seq' => 1,
        'product_name' => 'x', 'source' => 'manual',
    ]);
    foreach (['Serum One', 'Serum Two'] as $name) {
        $trial = drillTrial(['finish_good_code' => 'N/A', 'product_name' => $name, 'progress_status' => 'Approved']);
        ValidationCaseLink::create(['case_id' => $case->id, 'kind' => 'trial', 'ref_id' => $trial->id, 'ref_key' => (string) $trial->id]);
    }
    drillTrial(['progress_status' => 'Approved', 'finish_good_code' => 'FG-NOT-NPD']);

    $this->actingAs($admin)
        ->getJson(drillUrl('npd_status', 'done'))
        ->assertOk()
        ->assertJsonPath('records', 2)
        ->assertJsonPath('skus', 2)
        ->assertJsonPath('rows.0.fg_code', null);
});

test('mixing status drill-down includes older Mixing trials', function () {
    $admin = User::factory()->create(['role' => 'Super Admin']);
    drillTrial(['product_type' => 'Mixing', 'progress_status' => 'Approved', 'finish_good_code' => 'FG-MIX']);
    drillTrial(['product_type' => 'Tube', 'progress_status' => 'Approved']);

    $this->actingAs($admin)
        ->getJson(drillUrl('mixing_status', 'done'))
        ->assertOk()
        ->assertJsonPath('records', 1)
        ->assertJsonPath('rows.0.fg_code', 'FG-MIX');
});

test('an unknown chart or value is a 404 and guests are sent to login', function () {
    $admin = User::factory()->create(['role' => 'Super Admin']);

    $this->actingAs($admin)->getJson(drillUrl('nope', 'Tube'))->assertNotFound();
    $this->actingAs($admin)->getJson(drillUrl('status', 'Whatever'))->assertNotFound();
    $this->actingAs($admin)->getJson(drillUrl('npd_status', 'bogus'))->assertNotFound();
    $this->actingAs($admin)->getJson(route('dashboard.drilldown', ['chart' => 'status']))->assertNotFound();

    auth()->logout();
    $this->get(drillUrl('status', 'Draft'))->assertRedirect(route('login'));
});

test('the dashboard tells the page whether the risk card may drill into Assessments', function () {
    Carbon::setTestNow('2026-12-07 10:00:00');
    $admin = User::factory()->create(['role' => 'Super Admin']);

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('canDrillAssessments', true));
});
