<?php

use App\Models\AiBotInteraction;
use App\Models\MasterOption;
use App\Models\Trial;
use App\Models\User;
use App\Services\Ai\Bot\BotLlmRouter;
use App\Services\Ai\Bot\IntentRecognizer;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

/** A question the rule-based recognizer cannot place (checked in the first test). */
const ROUTE_QUESTION = 'gimana nasibnya produk yang barusan kita coba kemarin?';

function fakeRoute(array|string $payload, int $status = 200): void
{
    Http::fake([
        '*/api/insights/route' => Http::response(
            is_array($payload) ? array_merge(['status' => 'OK', 'confidence' => 0.9, 'params' => []], $payload) : $payload,
            $status,
        ),
        // The manual is looked at first ("gimana ...") and has nothing on it.
        '*/api/insights/guide' => Http::response(['status' => 'OK', 'guides' => [], 'confidence' => 0]),
    ]);
}

function routeCalls(): int
{
    return Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/route'))->count();
}

beforeEach(function () {
    config([
        'ai.insights.enabled' => true,
        'ai.bot_route.enabled' => true,
        'ai.insights.base_url' => 'http://vision.test',
    ]);
    Cache::flush();
    RateLimiter::clear('bot-route:user:1');

    MasterOption::create(['type' => 'product_type', 'name' => 'Tube', 'is_active' => true]);
});

test('the router is bypassed when the rules already understand the question', function () {
    Http::fake();
    $user = User::factory()->create(['role' => 'Staff']);

    $this->actingAs($user)->postJson(route('bot.ask'), ['question' => 'tugas saya'])
        ->assertOk()->assertJsonPath('intent', 'my_queue')->assertJsonPath('interpreted_by_ai', false);

    Http::assertNothingSent();
});

test('the sample question really is unknown to the rules', function () {
    Http::fake(['*' => Http::response([], 500)]);
    $user = User::factory()->create(['role' => 'Staff']);

    $this->actingAs($user)->postJson(route('bot.ask'), ['question' => ROUTE_QUESTION])
        ->assertOk()->assertJsonPath('intent', 'unknown')->assertJsonPath('interpreted_by_ai', false);
});

test('an unknown question is routed to a validated intent and answered by the normal read-only tool', function () {
    fakeRoute(['intent' => 'trials_by_status', 'params' => ['status' => 'draft', 'product_type' => 'tube', 'evil' => 'x']]);
    $user = User::factory()->create(['role' => 'Staff', 'email' => 'owner@local.test']);
    Trial::create([
        'trial_code' => 'TRIAL-20260101-000000-RT01', 'product_name' => 'Routed Product', 'product_type' => 'Tube',
        'progress_status' => 'Draft', 'current_step' => 'Validation', 'revision_no' => 0, 'created_by' => 'owner@local.test',
    ]);

    $response = $this->actingAs($user)->postJson(route('bot.ask'), ['question' => ROUTE_QUESTION])
        ->assertOk()
        ->assertJsonPath('intent', 'trials_by_status')
        ->assertJsonPath('interpreted_by_ai', true);

    expect(collect($response->json('trials'))->pluck('trial_code')->all())->toBe(['TRIAL-20260101-000000-RT01']);

    // The row stays in the backlog (matched = false) but records what the AI understood.
    $row = AiBotInteraction::findOrFail($response->json('id'));
    expect($row->matched)->toBeFalse()->and($row->intent)->toBeNull()->and($row->routed_intent)->toBe('trials_by_status');

    // Only the closed catalog, the masked question and product types leave the app; no user data.
    Http::assertSent(function (Request $request) {
        $body = $request->data();

        return str_ends_with($request->url(), '/api/insights/route')
            && $body['question'] === ROUTE_QUESTION
            && $body['product_types'] === ['Tube']
            && collect($body['intents'])->pluck('name')->contains('trials_by_status')
            && ! collect($body['intents'])->pluck('name')->contains('help');
    });
});

