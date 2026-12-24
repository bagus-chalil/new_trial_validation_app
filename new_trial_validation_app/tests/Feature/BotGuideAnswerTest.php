<?php

use App\Models\AiBotInteraction;
use App\Models\User;
use App\Services\Ai\Bot\IntentRecognizer;
use App\Services\Ai\InsightClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** @param  list<string>  $slugs */
function fakeGuidePick(array $slugs, float $confidence = 0.9): void
{
    Http::fake([
        '*/api/insights/guide' => Http::response(['status' => 'OK', 'guides' => $slugs, 'confidence' => $confidence]),
        '*/api/insights/summarize' => Http::response(['status' => 'OK', 'text' => "Silakan:\n1. Buka menu.\n2. Klik tombolnya."]),
        '*' => Http::response([], 500),
    ]);
}

beforeEach(function () {
    config(['ai.insights.enabled' => true, 'ai.bot_natural.enabled' => true, 'ai.bot_natural.auto' => true, 'ai.insights.base_url' => 'http://vision.test']);
    Cache::flush();
});

test('"cara menambahkan customer gmn ?" is answered with the steps, even when the AI is off', function () {
    config(['ai.insights.enabled' => false]);
    Http::fake();
    $admin = User::factory()->create(['role' => 'Admin']);

    $response = $this->actingAs($admin)->postJson(route('bot.ask'), ['question' => 'cara menambahkan customer gmn ?'])
        ->assertOk()
        ->assertJsonPath('intent', 'how_to')
        ->assertJsonPath('context.guide', 'add_customer');

    expect($response->json('text'))->toContain('1. Buka menu Master Data > Customer & Brand.')->not->toContain(__('ai.guide.no_access'));
    expect(collect($response->json('follow_ups'))->firstWhere('type', 'form')['form'])->toBe('add_customer');
    expect(AiBotInteraction::findOrFail($response->json('id')))->matched->toBeTrue()->intent->toBe('how_to');
    Http::assertNothingSent();
});

test('without access the answer says so, names who can, and offers no form', function () {
    config(['ai.insights.enabled' => false]);
    $staff = User::factory()->create(['role' => 'Staff', 'department' => 'PROD']);

    foreach (['cara menambahkan customer gmn ?', 'tolong tambahkan customer PT Maju'] as $question) {
        $response = $this->actingAs($staff)->postJson(route('bot.ask'), ['question' => $question])->assertOk()->assertJsonPath('intent', 'how_to');
        expect($response->json('text'))->toContain(__('ai.guide.no_access'))->toContain('QA, PRNI, dan Admin');
        expect(array_column($response->json('follow_ups'), 'type'))->not->toContain('form')->not->toContain('link');
    }
});

test('a loosely worded question is picked by the AI from titles only, then answered from that guide', function () {
    fakeGuidePick(['approve']);
    $user = User::factory()->create(['role' => 'Staff', 'name' => 'Rahasia Sekali']);

    $response = $this->actingAs($user)->postJson(route('bot.ask'), ['question' => 'siapa yang boleh approve trial'])
        ->assertOk()->assertJsonPath('intent', 'how_to')->assertJsonPath('context.guide', 'approve')->assertJsonPath('auto_explain', true);

    $this->postJson(route('bot.explain', $response->json('id')))->assertOk()
        ->assertJsonPath('ok', true)->assertJsonPath('text', "Silakan:\n1. Buka menu.\n2. Klik tombolnya.");

    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/guide') && ! str_contains($r->body(), 'Rahasia') && ! str_contains($r->body(), $user->email));
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/summarize') && $r['kind'] === InsightClient::KIND_GUIDE_ANSWER);
});

test('an unknown guide name from the AI is ignored', function () {
    fakeGuidePick(['drop_all_tables']);

    $this->actingAs(User::factory()->create(['role' => 'Staff']))->postJson(route('bot.ask'), ['question' => 'cara pesan makan siang di kantin gmn'])
        ->assertOk()->assertJsonPath('intent', 'unknown')->assertJsonPath('text', __('ai.guide.choose'))->assertJsonCount(5, 'suggestions');
});

test('"siapa yang boleh?" stays with the guide shown before and keeps its question', function () {
    fakeGuidePick(['trial_edit_locked']);

    $this->actingAs(User::factory()->create(['role' => 'Admin']))->postJson(route('bot.ask'), [
        'question' => 'siapa yang boleh?',
        'context' => ['guide' => 'add_customer', 'guide_question' => 'cara menambah customer'],
    ])->assertOk()->assertJsonPath('context.guide', 'add_customer')->assertJsonPath('context.guide_question', 'cara menambah customer');

    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/guide') && str_contains((string) $r['previous'], 'Menambah customer'));
});

test('questions about data and about one record never go to the manual', function (string $question) {
    Http::fake(['*' => Http::response([], 500)]);

    $intent = $this->actingAs(User::factory()->create(['role' => 'Admin']))->postJson(route('bot.ask'), ['question' => $question])->assertOk()->json('intent');

    expect($intent)->not->toBe(IntentRecognizer::INTENT_HOW_TO)->not->toBe(IntentRecognizer::INTENT_START_FORM);
})->with([
    'Berapa trial yang sedang In Review?',
    'daftar customer',
    'Kenapa TRIAL-20260914-124439-QF1D NOT OK?',
    'tampilkan trial saya yang masih Draft',
    'apa tugas saya hari ini?',
]);

test('the manual texts for the chat exist in every language', function () {
    foreach (['ai', 'bot_form'] as $file) {
        $keys = fn (string $locale) => array_keys(Arr::dot(require lang_path("$locale/$file.php")));
        expect($keys('en'))->toEqualCanonicalizing($keys('id'))->and($keys('ko'))->toEqualCanonicalizing($keys('id'));
    }
});
