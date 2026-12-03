<?php

use App\Models\MasterOption;
use App\Models\Trial;
use App\Models\User;

/**
 * Opt-in smoke test against a REAL Vision Service + Ollama (never part of the normal run):
 *   BOT_LIVE_OLLAMA=1 VISION_SERVICE_URL=http://127.0.0.1:8000 php artisan test tests/Feature/BotLlmRouteLiveTest.php
 * Runs on the isolated sqlite test DB, so nothing local or shared is written.
 */
beforeEach(function () {
    if (! getenv('BOT_LIVE_OLLAMA')) {
        $this->markTestSkipped('Set BOT_LIVE_OLLAMA=1 (and run the Vision Service + Ollama) to run this.');
    }

    config([
        'ai.insights.enabled' => true,
        'ai.bot_route.enabled' => true,
        'ai.insights.base_url' => getenv('VISION_SERVICE_URL') ?: 'http://127.0.0.1:8000',
        'ai.bot_route.timeout' => 120,
        'ai.bot_route.per_minute' => 100,
    ]);

    MasterOption::create(['type' => 'product_type', 'name' => 'Tube', 'is_active' => true]);
    Trial::create([
        'trial_code' => 'TRIAL-20260101-000000-LIVE', 'product_name' => 'Live Product', 'product_type' => 'Tube',
        'progress_status' => 'Ready for Approval', 'current_step' => 'Approval', 'revision_no' => 0, 'created_by' => 'owner@local.test',
    ]);
});

test('real Ollama routes id/en/ko questions the rules cannot place', function (string $locale, string $question, string $intent) {
    $user = User::factory()->create(['role' => 'Admin']);
    app()->setLocale($locale);

    $response = $this->actingAs($user)->withCookie('locale', $locale)->postJson(route('bot.ask'), ['question' => $question])->assertOk();

    expect($response->json('interpreted_by_ai'))->toBeTrue()
        ->and($response->json('intent'))->toBe($intent);
})->with([
    'id waiting approval' => ['id', 'produk tube mana yang lagi antri buat disahkan manajer?', 'trials_by_status'],
    'id stuck' => ['id', 'yang sudah sekitar 21 hari belum ada kemajuan itu apa saja?', 'stuck_trials'],
    'en waiting sign-off' => ['en', 'which tube trials are waiting on the manager sign-off', 'trials_by_status'],
    'en weighing' => ['en', 'how heavy should filling be for tube', 'weighing_norm'],
    'ko stuck' => ['ko', '일주일 넘게 멈춘 건 뭐가 있어?', 'stuck_trials'],
    'id ipc without im' => ['id', 'ada produk yang lagi diproduksi padahal instruksi mutunya belum berlaku?', 'ipc_without_im'],
    'id fg readiness' => ['id', 'produk 605705010 sudah layak diproduksi belum ya?', 'fg_readiness'],
    'en quality overview' => ['en', 'how is our product pipeline doing from PIE through IPC right now?', 'quality_overview'],
    'ko fg readiness' => ['ko', '605705010 제품 어디까지 진행됐어?', 'fg_readiness'],
]);

test('real Ollama leaves off-topic and write-like questions unknown', function (string $question) {
    $user = User::factory()->create(['role' => 'Admin']);

    $this->actingAs($user)->postJson(route('bot.ask'), ['question' => $question])
        ->assertOk()->assertJsonPath('interpreted_by_ai', false)->assertJsonPath('intent', 'unknown');
})->with([
    'off topic id' => 'siapa presiden indonesia',
    'off topic en' => 'what is the weather today',
    'off topic ko' => '오늘 점심 뭐 먹지',
]);
