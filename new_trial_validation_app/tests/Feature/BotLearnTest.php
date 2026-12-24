<?php

use App\Models\AiBotAlias;
use App\Models\AiBotInteraction;
use App\Models\AiBotMemory;
use App\Models\MasterOption;
use App\Models\User;
use App\Services\Ai\Bot\BotLearner;
use App\Services\Ai\Bot\BotMemory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

const LEARN_QUESTION = 'kemasan mana yang paling laris dicoba';

function learnPlan(array $o = []): array
{
    return [...['dataset' => 'trials', 'measure' => 'count', 'group_by' => ['product_type'], 'filters' => [], 'period' => 'all', 'sort' => 'desc', 'limit' => 10], ...$o];
}

/** A question the AI understood during the day. */
function asked(string $question, ?int $feedback = null, ?array $plan = null, array $more = []): AiBotInteraction
{
    $row = new AiBotInteraction;
    $row->forceFill([...[
        'locale' => 'id', 'question' => $question,
        'intent' => null, 'matched' => false, 'routed_intent' => 'data_query', 'plan' => $plan ?? learnPlan(),
        'answer_summary' => 'x', 'feedback' => $feedback, 'created_at' => now(),
    ], ...$more])->save();

    return $row;
}

beforeEach(function () {
    config(['ai.insights.enabled' => true, 'ai.bot_route.enabled' => true, 'ai.bot_data.enabled' => true, 'ai.insights.base_url' => 'http://vision.test']);
    Cache::flush();
    MasterOption::create(['type' => 'product_type', 'name' => 'Tube', 'is_active' => true]);
});

test('a reading that proved itself is remembered and then answered without the AI', function () {
    Http::fake();
    asked(LEARN_QUESTION, 1);

    $this->artisan('ai:bot-learn', ['--study' => 0])->assertSuccessful();

    $memory = AiBotMemory::sole();
    expect($memory->source)->toBe('upvote')->and($memory->status)->toBe('active')->and($memory->params['group_by'])->toBe(['product_type']);

    $this->actingAs(User::factory()->create(['role' => 'Staff']))
        ->postJson(route('bot.ask'), ['question' => strtoupper(LEARN_QUESTION).'?'])
        ->assertOk()->assertJsonPath('intent', 'data_query');
    Http::assertNothingSent();
    expect($memory->fresh()->used_count)->toBe(1);
});

test('one unrated reading, a disliked one, or two different readings teach nothing', function (Closure $given) {
    $given();
    $this->artisan('ai:bot-learn', ['--study' => 0])->assertSuccessful();
    expect(AiBotMemory::count())->toBe(0);
})->with([
    'once, unrated' => [fn () => asked(LEARN_QUESTION)],
    'twice on one day (cached reading)' => [fn () => [asked(LEARN_QUESTION), asked(LEARN_QUESTION)]],
    'disliked' => [fn () => [asked(LEARN_QUESTION), asked(LEARN_QUESTION, -1)]],
    'read differently' => [fn () => [asked(LEARN_QUESTION), asked(LEARN_QUESTION, null, learnPlan(['group_by' => ['status']]))]],
    'a follow-up' => [fn () => asked('kalau jenis kemasan bulan lalu', 1)],
    'about one record' => [fn () => asked('mesin untuk TRIAL-20260101-000000-AB12 apa', 1)],
]);

test('the same reading on two days is enough, and running again changes nothing', function () {
    asked(LEARN_QUESTION, null, null, ['created_at' => now()->subDay()]);
    asked(LEARN_QUESTION);
    $this->artisan('ai:bot-learn', ['--study' => 0])->assertSuccessful();
    $this->artisan('ai:bot-learn', ['--study' => 0])->assertSuccessful();

    expect(AiBotMemory::sole()->source)->toBe('repeat');
});

test('a thumbs down on a remembered answer makes the bot forget it at once', function () {
    Http::fake(['*' => Http::response([], 500)]);
    asked(LEARN_QUESTION, 1);
    app(BotLearner::class)->learn(0);
    $user = User::factory()->create(['role' => 'Staff']);

    $id = $this->actingAs($user)->postJson(route('bot.ask'), ['question' => LEARN_QUESTION])->assertJsonPath('intent', 'data_query')->json('id');
    $this->actingAs($user)->postJson(route('bot.rate', $id), ['feedback' => -1])->assertOk();

    expect(AiBotMemory::sole()->status)->toBe('revoked');
    $this->actingAs($user)->postJson(route('bot.ask'), ['question' => LEARN_QUESTION])->assertOk()->assertJsonPath('intent', 'unknown');
});

