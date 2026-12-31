<?php

use App\Mail\TrialApprovalRequestedMail;
use App\Models\ActivityLog;
use App\Models\Notification;
use App\Models\Trial;
use App\Models\TrialReview;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

function makeInReviewTrial(array $attributes = []): Trial
{
    return Trial::create([
        'trial_code' => $attributes['trial_code'] ?? 'TRIAL-INREVIEW-1',
        'product_name' => 'Sample Product',
        'product_type' => 'Tube',
        'progress_status' => 'In Review',
        'current_step' => 'Review',
        'created_by' => $attributes['created_by'] ?? 'owner@local.test',
        'revision_no' => 0,
        'pending_with' => $attributes['pending_with'] ?? 'PROD',
        'approver_user_id' => $attributes['approver_user_id'] ?? null,
    ]);
}

test('a reviewer only sees pending reviews for their own department', function () {
    $reviewer = User::factory()->reviewUnit('PROD')->create();
    $trial = makeInReviewTrial();
    TrialReview::create(['trial_id' => $trial->id, 'department' => 'PROD', 'review_round' => 1, 'status' => 'Pending']);
    TrialReview::create(['trial_id' => $trial->id, 'department' => 'QAC', 'review_round' => 1, 'status' => 'Pending']);

    $otherTrial = makeInReviewTrial(['trial_code' => 'TRIAL-INREVIEW-2']);
    TrialReview::create(['trial_id' => $otherTrial->id, 'department' => 'RNI', 'review_round' => 1, 'status' => 'Pending']);

    $response = $this->actingAs($reviewer)->get(route('reviews.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->has('items.data', 1)
        ->where('items.data.0.trial_id', $trial->id));
});

test('an already-submitted review drops out of the review queue', function () {
    $reviewer = User::factory()->reviewUnit('PROD')->create();

    $reviewed = makeInReviewTrial(['trial_code' => 'TRIAL-DONE-1', 'pending_with' => 'QAC']);
    TrialReview::create(['trial_id' => $reviewed->id, 'department' => 'PROD', 'review_round' => 1, 'status' => 'Reviewed', 'comment' => 'OK']);
    TrialReview::create(['trial_id' => $reviewed->id, 'department' => 'QAC', 'review_round' => 1, 'status' => 'Pending']);

    $pending = makeInReviewTrial(['trial_code' => 'TRIAL-TODO-1']);
    TrialReview::create(['trial_id' => $pending->id, 'department' => 'PROD', 'review_round' => 1, 'status' => 'Pending']);

    $this->actingAs($reviewer)->get(route('reviews.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('items.data', 1)
            ->where('items.data.0.trial_id', $pending->id));
});

test('the review queue can be searched by trial code or product name', function () {
    $reviewer = User::factory()->reviewUnit('PROD')->create();

    $target = Trial::create([
        'trial_code' => 'TRIAL-FINDME-1',
        'product_name' => 'Special Lotion',
        'product_type' => 'Tube',
        'progress_status' => 'In Review',
        'current_step' => 'Review',
        'created_by' => 'owner@local.test',
        'revision_no' => 0,
        'pending_with' => 'PROD',
    ]);
    TrialReview::create(['trial_id' => $target->id, 'department' => 'PROD', 'review_round' => 1, 'status' => 'Pending']);

    $other = makeInReviewTrial(['trial_code' => 'TRIAL-OTHER-1']);
    TrialReview::create(['trial_id' => $other->id, 'department' => 'PROD', 'review_round' => 1, 'status' => 'Pending']);

    $response = $this->actingAs($reviewer)->get(route('reviews.index', ['q' => 'Special Lotion']));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->has('items.data', 1)
        ->where('items.data.0.trial_id', $target->id));
});

test('a non-reviewer is forbidden from the review queue', function () {
    $staff = User::factory()->create();

    $this->actingAs($staff)->get(route('reviews.index'))->assertForbidden();
});

test('submitting a department review marks it reviewed and keeps the trial In Review when other departments are pending', function () {
    $reviewer = User::factory()->reviewUnit('PROD')->create();
    $trial = makeInReviewTrial(['pending_with' => 'PROD,QAC']);
    $review = TrialReview::create(['trial_id' => $trial->id, 'department' => 'PROD', 'review_round' => 1, 'status' => 'Pending']);
    TrialReview::create(['trial_id' => $trial->id, 'department' => 'QAC', 'review_round' => 1, 'status' => 'Pending']);

    $response = $this->actingAs($reviewer)->put(route('reviews.update', $review), [
        'comment' => 'Looks good',
    ]);

    $response->assertRedirect(route('reviews.index'));

    $review->refresh();
    expect($review->status)->toBe('Reviewed');
    expect($review->comment)->toBe('Looks good');
    expect($review->reviewer_email)->toBe($reviewer->email);

    $trial->refresh();
    expect($trial->progress_status)->toBe('In Review');
    expect($trial->pending_with)->toBe('QAC');

    $log = ActivityLog::where('module', 'REVIEW')->where('record_id', (string) $review->id)->first();
    expect($log)->not->toBeNull();
});

test('submitting the last pending department review promotes the trial to Ready for Approval', function () {
    Mail::fake();

    $reviewer = User::factory()->reviewUnit('PROD')->create();
    $approver = User::factory()->create(['name' => 'Approver One', 'role' => 'Manager', 'department' => 'QAC']);
    $trial = makeInReviewTrial(['pending_with' => 'PROD', 'approver_user_id' => $approver->id]);
    $review = TrialReview::create(['trial_id' => $trial->id, 'department' => 'PROD', 'review_round' => 1, 'status' => 'Pending']);

    $this->actingAs($reviewer)->put(route('reviews.update', $review), [
        'comment' => 'All good',
    ]);

    $trial->refresh();
    expect($trial->progress_status)->toBe('Ready for Approval');
    expect($trial->current_step)->toBe('Approval');
    expect($trial->pending_with)->toBe('Approver One');

    expect(Notification::where('trial_id', $trial->id)->where('type', 'approval')->count())->toBe(2);

    Mail::assertSent(TrialApprovalRequestedMail::class, fn ($mail) => $mail->hasTo($approver->email));
});

test('submitting a review that leaves other departments pending does not email the approver yet', function () {
    Mail::fake();

    $reviewer = User::factory()->reviewUnit('PROD')->create();
    $approver = User::factory()->create(['name' => 'Approver One', 'role' => 'Manager', 'department' => 'QAC']);
    $trial = makeInReviewTrial(['pending_with' => 'PROD,QAC', 'approver_user_id' => $approver->id]);
    $review = TrialReview::create(['trial_id' => $trial->id, 'department' => 'PROD', 'review_round' => 1, 'status' => 'Pending']);
    TrialReview::create(['trial_id' => $trial->id, 'department' => 'QAC', 'review_round' => 1, 'status' => 'Pending']);

    $this->actingAs($reviewer)->put(route('reviews.update', $review), [
        'comment' => 'Looks good',
    ]);

    Mail::assertNotSent(TrialApprovalRequestedMail::class);
});

test('a reviewer from a different department is forbidden from saving a review that is not theirs', function () {
    $reviewer = User::factory()->reviewUnit('PROD')->create();
    $trial = makeInReviewTrial();
    $review = TrialReview::create(['trial_id' => $trial->id, 'department' => 'QAC', 'review_round' => 1, 'status' => 'Pending']);

    $this->actingAs($reviewer)->put(route('reviews.update', $review), [
        'comment' => 'Trying to review anyway',
    ])->assertForbidden();
});

test('submitting a review without a comment is rejected', function () {
    $reviewer = User::factory()->reviewUnit('PROD')->create();
    $trial = makeInReviewTrial();
    $review = TrialReview::create(['trial_id' => $trial->id, 'department' => 'PROD', 'review_round' => 1, 'status' => 'Pending']);

    $this->actingAs($reviewer)->put(route('reviews.update', $review), [
        'comment' => '',
    ])->assertSessionHasErrors('comment');

    expect($review->fresh()->status)->toBe('Pending');
});

test('a submitted department review is final and cannot be edited', function () {
    $reviewer = User::factory()->reviewUnit('PROD')->create();
    $trial = makeInReviewTrial();
    $review = TrialReview::create([
        'trial_id' => $trial->id,
        'department' => 'PROD',
        'review_round' => 1,
        'status' => 'Reviewed',
        'reviewer_name' => 'Someone Else',
        'comment' => 'Already done',
    ]);

    $this->actingAs($reviewer)->put(route('reviews.update', $review), [
        'comment' => 'Revised comment',
    ])->assertForbidden();

    expect($review->fresh()->comment)->toBe('Already done');
    expect($review->fresh()->edit_count)->toBe(0);
});

test('an already-reviewed comment cannot be edited once the trial has a final approval decision', function () {
    $reviewer = User::factory()->reviewUnit('PROD')->create();
    $trial = makeInReviewTrial();
    $trial->progress_status = 'Approved';
    $trial->final_decision = 'Approved';
    $trial->save();
    $review = TrialReview::create([
        'trial_id' => $trial->id,
        'department' => 'PROD',
        'review_round' => 1,
        'status' => 'Reviewed',
        'comment' => 'Original',
    ]);

    $this->actingAs($reviewer)->put(route('reviews.update', $review), [
        'comment' => 'Too late now',
    ])->assertForbidden();

    expect($review->fresh()->comment)->toBe('Original');
});

test('a stale review from an older round cannot be saved', function () {
    $reviewer = User::factory()->reviewUnit('PROD')->create();
    $trial = makeInReviewTrial(['trial_code' => 'TRIAL-STALE-1']);
    $trial->revision_no = 1;
    $trial->save();
    $review = TrialReview::create(['trial_id' => $trial->id, 'department' => 'PROD', 'review_round' => 1, 'status' => 'Pending']);

    $this->actingAs($reviewer)->put(route('reviews.update', $review), [
        'comment' => 'Too late',
    ])->assertForbidden();
});

test('reviewing a department also closes its Pending alias row so it leaves the queue and the round completes', function () {
    $reviewer = User::factory()->reviewUnit('PROD')->create();
    $trial = makeInReviewTrial(['pending_with' => 'PRD,PROD']);
    $legacyRow = TrialReview::create(['trial_id' => $trial->id, 'department' => 'PRD', 'review_round' => 1, 'status' => 'Pending']);
    $review = TrialReview::create(['trial_id' => $trial->id, 'department' => 'PROD', 'review_round' => 1, 'status' => 'Pending']);

    $this->actingAs($reviewer)
        ->put(route('reviews.update', $review->id), ['comment' => 'OK dari produksi'])
        ->assertRedirect(route('reviews.index'));

    expect($legacyRow->fresh()->status)->toBe('Reviewed');
    expect($legacyRow->fresh()->comment)->toBe('OK dari produksi');
    expect($trial->fresh()->progress_status)->toBe('Ready for Approval');
});

test('the repair command closes a stuck Pending alias row next to an already-Reviewed one', function () {
    $trial = makeInReviewTrial(['pending_with' => 'PRD']);
    $stuck = TrialReview::create(['trial_id' => $trial->id, 'department' => 'PRD', 'review_round' => 1, 'status' => 'Pending']);
    TrialReview::create(['trial_id' => $trial->id, 'department' => 'PROD', 'review_round' => 1, 'status' => 'Reviewed', 'comment' => 'Sudah OK', 'reviewer_name' => 'Dian']);

    $this->artisan('trials:repair-review-aliases')->assertSuccessful();
    expect($stuck->fresh()->status)->toBe('Pending');

    $this->artisan('trials:repair-review-aliases', ['--apply' => true])->assertSuccessful();
    expect($stuck->fresh()->status)->toBe('Reviewed');
    expect($stuck->fresh()->comment)->toBe('Sudah OK');
    expect($trial->fresh()->progress_status)->toBe('Ready for Approval');
});

test('a trial moved to Trash no longer appears in the review queue', function () {
    $reviewer = User::factory()->reviewUnit('PROD')->create();

    $live = makeInReviewTrial(['trial_code' => 'TRIAL-LIVE-1']);
    TrialReview::create(['trial_id' => $live->id, 'department' => 'PROD', 'review_round' => 1, 'status' => 'Pending']);

    $trashed = makeInReviewTrial(['trial_code' => 'TRIAL-TRASHED-1']);
    TrialReview::create(['trial_id' => $trashed->id, 'department' => 'PROD', 'review_round' => 1, 'status' => 'Pending']);
    DB::table('trials_header')->where('id', $trashed->id)->update(['deleted_at' => now()]);

    $this->actingAs($reviewer)->get(route('reviews.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('items.data', 1)
            ->where('items.data.0.trial_id', $live->id));
});
