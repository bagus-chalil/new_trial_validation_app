<?php

use App\Models\Trial;
use App\Models\TrialReview;
use App\Models\User;
use App\Models\ValidationCase;
use App\Models\ValidationCaseLink;
use Illuminate\Support\Carbon;

function makeDashboardTrial(array $attributes = []): Trial
{
    return Trial::create(array_merge([
        'trial_code' => 'TRIAL-'.uniqid(),
        'product_name' => 'Sample Product',
        'finish_good_code' => 'FG-001',
        'product_type' => 'Tube',
        'progress_status' => 'Approved',
        'revision_no' => 0,
        'created_by' => 'owner@local.test',
    ], $attributes));
}

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('the dashboard summary counts match the visible trials', function () {
    $superAdmin = User::factory()->create(['role' => 'Super Admin']);
    makeDashboardTrial(['trial_code' => 'TRIAL-DRAFT', 'progress_status' => 'Draft']);
    makeDashboardTrial(['trial_code' => 'TRIAL-APPROVED-1', 'progress_status' => 'Approved']);
    makeDashboardTrial(['trial_code' => 'TRIAL-APPROVED-2', 'progress_status' => 'Approved']);
    makeDashboardTrial(['trial_code' => 'TRIAL-REJECTED', 'progress_status' => 'Rejected']);

    $response = $this->actingAs($superAdmin)->get(route('dashboard'));

    $response->assertInertia(fn ($page) => $page
        ->where('summary.total', 4)
        ->where('summary.total_mixing', 0)
        ->where('summary.total_filling', 4)
        ->where('summary.draft', 1)
        ->where('summary.approved', 2)
        ->where('summary.rejected', 1));
});

test('the total trials summary splits by product type into mixing and filling', function () {
    $superAdmin = User::factory()->create(['role' => 'Super Admin']);
    makeDashboardTrial(['trial_code' => 'TRIAL-MIXING-1', 'product_type' => 'Mixing']);
    makeDashboardTrial(['trial_code' => 'TRIAL-MIXING-2', 'product_type' => 'Mixing']);
    makeDashboardTrial(['trial_code' => 'TRIAL-TUBE', 'product_type' => 'Tube']);
    makeDashboardTrial(['trial_code' => 'TRIAL-BOTTLE', 'product_type' => 'Bottle + Screw Cap']);

    $response = $this->actingAs($superAdmin)->get(route('dashboard'));

    $response->assertInertia(fn ($page) => $page
        ->where('summary.total', 4)
        ->where('summary.total_mixing', 2)
        ->where('summary.total_filling', 2));
});

test('the q filter searches trial code and product name', function () {
    $superAdmin = User::factory()->create(['role' => 'Super Admin']);
    makeDashboardTrial(['trial_code' => 'TRIAL-MATCH', 'product_name' => 'Other Product']);
    makeDashboardTrial(['trial_code' => 'TRIAL-OTHER', 'product_name' => 'Different Product']);

    $response = $this->actingAs($superAdmin)->get(route('dashboard', ['q' => 'MATCH']));

    $response->assertInertia(fn ($page) => $page
        ->where('trials.data', fn ($data) => collect($data)->pluck('trial_code')->contains('TRIAL-MATCH')
            && ! collect($data)->pluck('trial_code')->contains('TRIAL-OTHER')));
});

test('the status filter narrows the trial list', function () {
    $superAdmin = User::factory()->create(['role' => 'Super Admin']);
    makeDashboardTrial(['trial_code' => 'TRIAL-DRAFT-1', 'progress_status' => 'Draft']);
    makeDashboardTrial(['trial_code' => 'TRIAL-APPROVED-1', 'progress_status' => 'Approved']);

    $response = $this->actingAs($superAdmin)->get(route('dashboard', ['status' => 'Draft']));

    $response->assertInertia(fn ($page) => $page
        ->where('trials.data', fn ($data) => collect($data)->pluck('trial_code')->contains('TRIAL-DRAFT-1')
            && ! collect($data)->pluck('trial_code')->contains('TRIAL-APPROVED-1')));
});

