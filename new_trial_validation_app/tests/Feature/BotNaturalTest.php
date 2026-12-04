<?php

use App\Models\AiBotInteraction;
use App\Models\Trial;
use App\Models\User;
use App\Services\Ai\Bot\BotConversation;
use App\Services\Ai\Bot\BotNaturalizer;
use App\Services\Ai\Bot\IntentRecognizer;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

const NATURAL_CODE = 'TRIAL-20260101-000000-NT01';

function naturalTrial(string $ownerEmail, array $attributes = []): Trial
{
    return Trial::create(array_merge([
        'trial_code' => NATURAL_CODE, 'product_name' => 'Natural Product', 'product_type' => 'Tube',
        'progress_status' => 'Draft', 'current_step' => 'Validation', 'revision_no' => 0, 'created_by' => $ownerEmail,
    ], $attributes));
}

beforeEach(function () {
    config([
        'ai.insights.enabled' => true,
        'ai.bot_natural.enabled' => true,
        'ai.insights.base_url' => 'http://vision.test',
    ]);
    Cache::flush();
    RateLimiter::clear('bot-natural:user:1');
});

test('a trial answer carries follow-up chips, a remembered context and the explain flag', function () {
    $user = User::factory()->create(['role' => 'Staff', 'email' => 'owner@local.test']);
    $trial = naturalTrial('owner@local.test');

    $response = $this->actingAs($user)->postJson(route('bot.ask'), ['question' => 'status '.NATURAL_CODE])
        ->assertOk()
        ->assertJsonPath('intent', 'trial_status')
        ->assertJsonPath('can_explain', true)
        ->assertJsonPath('context.trial_code', NATURAL_CODE);

    $followUps = collect($response->json('follow_ups'));
    expect($followUps->where('type', 'ask')->pluck('question')->all())
        ->toContain('Kenapa '.NATURAL_CODE.' NOT OK?', 'Siapa yang belum review '.NATURAL_CODE.'?')
        ->and($followUps->firstWhere('type', 'link')['href'])->toBe(route('trials.report.show', $trial->id, false));
});

test('every follow-up question is understood by the rules in id, en and ko', function (string $locale) {
    app()->setLocale($locale);
    $recognizer = app(IntentRecognizer::class);

    foreach (['trial_status', 'trial_not_ok', 'trial_reviews'] as $key) {
        $question = __('ai.followups.questions.'.$key, ['code' => NATURAL_CODE]);

        expect($recognizer->recognize($question, ['Tube'])['intent'])->toBe($key, "{$locale}: {$question}");
    }
})->with(['id', 'en', 'ko']);

test('a follow-up that says "itu" borrows the remembered trial code', function () {
    $user = User::factory()->create(['role' => 'Staff', 'email' => 'owner@local.test']);
    naturalTrial('owner@local.test');
    Http::fake();

    $this->actingAs($user)->postJson(route('bot.ask'), [
        'question' => 'kenapa itu NOT OK?',
        'context' => ['trial_code' => NATURAL_CODE],
    ])->assertOk()->assertJsonPath('intent', 'trial_not_ok')->assertJsonPath('context.trial_code', NATURAL_CODE);

    // Without a context the same words do not resolve to that trial.
    $this->actingAs($user)->postJson(route('bot.ask'), ['question' => 'kenapa itu NOT OK ya?'])
        ->assertOk()->assertJsonPath('context', []);
});

test('context never widens visibility and malformed context is ignored', function () {
    $other = User::factory()->create(['role' => 'Staff', 'email' => 'other@local.test']);
    $user = User::factory()->create(['role' => 'Staff', 'email' => 'owner@local.test']);
    naturalTrial('other@local.test'); // someone else's Draft: invisible to $user
    Http::fake();

    $response = $this->actingAs($user)->postJson(route('bot.ask'), [
        'question' => 'status itu',
        'context' => ['trial_code' => NATURAL_CODE],
    ])->assertOk();

    expect($response->json('text'))->not->toContain('Natural Product')->and($response->json('can_explain'))->toBeFalse();

    $this->actingAs($user)->postJson(route('bot.ask'), [
        'question' => 'status itu',
        'context' => ['trial_code' => "x'; DROP TABLE users;--", 'fg_code' => 'abc'],
    ])->assertOk()->assertJsonPath('context', []);

    expect(BotConversation::cleanContext(['trial_code' => 'trial-20260101-000000-ab12', 'fg_code' => '605705010']))
        ->toBe(['trial_code' => 'TRIAL-20260101-000000-AB12', 'fg_code' => '605705010'])
        ->and($other->exists)->toBeTrue();
});