test('at night the AI studies what nobody could answer, with masked text', function () {
    Http::fake([
        '*/api/insights/route' => Http::response(['status' => 'OK', 'intent' => 'data_query', 'params' => [], 'confidence' => 0.97]),
        '*/api/insights/query' => Http::response(['status' => 'OK', 'plan' => [...learnPlan(), 'confidence' => 0.97]]),
    ]);
    asked(LEARN_QUESTION.' budi@local.test', null, null, ['routed_intent' => null, 'plan' => null]);

    $this->artisan('ai:bot-learn')->assertSuccessful();

    expect(AiBotMemory::sole()->source)->toBe('nightly')->and(AiBotMemory::sole()->question)->not->toContain('budi@local.test');
    Http::assertSent(fn (Request $r) => ! str_contains($r->body(), 'budi@local.test'));
});

test('an unsure or unreachable AI teaches nothing', function (array $body, int $status) {
    Http::fake(['*' => Http::response($body, $status)]);
    asked(LEARN_QUESTION, null, null, ['routed_intent' => null, 'plan' => null]);

    $this->artisan('ai:bot-learn')->assertSuccessful();
    expect(AiBotMemory::count())->toBe(0);
})->with([
    'unsure' => [['status' => 'OK', 'intent' => 'data_query', 'params' => [], 'confidence' => 0.5], 200],
    'down' => [[], 500],
]);

test('a lesson that no longer fits the catalog is dropped', function () {
    AiBotMemory::create([
        'question_key' => BotMemory::key(LEARN_QUESTION), 'question' => LEARN_QUESTION, 'intent' => 'data_query',
        'params' => learnPlan(['dataset' => 'gone']), 'source' => 'upvote', 'status' => 'active',
    ]);
    expect(app(BotMemory::class)->recall(LEARN_QUESTION, []))->toBeNull();

    app(BotLearner::class)->learn(0);
    expect(AiBotMemory::sole()->revoked_reason)->toBe('outdated');
});

test('admins see what was learned and can make the bot forget it for good', function () {
    asked(LEARN_QUESTION, 1);
    app(BotLearner::class)->learn(0);
    $memory = AiBotMemory::sole();
    $admin = User::factory()->create(['role' => 'Admin']);
    $staff = User::factory()->create(['role' => 'Staff']);

    $this->actingAs($staff)->delete(route('admin.bot-questions.memories.destroy', $memory))->assertForbidden();
    $this->actingAs($admin)->get(route('admin.bot-questions.index', ['view' => 'learned']))->assertOk()
        ->assertInertia(fn ($p) => $p->where('stats.learned', 1)->where('rows.data.0.question', LEARN_QUESTION)->where('rows.data.0.meaning', fn ($m) => str_contains($m, 'trial')));
    // The AI already answered it, so it is not in the backlog.
    $this->actingAs($admin)->get(route('admin.bot-questions.index'))->assertInertia(fn ($p) => $p->where('rows.total', 0));

    $this->actingAs($admin)->delete(route('admin.bot-questions.memories.destroy', $memory))->assertRedirect();
    app(BotLearner::class)->learn(0);
    expect($memory->fresh()->status)->toBe('revoked');
});

test('the clean-up migration removes only the two wrong aliases', function () {
    foreach ([['apa yang bisa kamu lakukan', 'trials_by_status'], ['kamu bisa aa', 'help'], ['halo', 'help']] as [$phrase, $target]) {
        AiBotAlias::create(['phrase' => $phrase, 'target' => $target]);
    }

    (require database_path('migrations/2027_01_06_000002_remove_wrong_bot_aliases.php'))->up();

    expect(AiBotAlias::orderBy('id')->pluck('phrase')->all())->toBe(['kamu bisa aa', 'halo']);
    $this->actingAs(User::factory()->create(['role' => 'Staff']))
        ->postJson(route('bot.ask'), ['question' => 'apa yang bisa kamu lakukan'])->assertJsonPath('intent', 'help');
});