test('a non-super-admin does not see another user\'s draft trial', function () {
    $staff = User::factory()->create(['role' => 'Staff', 'email' => 'staff@local.test']);
    makeDashboardTrial(['trial_code' => 'TRIAL-SOMEONE-ELSE-DRAFT', 'progress_status' => 'Draft', 'created_by' => 'other@local.test']);
    makeDashboardTrial(['trial_code' => 'TRIAL-OWN-DRAFT', 'progress_status' => 'Draft', 'created_by' => 'staff@local.test']);

    $response = $this->actingAs($staff)->get(route('dashboard'));

    $response->assertInertia(fn ($page) => $page
        ->where('trials.data', fn ($data) => collect($data)->pluck('trial_code')->contains('TRIAL-OWN-DRAFT')
            && ! collect($data)->pluck('trial_code')->contains('TRIAL-SOMEONE-ELSE-DRAFT')));
});

test('myWork splits the current user\'s own trials into draft/needs-revision/in-progress buckets', function () {
    $staff = User::factory()->create(['email' => 'staff@local.test']);
    makeDashboardTrial(['trial_code' => 'TRIAL-MINE-DRAFT', 'progress_status' => 'Draft', 'created_by' => 'staff@local.test']);
    makeDashboardTrial(['trial_code' => 'TRIAL-MINE-REVISION', 'progress_status' => 'Need Revision', 'created_by' => 'staff@local.test']);
    makeDashboardTrial(['trial_code' => 'TRIAL-MINE-IN-REVIEW', 'progress_status' => 'In Review', 'created_by' => 'staff@local.test']);
    makeDashboardTrial(['trial_code' => 'TRIAL-MINE-APPROVED', 'progress_status' => 'Approved', 'created_by' => 'staff@local.test']);
    makeDashboardTrial(['trial_code' => 'TRIAL-SOMEONE-ELSE', 'progress_status' => 'Draft', 'created_by' => 'other@local.test']);

    $response = $this->actingAs($staff)->get(route('my-work'));

    $response->assertInertia(fn ($page) => $page
        ->where('myWork.draftTrialsTotal', 1)
        ->has('myWork.draftTrials', 1)
        ->where('myWork.draftTrials.0.trial_code', 'TRIAL-MINE-DRAFT')
        ->where('myWork.needsRevisionTrialsTotal', 1)
        ->has('myWork.needsRevisionTrials', 1)
        ->where('myWork.needsRevisionTrials.0.trial_code', 'TRIAL-MINE-REVISION')
        ->where('myWork.inProgressTrialsTotal', 1)
        ->has('myWork.inProgressTrials', 1)
        ->where('myWork.inProgressTrials.0.trial_code', 'TRIAL-MINE-IN-REVIEW'));
});

test('myWork lists pending reviews for the current user\'s department only', function () {
    $reviewer = User::factory()->role('PRD')->reviewUnit('PROD')->create();
    $trial = makeDashboardTrial(['trial_code' => 'TRIAL-REVIEW-MINE', 'progress_status' => 'In Review', 'revision_no' => 0]);
    TrialReview::create(['trial_id' => $trial->id, 'department' => 'PROD', 'review_round' => 1, 'status' => 'Pending']);
    TrialReview::create(['trial_id' => $trial->id, 'department' => 'QAC', 'review_round' => 1, 'status' => 'Pending']);

    $response = $this->actingAs($reviewer)->get(route('my-work'));

    $response->assertInertia(fn ($page) => $page
        ->where('myWork.pendingReviewsTotal', 1)
        ->has('myWork.pendingReviews', 1)
        ->where('myWork.pendingReviews.0.trial_code', 'TRIAL-REVIEW-MINE')
        ->where('myWork.pendingReviews.0.department', 'PROD'));
});