test('explain rewrites the stored answer through the Vision Service and caches the result', function () {
    Http::fake(['*/api/insights/summarize' => Http::response(['status' => 'OK', 'kind' => 'bot_answer', 'text' => 'Trial itu masih Draft di langkah Validation.'])]);
    $user = User::factory()->create(['role' => 'Staff', 'email' => 'owner@local.test']);
    naturalTrial('owner@local.test');

    $id = $this->actingAs($user)->postJson(route('bot.ask'), ['question' => 'status '.NATURAL_CODE])->json('id');

    $this->actingAs($user)->postJson(route('bot.explain', $id))
        ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('text', 'Trial itu masih Draft di langkah Validation.');

    Http::assertSent(function (Request $request) {
        $body = $request->data();

        return str_ends_with($request->url(), '/api/insights/summarize')
            && $body['kind'] === 'bot_answer'
            && $body['language'] === 'id'
            && collect($body['facts'])->contains(fn (string $f) => str_contains($f, NATURAL_CODE));
    });

    // Same facts again: served from the cache, Vision Service not called a second time.
    $this->actingAs($user)->postJson(route('bot.explain', $id))->assertOk()->assertJsonPath('ok', true);
    Http::assertSentCount(1);
});

test('people and e-mails are masked before the facts leave the app', function () {
    $facts = app(BotNaturalizer::class)->facts(
        "Trial X menunggu review.\n- Reviewer: Budi Santoso (budi@cosmax.com)\n\n- Status: Reviewed",
        ['Budi Santoso'],
    );

    expect($facts)->toBe(['Trial X menunggu review.', 'Reviewer: [orang] ([orang])', 'Status: Reviewed']);
});

test('explain is only for the asker and only while the stored answer exists', function () {
    Http::fake(['*' => Http::response(['status' => 'OK', 'text' => 'x'])]);
    $user = User::factory()->create(['role' => 'Staff', 'email' => 'owner@local.test']);
    $other = User::factory()->create(['role' => 'Staff', 'email' => 'other@local.test']);
    naturalTrial('owner@local.test');

    $id = $this->actingAs($user)->postJson(route('bot.ask'), ['question' => 'status '.NATURAL_CODE])->json('id');

    $this->actingAs($other)->postJson(route('bot.explain', $id))->assertNotFound();

    Cache::forget('bot-answer:'.$id);
    $this->actingAs($user)->postJson(route('bot.explain', $id))->assertOk()->assertJsonPath('ok', false);

    Http::assertNothingSent();
    expect(AiBotInteraction::count())->toBe(1);
});

test('a down or refusing Vision Service gives a soft error and never an exception', function (int $status) {
    Http::fake(['*' => Http::response(['status' => 'ERROR'], $status)]);
    $user = User::factory()->create(['role' => 'Staff', 'email' => 'owner@local.test']);
    naturalTrial('owner@local.test');

    $id = $this->actingAs($user)->postJson(route('bot.ask'), ['question' => 'status '.NATURAL_CODE])->json('id');

    $this->actingAs($user)->postJson(route('bot.explain', $id))
        ->assertOk()->assertJsonPath('ok', false)->assertJsonStructure(['error']);
})->with([503, 422, 500]);

test('nothing is offered or sent when the feature is off, and help or unknown answers are never explainable', function () {
    Http::fake();
    $user = User::factory()->create(['role' => 'Staff', 'email' => 'owner@local.test']);
    naturalTrial('owner@local.test');

    $this->actingAs($user)->postJson(route('bot.ask'), ['question' => 'bantuan'])->assertOk()->assertJsonPath('can_explain', false);

    config(['ai.insights.enabled' => false]);
    $this->actingAs($user)->postJson(route('bot.ask'), ['question' => 'status '.NATURAL_CODE])->assertOk()->assertJsonPath('can_explain', false);

    Http::assertNothingSent();
});

test('auto_explain follows the auto flag and the answer length, and never applies to non-data answers', function () {
    $user = User::factory()->create(['role' => 'Staff', 'email' => 'owner@local.test']);
    naturalTrial('owner@local.test');
    $ask = fn (string $q) => $this->actingAs($user)->postJson(route('bot.ask'), ['question' => $q]);

    config(['ai.bot_natural.auto' => true, 'ai.bot_natural.auto_max_chars' => 700]);
    $ask('status '.NATURAL_CODE)->assertOk()->assertJsonPath('can_explain', true)->assertJsonPath('auto_explain', true);

    config(['ai.bot_natural.auto' => false]);
    $ask('status '.NATURAL_CODE)->assertOk()->assertJsonPath('can_explain', true)->assertJsonPath('auto_explain', false);

    config(['ai.bot_natural.auto' => true, 'ai.bot_natural.auto_max_chars' => 5]);
    $ask('status '.NATURAL_CODE)->assertOk()->assertJsonPath('can_explain', true)->assertJsonPath('auto_explain', false);

    config(['ai.bot_natural.auto_max_chars' => 700]);
    $ask('halo')->assertOk()->assertJsonPath('can_explain', false)->assertJsonPath('auto_explain', false);
});