test('emails are masked before the question leaves the app', function () {
    fakeRoute(['intent' => 'none']);
    $user = User::factory()->create(['role' => 'Staff']);

    $this->actingAs($user)->postJson(route('bot.ask'), ['question' => 'gimana nasib kerjaan budi.santoso@cosmax.com kemarin'])->assertOk();

    Http::assertSent(fn (Request $request) => str_contains($request->data()['question'], '[email]')
        && ! str_contains($request->data()['question'], 'budi.santoso'));
});

test('a miss, low confidence, an invented intent or missing required params all stay unknown', function (array $payload) {
    fakeRoute($payload);
    $user = User::factory()->create(['role' => 'Staff']);

    $this->actingAs($user)->postJson(route('bot.ask'), ['question' => ROUTE_QUESTION])
        ->assertOk()
        ->assertJsonPath('intent', 'unknown')
        ->assertJsonPath('interpreted_by_ai', false);
})->with([
    'none' => [['intent' => 'none']],
    'low confidence' => [['intent' => 'summary', 'confidence' => 0.3]],
    'invented intent' => [['intent' => 'delete_trial']],
    'write-like intent' => [['intent' => 'help']],
    'status without a code' => [['intent' => 'trial_status', 'params' => []]],
    'malformed code' => [['intent' => 'trial_status', 'params' => ['trial_code' => '1; DROP TABLE users']]],
    'weighing missing section' => [['intent' => 'weighing_norm', 'params' => ['product_type' => 'Tube']]],
]);

test('it falls back quietly when the Vision Service is down, outdated or the feature is off', function () {
    $user = User::factory()->create(['role' => 'Staff']);

    Http::fake(['*' => Http::response('boom', 503)]);
    $this->actingAs($user)->postJson(route('bot.ask'), ['question' => ROUTE_QUESTION])->assertOk()->assertJsonPath('intent', 'unknown');

    Cache::flush();
    Http::fake(['*' => Http::response('nope', 404)]);
    $this->actingAs($user)->postJson(route('bot.ask'), ['question' => ROUTE_QUESTION])->assertOk()->assertJsonPath('intent', 'unknown');

    config(['ai.insights.enabled' => false]);
    Http::fake();
    $this->actingAs($user)->postJson(route('bot.ask'), ['question' => ROUTE_QUESTION])->assertOk()->assertJsonPath('intent', 'unknown');
    Http::assertNothingSent();
});

test('a repeated question is served from cache and the per-user rate limit applies', function () {
    fakeRoute(['intent' => 'summary']);
    $user = User::factory()->create(['role' => 'Staff']);
    RateLimiter::clear('bot-route:user:'.$user->id);

    $this->actingAs($user)->postJson(route('bot.ask'), ['question' => ROUTE_QUESTION])->assertJsonPath('interpreted_by_ai', true);
    $this->travel(11)->seconds(); // outside the 10 s duplicate-log window
    $this->actingAs($user)->postJson(route('bot.ask'), ['question' => ROUTE_QUESTION])->assertJsonPath('interpreted_by_ai', true);
    expect(routeCalls())->toBe(1);

    config(['ai.bot_route.per_minute' => 2]);
    RateLimiter::clear('bot-route:user:'.$user->id);
    foreach (['pertanyaan satu yang aneh', 'pertanyaan dua yang aneh', 'pertanyaan tiga yang aneh'] as $q) {
        $this->actingAs($user)->postJson(route('bot.ask'), ['question' => $q])->assertOk();
    }
    // 1 earlier + 2 allowed by the limiter; the third new question never reached the service.
    expect(routeCalls())->toBe(3);
});