test('myWork lists only approvals specifically assigned to the current user, not the whole approval queue', function () {
    $managerQac = User::factory()->role('Manager QAC')->create();
    makeDashboardTrial(['trial_code' => 'TRIAL-APPROVAL-MINE', 'progress_status' => 'Ready for Approval', 'approver_user_id' => $managerQac->id]);
    makeDashboardTrial(['trial_code' => 'TRIAL-APPROVAL-OTHER', 'progress_status' => 'Ready for Approval', 'approver_user_id' => null]);

    $response = $this->actingAs($managerQac)->get(route('my-work'));

    $response->assertInertia(fn ($page) => $page
        ->where('myWork.pendingApprovalsTotal', 1)
        ->has('myWork.pendingApprovals', 1)
        ->where('myWork.pendingApprovals.0.trial_code', 'TRIAL-APPROVAL-MINE'));
});

test('overview headline computes approval rate and average approval time from decided trials', function () {
    $superAdmin = User::factory()->create(['role' => 'Super Admin']);

    $approved1 = makeDashboardTrial(['trial_code' => 'TRIAL-OV-APR-1', 'progress_status' => 'Approved', 'approved_at' => Carbon::now()]);
    $approved1->created_at = Carbon::now()->subDays(2);
    $approved1->save();

    $approved2 = makeDashboardTrial(['trial_code' => 'TRIAL-OV-APR-2', 'progress_status' => 'Approved', 'approved_at' => Carbon::now()]);
    $approved2->created_at = Carbon::now()->subDays(4);
    $approved2->save();

    makeDashboardTrial(['trial_code' => 'TRIAL-OV-REJ', 'progress_status' => 'Rejected']);

    $response = $this->actingAs($superAdmin)->get(route('dashboard'));

    $response->assertInertia(fn ($page) => $page
        ->where('overview.headline.approvalRate', 66.7)
        ->where('overview.headline.avgApprovalDays', 3));
});

test('overview headline approval rate and average approval time are null when nothing has been decided', function () {
    $superAdmin = User::factory()->create(['role' => 'Super Admin']);
    makeDashboardTrial(['trial_code' => 'TRIAL-OV-DRAFT', 'progress_status' => 'Draft']);

    $response = $this->actingAs($superAdmin)->get(route('dashboard'));

    $response->assertInertia(fn ($page) => $page
        ->where('overview.headline.approvalRate', null)
        ->where('overview.headline.avgApprovalDays', null));
});

test('overview headline sums active (in-progress) trials correctly', function () {
    $superAdmin = User::factory()->create(['role' => 'Super Admin']);
    makeDashboardTrial(['trial_code' => 'TRIAL-OV-ACT-DRAFT', 'progress_status' => 'Draft']);
    makeDashboardTrial(['trial_code' => 'TRIAL-OV-ACT-REVIEW', 'progress_status' => 'In Review']);
    makeDashboardTrial(['trial_code' => 'TRIAL-OV-ACT-READY', 'progress_status' => 'Ready for Approval']);
    makeDashboardTrial(['trial_code' => 'TRIAL-OV-ACT-REVISION', 'progress_status' => 'Need Revision']);
    makeDashboardTrial(['trial_code' => 'TRIAL-OV-ACT-APPROVED', 'progress_status' => 'Approved']);

    $response = $this->actingAs($superAdmin)->get(route('dashboard'));

    $response->assertInertia(fn ($page) => $page->where('overview.headline.activeTrials', 4));
});

test('overview headline picks the reviewer department with the most pending reviews as the bottleneck', function () {
    $superAdmin = User::factory()->create(['role' => 'Super Admin']);
    $trialA = makeDashboardTrial(['trial_code' => 'TRIAL-OV-BN-A', 'progress_status' => 'In Review', 'revision_no' => 0]);
    $trialB = makeDashboardTrial(['trial_code' => 'TRIAL-OV-BN-B', 'progress_status' => 'In Review', 'revision_no' => 0]);
    TrialReview::create(['trial_id' => $trialA->id, 'department' => 'QAC', 'review_round' => 1, 'status' => 'Pending']);
    TrialReview::create(['trial_id' => $trialB->id, 'department' => 'QAC', 'review_round' => 1, 'status' => 'Pending']);
    TrialReview::create(['trial_id' => $trialA->id, 'department' => 'PRD', 'review_round' => 1, 'status' => 'Pending']);

    $response = $this->actingAs($superAdmin)->get(route('dashboard'));

    $response->assertInertia(fn ($page) => $page
        ->where('overview.headline.bottleneckDepartment.department', 'QAC')
        ->where('overview.headline.bottleneckDepartment.count', 2));
});

