<?php

use App\Models\AiBotInteraction;
use App\Models\MasterOption;
use App\Models\Trial;
use App\Models\User;
use App\Services\Ai\Bot\Data\DataCatalog;
use App\Services\Ai\Bot\Data\DataPlan;
use App\Services\Ai\Bot\Data\DataQueryRunner;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** The rules alone would answer this with a plain trial count. */
const DATA_QUESTION = 'berapa trial per jenis kemasan tahun ini?';

function dataPlan(array $overrides = []): array
{
    return [...[
        'dataset' => 'trials', 'measure' => 'count', 'group_by' => ['product_type'], 'filters' => [],
        'period' => 'all', 'sort' => 'desc', 'limit' => 10, 'confidence' => 0.95,
    ], ...$overrides];
}

function fakePlanner(array $plan): void
{
    Http::fake([
        '*/api/insights/query' => Http::response(['status' => 'OK', 'plan' => $plan]),
        '*/api/insights/route' => Http::response(['status' => 'OK', 'intent' => 'data_query', 'params' => [], 'confidence' => 0.95]),
    ]);
}

function dataTrial(string $code, string $type, string $status, string $owner = 'other@local.test'): Trial
{
    return Trial::create([
        'trial_code' => $code, 'product_name' => 'Secret '.$code, 'product_type' => $type,
        'progress_status' => $status, 'current_step' => 'Validation', 'revision_no' => 0, 'created_by' => $owner,
    ]);
}

beforeEach(function () {
    config([
        'ai.insights.enabled' => true, 'ai.bot_route.enabled' => true, 'ai.bot_data.enabled' => true,
        'ai.insights.base_url' => 'http://vision.test',
    ]);
    Cache::flush();
    foreach (['Tube', 'Jar'] as $type) {
        MasterOption::create(['type' => 'product_type', 'name' => $type, 'is_active' => true]);
    }
});

test('a data question is answered from the database as clickable bars', function () {
    fakePlanner(dataPlan());
    dataTrial('TRIAL-20260101-000000-DQ01', 'Tube', 'Approved');
    dataTrial('TRIAL-20260101-000000-DQ02', 'Tube', 'Approved');
    dataTrial('TRIAL-20260101-000000-DQ03', 'Jar', 'Approved');
    $user = User::factory()->create(['role' => 'Staff']);

    $response = $this->actingAs($user)->postJson(route('bot.ask'), ['question' => DATA_QUESTION])
        ->assertOk()->assertJsonPath('intent', 'data_query')->assertJsonPath('interpreted_by_ai', true)
        ->assertJsonPath('table.kind', 'bars')
        ->assertJsonPath('table.rows.0.label', 'Tube')->assertJsonPath('table.rows.0.share', 100)
        ->assertJsonPath('table.rows.1.label', 'Jar')->assertJsonPath('table.rows.1.share', 50);

    // Clicking a bar asks a question whose plan is already known: no second AI call.
    $sent = count(Http::recorded());
    $this->actingAs($user)->postJson(route('bot.ask'), ['question' => $response->json('table.rows.0.ask')])
        ->assertOk()->assertJsonPath('intent', 'data_query')->assertJsonPath('interpreted_by_ai', false);
    expect(Http::recorded())->toHaveCount($sent);
});

test('the AI gets names of fields only, never records or the asker', function () {
    fakePlanner(dataPlan());
    dataTrial('TRIAL-20260101-000000-DQ04', 'Tube', 'Approved');
    $user = User::factory()->create(['role' => 'Staff', 'name' => 'Rahasia Orang', 'email' => 'rahasia@local.test']);

    $this->actingAs($user)->postJson(route('bot.ask'), ['question' => DATA_QUESTION.' punya rahasia@local.test'])->assertOk();

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $r) => ! str_contains($r->body(), 'DQ04') && ! str_contains($r->body(), 'rahasia@local.test') && ! str_contains($r->body(), 'Rahasia Orang'));
});

