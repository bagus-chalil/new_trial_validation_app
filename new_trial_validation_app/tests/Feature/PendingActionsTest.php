<?php

use App\Models\Trial;
use App\Models\TrialReview;
use App\Models\User;
use App\Models\ValidationCaseLink;
use App\Services\Work\PendingActions;
use Illuminate\Support\Arr;

function pendingTrial(array $attributes = []): Trial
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

it('lists what the user must do: review, approve, revise and continue', function () {
    $reviewer = User::factory()->role('PRD')->reviewUnit('PROD')->create();
    $manager = User::factory()->role('Manager QAC')->create();

    $review = pendingTrial(['trial_code' => 'T-REVIEW', 'progress_status' => 'In Review']);
    TrialReview::create(['trial_id' => $review->id, 'department' => 'PROD', 'review_round' => 1, 'status' => 'Pending']);
    TrialReview::create(['trial_id' => $review->id, 'department' => 'QAC', 'review_round' => 1, 'status' => 'Pending']);

    pendingTrial(['trial_code' => 'T-APPROVE', 'progress_status' => 'Ready for Approval', 'approver_user_id' => $manager->id]);
    pendingTrial(['trial_code' => 'T-NOT-MINE', 'progress_status' => 'Ready for Approval', 'approver_user_id' => null]);
    pendingTrial(['trial_code' => 'T-REVISE', 'progress_status' => 'Need Revision', 'created_by' => $reviewer->email]);
    pendingTrial(['trial_code' => 'T-DRAFT', 'progress_status' => 'Draft', 'created_by' => $reviewer->email]);

    $todo = collect(PendingActions::for($reviewer)['todo']);

    expect($todo->pluck('label', 'action')->all())->toMatchArray([
        'review' => 'T-REVIEW',
        'revise' => 'T-REVISE',
        'continue' => 'T-DRAFT',
    ])
        // Only this user's own department card, never the whole queue.
        ->and($todo->where('action', 'review')->pluck('detail')->all())->toBe(['PROD'])
        ->and($todo->pluck('label'))->not->toContain('T-APPROVE')
        // The owner fixes in the wizard, everybody else acts on the report.
        ->and($todo->firstWhere('action', 'revise')['url'])->toContain('/edit')
        ->and($todo->firstWhere('action', 'review')['url'])->toContain('/report');

    $approvals = collect(PendingActions::for($manager)['todo']);

    // Assigned to me only, not the unassigned one.
    expect($approvals->pluck('label', 'action')->all())->toBe(['approve' => 'T-APPROVE']);
});

it('lists own trials that wait on somebody else, with who is awaited', function () {
    $user = User::factory()->role('Staff')->create();

    pendingTrial(['trial_code' => 'T-WAIT-REVIEW', 'progress_status' => 'In Review', 'pending_with' => 'QAC, PROD', 'created_by' => $user->email]);
    pendingTrial(['trial_code' => 'T-WAIT-APPROVAL', 'progress_status' => 'Ready for Approval', 'pending_with' => 'manager qac', 'created_by' => $user->email]);
    pendingTrial(['trial_code' => 'T-OTHERS', 'progress_status' => 'In Review', 'pending_with' => 'QAC', 'created_by' => 'someone@local.test']);
    pendingTrial(['trial_code' => 'T-DONE', 'progress_status' => 'Approved', 'created_by' => $user->email]);

    $result = PendingActions::for($user);
    $waiting = collect($result['waiting']);

    expect($waiting->pluck('label')->sort()->values()->all())->toBe(['T-WAIT-APPROVAL', 'T-WAIT-REVIEW'])
        ->and($waiting->firstWhere('label', 'T-WAIT-REVIEW')['detail'])->toBe('QAC, PROD')
        ->and($waiting->pluck('action')->unique()->all())->toBe(['waiting'])
        // Waiting is information only: it never shows up as something to do.
        ->and($result['todo'])->toBe([]);
});

it('puts the longest waiting item first', function () {
    $user = User::factory()->role('Staff')->create();

    $new = pendingTrial(['trial_code' => 'T-NEW', 'progress_status' => 'Draft', 'created_by' => $user->email]);
    $old = pendingTrial(['trial_code' => 'T-OLD', 'progress_status' => 'Draft', 'created_by' => $user->email]);
    Trial::query()->whereKey($old->id)->update(['updated_at' => now()->subDays(5)]);
    Trial::query()->whereKey($new->id)->update(['updated_at' => now()->subDay()]);

    $todo = PendingActions::for($user)['todo'];

    expect(collect($todo)->pluck('label')->all())->toBe(['T-OLD', 'T-NEW'])
        ->and($todo[0]['days'])->toBe(5);
});

it('gives nothing to a user without any work', function () {
    $user = User::factory()->role('Viewer')->create();
    pendingTrial(['trial_code' => 'T-OTHER', 'progress_status' => 'In Review']);

    expect(PendingActions::for($user))->toBe(['todo' => [], 'waiting' => []]);
});

it('links a trial to its Product Journey when it sits under a Case', function () {
    $user = User::factory()->role('Staff')->create();
    $trial = pendingTrial(['trial_code' => 'T-LINKED', 'progress_status' => 'Draft', 'created_by' => $user->email]);
    pendingTrial(['trial_code' => 'T-LOOSE', 'progress_status' => 'Draft', 'created_by' => $user->email]);

    ValidationCaseLink::create(['case_id' => 77, 'kind' => 'trial', 'ref_id' => $trial->id, 'ref_key' => (string) $trial->id]);

    $todo = collect(PendingActions::for($user)['todo']);

    expect($todo->firstWhere('label', 'T-LINKED')['journey_url'])->toEndWith('/journey/77')
        ->and($todo->firstWhere('label', 'T-LOOSE')['journey_url'])->toBeNull();
});

it('serves the same pending list to the My Work inbox page', function () {
    $owner = User::factory()->role('Staff')->create(['email' => 'owner@local.test']);
    pendingTrial(['trial_code' => 'T-DRAFT', 'progress_status' => 'Draft']);

    $this->actingAs($owner)->get(route('my-work'))
        ->assertInertia(fn ($page) => $page
            ->component('my-work')
            ->where('pending.todo.0.label', 'T-DRAFT')
            ->where('pending.todo.0.action', 'continue'));
});

test('inbox lang group has id en ko parity', function () {
    $keys = fn (string $locale) => array_keys(Arr::dot(require lang_path("{$locale}/inbox.php")));

    expect($keys('en'))->toBe($keys('id'))->and($keys('ko'))->toBe($keys('id'));
});

it('counts pending work per kind for the sidebar badges and shares it with every page', function () {
    $owner = User::factory()->role('Staff')->create(['email' => 'owner@local.test']);
    pendingTrial(['trial_code' => 'T-D1', 'progress_status' => 'Draft']);
    pendingTrial(['trial_code' => 'T-R1', 'progress_status' => 'Need Revision']);

    $counts = PendingActions::counts($owner);
    expect($counts['todo'])->toBe(2)->and($counts['revise'])->toBe(1)->and($counts['review'])->toBe(0);

    $this->actingAs($owner)->get(route('my-work'))
        ->assertInertia(fn ($page) => $page->where('pendingCounts.todo', 2)->where('pendingCounts.revise', 1));
});