test('overview headline has no bottleneck department when nothing is pending review', function () {
    $superAdmin = User::factory()->create(['role' => 'Super Admin']);
    makeDashboardTrial(['trial_code' => 'TRIAL-OV-NOPEND', 'progress_status' => 'Draft']);

    $response = $this->actingAs($superAdmin)->get(route('dashboard'));

    $response->assertInertia(fn ($page) => $page->where('overview.headline.bottleneckDepartment', null));
});

test('overview trend returns every month in the range, including zero-count months, in order', function () {
    $superAdmin = User::factory()->create(['role' => 'Super Admin']);
    $trial = makeDashboardTrial(['trial_code' => 'TRIAL-OV-TREND']);
    $trial->created_at = Carbon::now()->startOfMonth();
    $trial->save();

    $response = $this->actingAs($superAdmin)->get(route('dashboard'));

    $response->assertInertia(fn ($page) => $page->where('overview.trend', function ($trend) {
        $expectedFirst = Carbon::now()->startOfMonth()->subMonths(5)->format('Y-m');
        $expectedLast = Carbon::now()->startOfMonth()->format('Y-m');

        return count($trend) === 6
            && $trend[0]['period'] === $expectedFirst
            && $trend[5]['period'] === $expectedLast
            && $trend[5]['count'] === 1;
    }));
});

test('overview buckets product types beyond the top 6 into "Lainnya"', function () {
    $superAdmin = User::factory()->create(['role' => 'Super Admin']);
    foreach (range(1, 7) as $i) {
        makeDashboardTrial(['trial_code' => "TRIAL-OV-PT-{$i}", 'product_type' => "Type{$i}"]);
    }
    makeDashboardTrial(['trial_code' => 'TRIAL-OV-PT-1B', 'product_type' => 'Type1']);

    $response = $this->actingAs($superAdmin)->get(route('dashboard'));

    $response->assertInertia(fn ($page) => $page->where('overview.productTypeBreakdown', function ($rows) {
        $labels = collect($rows)->pluck('label');

        return $labels->count() === 7 && $labels->contains('Lainnya');
    }));
});

test('overview product-type pie buckets beyond the top 3 into "Lainnya"', function () {
    $superAdmin = User::factory()->create(['role' => 'Super Admin']);
    foreach (range(1, 4) as $i) {
        makeDashboardTrial(['trial_code' => "TRIAL-OV-PIE-{$i}", 'product_type' => "PieType{$i}"]);
    }
    makeDashboardTrial(['trial_code' => 'TRIAL-OV-PIE-1B', 'product_type' => 'PieType1']);

    $response = $this->actingAs($superAdmin)->get(route('dashboard'));

    $response->assertInertia(fn ($page) => $page->where('overview.productTypePie', function ($rows) {
        $labels = collect($rows)->pluck('label');
        $other = collect($rows)->firstWhere('label', 'Lainnya');

        return $labels->count() === 4
            && $labels->contains('Lainnya')
            && $labels->first() === 'PieType1'
            && $other['count'] === 1;
    }));
});

test('a reviewer can load the dashboard without a GROUP BY select conflict', function () {
    // Regression test for a real bug: Trial::scopeVisibleTo() adds an explicit
    // select('trials_header.*')->distinct() only on the reviewer branch, and
    // productTypeBreakdown() used to append via selectRaw() instead of
    // replacing it — MySQL's ONLY_FULL_GROUP_BY mode rejected the resulting
    // query (trials_header.* selected but not in GROUP BY). Sqlite (this
    // test's connection) doesn't enforce that mode, so this only guards
    // against the select-accumulation regression, not a query-mode crash —
    // the crash itself was confirmed fixed live against the real MySQL DB.
    $reviewer = User::factory()->role('PRD')->reviewUnit('PROD')->create();
    makeDashboardTrial(['trial_code' => 'TRIAL-OV-REVIEWER', 'progress_status' => 'In Review']);

    $response = $this->actingAs($reviewer)->get(route('dashboard'));

    $response->assertOk();
});

