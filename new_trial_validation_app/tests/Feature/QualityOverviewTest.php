<?php

use App\Models\Product;
use App\Models\User;
use App\Models\ValidationCase;
use App\Models\ValidationFeedbackLoop;
use App\Services\Validation\QualityOverview;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Quality Overview: one derived, read-only screen over PIE / Trial / IM / IPC plus an optional AI
 * reading that only rewrites the computed facts.
 */

beforeEach(function () {
    // IPC unreachable: the overview must still render and never read the developer's real ipc_system.
    config(['database.connections.ipc_system' => ['driver' => 'sqlite', 'database' => '/nonexistent/dir/ipc.sqlite', 'prefix' => '']]);
    DB::purge('ipc_system');
});

function qoAdmin(): User
{
    return User::factory()->create(['role' => 'Admin', 'department' => 'PIE']);
}

function qoCase(string $fg): ValidationCase
{
    $product = Product::create(['product_name' => 'Overview Cream '.$fg, 'finish_good_code' => $fg]);
    $product->is_active = true;
    $product->save();

    return ValidationCase::create([
        'case_no' => 'VAL-NPD-2612-'.str_pad((string) (ValidationCase::count() + 1), 3, '0', STR_PAD_LEFT),
        'case_type' => 'NPD',
        'period' => '2612',
        'seq' => ValidationCase::count() + 1,
        'product_id' => $product->id,
        'product_name' => $product->product_name,
        'source' => 'test',
    ]);
}

test('overview page renders the derived structure for an admin', function () {
    config(['ai.insights.enabled' => false]);
    qoCase('FG-QO-1');

    $this->actingAs(qoAdmin())
        ->get('/validation/overview')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('validation/overview/index')
            ->where('overview.cards.tracked', 1)
            ->has('overview.stages.pie')
            ->has('overview.stages.ipc')
            ->has('overview.health.flow', 4)
            ->where('overview.ipcAvailable', false)
            ->where('aiEnabled', false));
});

test('overview requires a login', function () {
    $this->get('/validation/overview')->assertRedirect();
});

test('an open feedback loop shows up under attention', function () {
    $case = qoCase('FG-QO-2');
    $this->actingAs(qoAdmin())->post(route('journey.loops.store', $case), ['trigger_type' => 'manual'])->assertRedirect();
    expect(ValidationFeedbackLoop::count())->toBe(1);

    $overview = app(QualityOverview::class)->build(qoAdmin());

    $keys = array_column($overview['attention'], 'key');
    expect($overview['extra']['loops_open'])->toBeGreaterThanOrEqual(1)
        ->and($keys)->toContain('loop_open');
});

test('facts are plain sentences without people names', function () {
    qoCase('FG-QO-3');
    $service = app(QualityOverview::class);
    $facts = $service->facts($service->build(qoAdmin()));

    expect($facts)->not->toBeEmpty()
        ->and(implode(' ', $facts))->toContain('1');
    foreach ($facts as $fact) {
        expect($fact)->toBeString()->not->toContain('@');
    }
});

test('ai summary is hidden (404) while insights are disabled', function () {
    config(['ai.insights.enabled' => false]);

    $this->actingAs(qoAdmin())->postJson('/validation/overview/summary')->assertNotFound();
});

test('ai summary sends only the facts and the kind to the vision service and caches the answer', function () {
    config(['ai.insights.enabled' => true, 'ai.insights.base_url' => 'http://vision.test']);
    Cache::flush();
    qoCase('FG-QO-4');

    Http::fake(['vision.test/*' => Http::response(['status' => 'OK', 'text' => 'Ringkasan uji.'], 200)]);

    $user = qoAdmin();
    $this->actingAs($user)->postJson('/validation/overview/summary')
        ->assertOk()->assertJson(['ok' => true, 'text' => 'Ringkasan uji.']);

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/insights/summarize')
        && $request['kind'] === 'quality_overview'
        && is_array($request['facts'])
        && ! isset($request['prompt']));

    // Same data again: served from cache, no second HTTP call.
    $this->actingAs($user)->postJson('/validation/overview/summary')
        ->assertOk()->assertJson(['ok' => true, 'cached' => true]);
    Http::assertSentCount(1);
});

test('an unreachable vision service falls back with a readable error', function () {
    config(['ai.insights.enabled' => true, 'ai.insights.base_url' => 'http://vision.test']);
    Cache::flush();

    Http::fake(['vision.test/*' => Http::response('', 500)]);

    $this->actingAs(qoAdmin())->postJson('/validation/overview/summary')
        ->assertOk()->assertJson(['ok' => false]);
});