test('counts respect who may see what: a foreign draft is invisible', function () {
    dataTrial('TRIAL-20260101-000000-DQ05', 'Tube', 'Draft', 'owner@local.test');
    dataTrial('TRIAL-20260101-000000-DQ06', 'Tube', 'Approved', 'owner@local.test');
    $plan = app(DataPlan::class)->clean(dataPlan(['group_by' => []]));
    $list = app(DataPlan::class)->clean(dataPlan(['measure' => 'list', 'group_by' => []]));

    $see = fn (User $u) => json_encode([app(DataQueryRunner::class)->run($u, $plan), app(DataQueryRunner::class)->run($u, $list)]);

    expect($see(User::factory()->create(['role' => 'Viewer', 'department' => 'QAC'])))->not->toContain('DQ05')->toContain('DQ06')
        ->and($see(User::factory()->create(['role' => 'Staff', 'email' => 'owner@local.test'])))->toContain('DQ05');
});

test('a plan outside the catalog is refused as a whole', function (array $bad) {
    expect(app(DataPlan::class)->clean(dataPlan($bad)))->toBeNull();
})->with([
    'unknown dataset' => [['dataset' => 'users']],
    'unknown measure' => [['measure' => 'password_hash']],
    'people as a dimension' => [['group_by' => ['created_by']]],
    'SQL as a dimension' => [['group_by' => ['1; drop table users']]],
    'unknown filter' => [['filters' => ['email' => 'x']]],
    'value not on the list' => [['filters' => ['status' => 'Bogus']]],
    'bad period' => [['period' => 'whenever']],
    'planner had to drop something' => [['dropped' => ['filters.x']]],
]);

test('every dataset of the catalog can be counted, listed and grouped without an error', function () {
    $user = User::factory()->create(['role' => 'Admin']);
    $plans = app(DataPlan::class);
    foreach (app(DataCatalog::class)->datasets() as $name => $ds) {
        foreach ([...array_keys($ds['measures']), 'list'] as $measure) {
            $plan = $plans->clean(dataPlan(['dataset' => $name, 'measure' => $measure, 'group_by' => []]));
            expect($plan)->not->toBeNull("$name.$measure");
            app(DataQueryRunner::class)->run($user, $plan);
        }
    }
});

test('without the AI the rules still answer, and nothing breaks', function (int $status) {
    Http::fake(['*' => Http::response(['detail' => 'x'], $status)]);
    $user = User::factory()->create(['role' => 'Staff']);

    $this->actingAs($user)->postJson(route('bot.ask'), ['question' => DATA_QUESTION])
        ->assertOk()->assertJsonPath('intent', 'trials_by_status')->assertJsonPath('table', null);
})->with([500, 404]);

test('a follow-up sends the previous question along', function () {
    fakePlanner(dataPlan(['period' => 'last_month']));
    dataTrial('TRIAL-20260101-000000-DQ07', 'Tube', 'Approved');
    $user = User::factory()->create(['role' => 'Staff']);

    $this->actingAs($user)->postJson(route('bot.ask'), [
        'question' => 'kalau bulan lalu?', 'context' => ['data_question' => 'Jumlah trial per Jenis kemasan'],
    ])->assertOk()->assertJsonPath('intent', 'data_query');

    Http::assertSent(fn (Request $r) => str_contains((string) $r['question'], 'Jumlah trial per Jenis kemasan'));
});

test('the understood plan is logged as study material', function () {
    fakePlanner(dataPlan());
    dataTrial('TRIAL-20260101-000000-DQ08', 'Tube', 'Approved');

    $id = $this->actingAs(User::factory()->create(['role' => 'Staff']))->postJson(route('bot.ask'), ['question' => DATA_QUESTION])->json('id');

    $row = AiBotInteraction::findOrFail($id);
    expect($row->routed_intent)->toBe('data_query')->and($row->plan['dataset'])->toBe('trials')->and($row->plan)->not->toHaveKey('confidence');
});