test('overview department-pending breakdown only counts trials visible to the acting user', function () {
    $staff = User::factory()->create(['role' => 'Staff', 'email' => 'staff@local.test']);

    $hiddenTrial = makeDashboardTrial(['trial_code' => 'TRIAL-OV-HIDDEN', 'progress_status' => 'Draft', 'created_by' => 'other@local.test']);
    TrialReview::create(['trial_id' => $hiddenTrial->id, 'department' => 'QAC', 'review_round' => 1, 'status' => 'Pending']);

    $visibleTrial = makeDashboardTrial(['trial_code' => 'TRIAL-OV-VISIBLE', 'progress_status' => 'In Review', 'revision_no' => 0]);
    TrialReview::create(['trial_id' => $visibleTrial->id, 'department' => 'QAC', 'review_round' => 1, 'status' => 'Pending']);

    $response = $this->actingAs($staff)->get(route('dashboard'));

    $response->assertInertia(fn ($page) => $page->where('overview.departmentPending', function ($rows) {
        $qac = collect($rows)->firstWhere('department', 'QAC');

        return $qac['count'] === 1;
    }));
});

function makeDashboardTrialCreatedAt(string $code, string $createdAt, array $attributes = []): Trial
{
    $trial = makeDashboardTrial(['trial_code' => $code, ...$attributes]);
    $trial->created_at = Carbon::parse($createdAt);
    $trial->save();

    return $trial;
}

test('the overview period narrows KPIs, summary cards and charts to trials created inside it', function () {
    $superAdmin = User::factory()->create(['role' => 'Super Admin']);
    makeDashboardTrialCreatedAt('TRIAL-PER-SEP', '2026-09-30 23:00:00', ['progress_status' => 'Draft']);
    $inside = makeDashboardTrialCreatedAt('TRIAL-PER-OCT-1', '2026-10-01 00:30:00', ['progress_status' => 'In Review', 'product_type' => 'Mixing']);
    makeDashboardTrialCreatedAt('TRIAL-PER-OCT-2', '2026-10-31 23:30:00', ['progress_status' => 'Approved']);
    makeDashboardTrialCreatedAt('TRIAL-PER-NOV', '2026-11-01 08:00:00', ['progress_status' => 'Approved']);
    TrialReview::create(['trial_id' => $inside->id, 'department' => 'QAC', 'review_round' => 1, 'status' => 'Pending']);

    $response = $this->actingAs($superAdmin)->get(route('dashboard', [
        'period_from' => '2026-10-01',
        'period_to' => '2026-10-31',
    ]));

    $response->assertInertia(fn ($page) => $page
        ->where('period.from', '2026-10-01')
        ->where('period.to', '2026-10-31')
        ->where('summary.total', 2)
        ->where('summary.total_mixing', 1)
        ->where('summary.draft', 0)
        ->where('summary.in_review', 1)
        ->where('summary.approved', 1)
        ->where('overview.headline.activeTrials', 1)
        ->where('overview.headline.bottleneckDepartment.department', 'QAC')
        // The trial list itself is not narrowed by the overview period.
        ->where('trials.total', 4)
        // A one-month period is bucketed per day so it still reads as a trend.
        ->where('overview.trend', fn ($trend) => count($trend) === 31
            && $trend[0]['period'] === '2026-10-01'
            && $trend[0]['count'] === 1
            && $trend[30]['period'] === '2026-10-31'
            && $trend[30]['count'] === 1));
});

