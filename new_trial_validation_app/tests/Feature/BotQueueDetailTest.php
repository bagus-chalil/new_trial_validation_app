<?php

use App\Models\Trial;
use App\Models\TrialReview;
use App\Models\User;
use App\Services\Ai\Bot\BotConversation;
use Illuminate\Support\Facades\Http;

function queueDraft(string $suffix, array $attributes = []): Trial
{
    return Trial::create(array_merge([
        'trial_code' => 'TRIAL-20260101-000000-'.$suffix,
        'product_name' => 'Product '.$suffix,
        'product_type' => 'Tube',
        'progress_status' => 'Draft',
        'current_step' => 'Validation',
        'revision_no' => 0,
        'created_by' => 'owner@local.test',
    ], $attributes));
}

test('"apa aja detailnya" after the queue answer lists the trials behind the numbers', function () {
    config(['ai.insights.enabled' => true, 'ai.bot_route.enabled' => true, 'ai.bot_natural.enabled' => true, 'ai.bot_natural.auto' => true]);
    Http::fake();
    $user = User::factory()->create(['role' => 'Staff', 'email' => 'owner@local.test']);
    queueDraft('OWN1');
    queueDraft('OWN2');
    queueDraft('ELSE', ['created_by' => 'other@local.test']);

    $first = $this->actingAs($user)->postJson(route('bot.ask'), ['question' => 'Apa tugas saya hari ini?'])
        ->assertOk()->assertJsonPath('intent', 'my_queue')->assertJsonPath('trials', [])
        ->assertJsonPath('context.list', 'my_queue');

    $detail = $this->actingAs($user)->postJson(route('bot.ask'), ['question' => 'apa aja detailnya', 'context' => $first->json('context')])
        ->assertOk()->assertJsonPath('intent', 'my_queue')
        // The AI rewording would squeeze the list back into one sentence.
        ->assertJsonPath('auto_explain', false);

    expect(array_column($detail->json('trials'), 'trial_code'))->toBe(['TRIAL-20260101-000000-OWN1', 'TRIAL-20260101-000000-OWN2'])
        ->and($detail->json('text'))->toContain('OWN1', 'Product OWN2')->not->toContain('ELSE');
    Http::assertNothingSent();
});

test('asking which tasks there are lists them at once, and the chip does too', function (string $question) {
    $user = User::factory()->create(['role' => 'Staff', 'email' => 'owner@local.test']);
    queueDraft('OWN1');

    $this->actingAs($user)->postJson(route('bot.ask'), ['question' => $question])
        ->assertOk()->assertJsonPath('intent', 'my_queue')->assertJsonPath('trials.0.trial_code', 'TRIAL-20260101-000000-OWN1');
})->with([
    'apa aja pekerjaan saya hari ini yang masih tertahan',
    fn () => trans('ai.followups.questions.my_queue_detail', locale: 'id'),
    fn () => trans('ai.followups.questions.my_queue_detail', locale: 'en'),
    fn () => trans('ai.followups.questions.my_queue_detail', locale: 'ko'),
]);

test('a long queue shows the five trials untouched the longest and says so', function () {
    $user = User::factory()->create(['role' => 'Staff', 'email' => 'owner@local.test']);
    foreach (range(1, 7) as $i) {
        queueDraft('OWN'.$i);
    }

    $reply = $this->actingAs($user)->postJson(route('bot.ask'), ['question' => 'detail tugas saya'])->assertOk();

    expect($reply->json('trials'))->toHaveCount(5)
        ->and($reply->json('text'))->toContain(__('ai.answers.my_queue.oldest', ['shown' => 5]));
});

test('reviewers and approvers see the trials that wait for them', function () {
    $approver = User::factory()->create(['role' => 'Manager', 'department' => 'QAC']);
    queueDraft('APPR', ['progress_status' => 'Ready for Approval', 'approver_user_id' => $approver->id]);
    $this->actingAs($approver)->postJson(route('bot.ask'), ['question' => 'detail tugas saya'])
        ->assertOk()->assertJsonPath('trials.0.trial_code', 'TRIAL-20260101-000000-APPR');

    $reviewer = User::factory()->reviewUnit('QAC')->create();
    $trial = queueDraft('REVW', ['progress_status' => 'In Review']);
    TrialReview::create(['trial_id' => $trial->id, 'department' => 'QAC', 'review_round' => 1, 'status' => 'Pending']);
    $this->actingAs($reviewer)->postJson(route('bot.ask'), ['question' => 'detail tugas saya'])
        ->assertOk()->assertJsonPath('trials.0.trial_code', 'TRIAL-20260101-000000-REVW');
});

test('only a bare request for details borrows the last answer', function (string $question, ?string $expected) {
    expect(BotConversation::detailOf($question, ['list' => 'my_queue']))->toBe($expected)
        ->and(BotConversation::detailOf($question, []))->toBeNull();
})->with([
    ['apa aja detailnya', 'my_queue'],
    ['yang mana aja?', 'my_queue'],
    ['coba sebutin dong', 'my_queue'],
    ['trial apa saja itu?', 'my_queue'],
    ['which ones are those?', 'my_queue'],
    ['상세 보여줘', 'my_queue'],
    ['detail customer Beautysycn', null],
    ['kamu bisa apa aja', null],
    ['trial Tube apa saja', null],
    ['terima kasih', null],
]);

test('another answer in between ends the borrowed queue', function () {
    $user = User::factory()->create(['role' => 'Staff', 'email' => 'owner@local.test']);
    queueDraft('OWN1');

    $this->actingAs($user)->postJson(route('bot.ask'), ['question' => 'status TRIAL-20260101-000000-OWN1', 'context' => ['list' => 'my_queue']])
        ->assertOk()->assertJsonPath('context.trial_code', 'TRIAL-20260101-000000-OWN1')->assertJsonMissingPath('context.list');
    expect(BotConversation::cleanContext(['list' => 'users']))->toBe([]);
});