test('the router cannot be used to read trials the user may not see', function (array $payload) {
    fakeRoute($payload);
    DB::table('trials_header')->insert(['trial_code' => 'TRIAL-20260101-000000-SEC1', 'product_name' => 'SECRETPRODUCT-ROUTE', 'product_type' => 'Tube',
        'progress_status' => 'Draft', 'current_step' => 'Validation', 'revision_no' => 0, 'created_by' => 'owner-secret@local.test']);
    DB::table('trials_header')->insert(['trial_code' => 'TRIAL-20260101-000000-SEC2', 'product_name' => 'SECRETPRODUCT-DELETED', 'product_type' => 'Tube',
        'progress_status' => 'In Review', 'current_step' => 'Review', 'revision_no' => 0, 'created_by' => 'owner-secret@local.test', 'deleted_at' => now()]);
    $stranger = User::factory()->create(['role' => 'Staff', 'email' => 'stranger@local.test']);

    $json = $this->actingAs($stranger)->postJson(route('bot.ask'), ['question' => ROUTE_QUESTION])->assertOk()->json();
    $body = json_encode($json, JSON_UNESCAPED_UNICODE);

    // The answer may echo a code/keyword the asker supplied, but never a hidden trial's data.
    expect($json['trials'])->toBe([])
        ->and($body)->not->toContain('SECRETPRODUCT-')->not->toContain('owner-secret');
})->with([
    'status of a hidden draft' => [['intent' => 'trial_status', 'params' => ['trial_code' => 'TRIAL-20260101-000000-SEC1']]],
    'status of a deleted trial' => [['intent' => 'trial_status', 'params' => ['trial_code' => 'TRIAL-20260101-000000-SEC2']]],
    'not ok of a hidden draft' => [['intent' => 'trial_not_ok', 'params' => ['trial_code' => 'TRIAL-20260101-000000-SEC1']]],
    'reviews of a hidden draft' => [['intent' => 'trial_reviews', 'params' => ['trial_code' => 'TRIAL-20260101-000000-SEC1']]],
    'search by secret keyword' => [['intent' => 'search_trials', 'params' => ['keyword' => 'SECRETPRODUCT']]],
    'draft list' => [['intent' => 'trials_by_status', 'params' => ['status' => 'Draft', 'product_type' => 'Tube']]],
    'latest' => [['intent' => 'latest_trials', 'params' => ['limit' => 10]]],
    'stuck' => [['intent' => 'stuck_trials', 'params' => ['days' => 1]]],
    'summary' => [['intent' => 'summary']],
]);

test('validate() keeps only allow-listed, correctly typed params', function () {
    $router = app(BotLlmRouter::class);

    expect($router->validate('latest_trials', ['status' => 'in review', 'limit' => '99', 'product_type' => 'Rocket', 'x' => 1], 0.9, ['Tube']))
        ->toBe(['intent' => 'latest_trials', 'params' => ['status' => 'In Review', 'limit' => 10]])
        ->and($router->validate('stuck_trials', ['days' => 0], 1.0, []))->toBe(['intent' => 'stuck_trials', 'params' => ['days' => 1]])
        ->and($router->validate('trial_status', ['trial_code' => ' trial-20260101-000000-ab12 '], 1.0, []))
        ->toBe(['intent' => 'trial_status', 'params' => ['trial_code' => 'TRIAL-20260101-000000-AB12']])
        ->and($router->validate('fg_readiness', ['fg_code' => ' 605705010 '], 1.0, []))->toBe(['intent' => 'fg_readiness', 'params' => ['fg_code' => '605705010']])
        ->and($router->validate('fg_readiness', ['fg_code' => '12; DROP'], 1.0, []))->toBeNull()
        ->and($router->validate('quality_overview', [], 1.0, []))->toBe(['intent' => 'quality_overview', 'params' => []])
        ->and($router->validate('how_to', ['topic' => 'x'], 1.0, []))->toBe(['intent' => 'how_to', 'params' => []])
        ->and($router->validate('start_form', [], 1.0, []))->toBeNull()
        ->and($router->validate(null, [], 1.0, []))->toBeNull();
});

test('every catalog intent is a real recognizer intent the controller can fetch', function () {
    $known = (new ReflectionClass(IntentRecognizer::class))->getConstants();

    foreach (app(BotLlmRouter::class)->intents() as $intent) {
        expect(in_array($intent, $known, true))->toBeTrue("catalog intent {$intent} is not a recognizer intent");
    }
});