test('a long overview period is bucketed per month and a reversed range is swapped', function () {
    $superAdmin = User::factory()->create(['role' => 'Super Admin']);
    makeDashboardTrialCreatedAt('TRIAL-PER-JAN', '2026-01-15 10:00:00');
    makeDashboardTrialCreatedAt('TRIAL-PER-JUN', '2026-06-15 10:00:00');

    $response = $this->actingAs($superAdmin)->get(route('dashboard', [
        'period_from' => '2026-12-31',
        'period_to' => '2026-01-01',
    ]));

    $response->assertInertia(fn ($page) => $page
        ->where('period.from', '2026-01-01')
        ->where('summary.total', 2)
        ->where('overview.trend', fn ($trend) => count($trend) === 12
            && $trend[0]['period'] === '2026-01'
            && $trend[0]['count'] === 1
            && $trend[5]['count'] === 1));
});

test('an invalid or half-filled overview period falls back to all time', function () {
    $superAdmin = User::factory()->create(['role' => 'Super Admin']);
    makeDashboardTrialCreatedAt('TRIAL-PER-OLD', '2020-01-01 10:00:00');

    $response = $this->actingAs($superAdmin)->get(route('dashboard', ['period_from' => '2026-10-01']));

    $response->assertInertia(fn ($page) => $page
        ->where('period.from', '')
        ->where('summary.total', 1));
});

test('the dashboard overview splits NPD and Improvement trials per status and counts risk', function () {
    $superAdmin = User::factory()->create(['role' => 'Super Admin']);
    $mk = fn (string $type, string $no) => ValidationCase::create([
        'case_no' => $no, 'case_type' => $type, 'period' => '2611', 'seq' => (int) substr($no, -3),
        'product_name' => 'x', 'source' => 'manual',
    ]);
    $link = fn ($case, Trial $t) => ValidationCaseLink::create([
        'case_id' => $case->id, 'kind' => 'trial', 'ref_id' => $t->id, 'ref_key' => (string) $t->id,
    ]);

    $npd = $mk('NPD', 'VAL-NPD-2611-001');
    $imp = $mk('IMP', 'VAL-IMP-2611-002');
    $link($npd, makeDashboardTrial(['progress_status' => 'In Review']));
    $link($npd, makeDashboardTrial(['progress_status' => 'Approved']));
    $link($npd, makeDashboardTrial(['progress_status' => 'Draft']));
    $link($imp, makeDashboardTrial(['progress_status' => 'Ready for Approval']));
    makeDashboardTrial(['product_type' => 'Mixing', 'progress_status' => 'Rejected']);

    $this->actingAs($superAdmin)
        ->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->where('validationOverview.npd.total', 2)
            ->where('validationOverview.npd.in_review', 1)
            ->where('validationOverview.npd.done', 1)
            ->where('validationOverview.improvement.total', 1)
            ->where('validationOverview.improvement.awaiting_approval', 1)
            ->where('validationOverview.mixing.rejected', 1)
            ->where('validationOverview.risk.high', 0));
});

test('overview sku trend gives the top 3 SKUs a series each and folds the rest into one other series', function () {
    $superAdmin = User::factory()->create(['role' => 'Super Admin']);
    foreach (['FG-A' => 3, 'FG-B' => 2, 'FG-C' => 2, 'FG-D' => 1, 'FG-E' => 1] as $code => $count) {
        foreach (range(1, $count) as $i) {
            makeDashboardTrial([
                'trial_code' => "TRIAL-SKU-{$code}-{$i}",
                'finish_good_code' => $code,
                'product_name' => "Product {$code}",
            ]);
        }
    }

    $this->actingAs($superAdmin)->get(route('dashboard'))->assertInertia(
        fn ($page) => $page->where('overview.skuTrend', function ($sku) {
            $sku = json_decode(json_encode($sku), true);
            $keys = array_column($sku['series'], 'key');
            $last = end($sku['rows']);

            return $keys === ['sku0', 'sku1', 'sku2', '__other']
                && str_starts_with($sku['series'][0]['label'], 'FG-A')
                && $last['sku0'] === 3
                && $last['__other'] === 2;
        }),
    );
});
