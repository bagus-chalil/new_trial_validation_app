<?php

use App\Models\AiBotInteraction;
use App\Models\Trial;
use App\Models\User;
use App\Services\Ai\Bot\Data\TableCatalog;
use App\Services\Ai\Bot\Data\TableScanner;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

const SCAN_QUESTION = 'supplier box maybelline siapa?';

function fakeScan(array $tables, array $keywords, string $answer = 'Supplier-nya PT Contoh.', float $confidence = 0.9): void
{
    Http::fake([
        '*/api/insights/route' => Http::response(['status' => 'OK', 'intent' => 'table_search', 'params' => [], 'confidence' => 0.95]),
        '*/api/insights/scan' => Http::response(['status' => 'OK', 'tables' => $tables, 'keywords' => $keywords, 'confidence' => $confidence]),
        '*/api/insights/summarize' => Http::response(['status' => 'OK', 'kind' => 'table_answer', 'text' => $answer]),
    ]);
}

function scanPm(string $code, string $name, string $supplier = 'PT Contoh', array $more = []): void
{
    DB::table('md_packaging_materials')->insert([...['pm_code' => $code, 'name' => $name, 'supplier' => $supplier, 'is_active' => 1, 'source' => 'manual'], ...$more]);
}

function scanTrial(string $code, string $status, string $owner, string $reason): Trial
{
    return Trial::create([
        'trial_code' => $code, 'product_name' => 'Serum '.$code, 'product_type' => 'Tube', 'reason' => $reason,
        'progress_status' => $status, 'current_step' => 'Validation', 'revision_no' => 0, 'created_by' => $owner,
    ]);
}

beforeEach(function () {
    config([
        'ai.insights.enabled' => true, 'ai.bot_route.enabled' => true, 'ai.bot_data.enabled' => true, 'ai.bot_scan.enabled' => true,
        'ai.bot_natural.enabled' => true, 'ai.insights.base_url' => 'http://vision.test',
    ]);
    Cache::flush();
});

test('the AI picks a table, the app finds the rows and the AI answers from them', function () {
    fakeScan(['packaging_materials'], ['box', 'Maybelline']);
    scanPm('1000000001', 'BOX MAYBELLINE FIT ME');
    scanPm('1000000002', 'TUBE OTHER', 'PT Lain');
    $user = User::factory()->create(['role' => 'Staff', 'name' => 'Budi Santoso']);
    scanPm('1000000003', 'BOX MAYBELLINE (ask Budi Santoso, budi@example.com)');

    $response = $this->actingAs($user)->postJson(route('bot.ask'), ['question' => SCAN_QUESTION])
        ->assertOk()->assertJsonPath('intent', 'table_search')->assertJsonPath('auto_explain', true)
        ->assertJsonCount(2, 'table.rows')->assertJsonPath('table.rows.1.details.0.value', '1000000001');

    $this->postJson(route('bot.explain', $response->json('id')))->assertOk()->assertJson(['ok' => true, 'text' => 'Supplier-nya PT Contoh.']);

    // Picking the table sends names only; the rows go out only for the answer, with people hidden.
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/scan') && ! str_contains($r->body(), 'FIT ME'));
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/summarize') && $r['kind'] === 'table_answer'
        && str_contains($r->body(), 'BOX MAYBELLINE FIT ME') && ! str_contains($r->body(), 'Budi') && ! str_contains($r->body(), 'budi@'));
    expect(AiBotInteraction::findOrFail($response->json('id'))->plan)->toBe(['tables' => ['packaging_materials'], 'keywords' => ['box', 'Maybelline']]);
});

test('an answer with a number that is not in the rows is not shown, list numbering is fine', function (string $answer, bool $ok) {
    fakeScan(['packaging_materials'], ['maybelline'], $answer);
    scanPm('1000000001', 'BOX MAYBELLINE');
    $id = $this->actingAs(User::factory()->create(['role' => 'Staff']))->postJson(route('bot.ask'), ['question' => SCAN_QUESTION])->json('id');

    $this->postJson(route('bot.explain', $id))->assertOk()->assertJsonPath('ok', $ok);
})->with([
    'invented' => ['Ada 97 supplier.', false],
    'numbered list' => ["Ini datanya:\n1. **1000000001** BOX\n2. PT Contoh", true],
]);

test('rows follow the access rights of the asker', function () {
    fakeScan(['trials'], ['bocor']);
    scanTrial('TRIAL-20260101-000000-SC01', 'Draft', 'other@local.test', 'tube bocor');
    $mine = scanTrial('TRIAL-20260101-000000-SC02', 'Draft', 'me@local.test', 'cap bocor');
    $user = User::factory()->create(['role' => 'Staff', 'email' => 'me@local.test']);

    $this->actingAs($user)->postJson(route('bot.ask'), ['question' => 'trial apa yang alasannya bocor?'])
        ->assertOk()->assertJsonCount(1, 'table.rows')->assertJsonPath('table.rows.0.trial_id', $mine->id);
});

test('tables of closed pages are refused, also in the wide search', function () {
    fakeScan(['machine_lines'], ['Sachet']);
    DB::table('mc_lines')->insert(['line_code' => 'SC-13', 'name' => 'Sachet Rahasia', 'category' => 'Skincare', 'line_type' => 'Sachet', 'status' => 'Active', 'is_active' => 1]);
    $viewer = User::factory()->create(['role' => 'Viewer', 'department' => 'PRNI']);

    $this->actingAs($viewer)->postJson(route('bot.ask'), ['question' => 'kapasitas sachet rahasia?'])
        ->assertOk()->assertJsonPath('table', null)->assertJsonPath('text', __('data_query.denied'));
    expect(app(TableScanner::class)->everywhere($viewer, ['Rahasia']))->toBeNull()
        ->and(app(TableScanner::class)->everywhere(User::factory()->create(['role' => 'Admin']), ['SC13']))->not->toBeNull();
});

test('without the AI the rows are still found', function () {
    Http::fake(['*' => Http::response(['detail' => 'x'], 500)]);
    scanPm('1000000001', 'BOX MAYBELLINE FIT ME');

    $this->actingAs(User::factory()->create(['role' => 'Staff']))->postJson(route('bot.ask'), ['question' => 'box maybelline'])
        ->assertOk()->assertJsonPath('intent', 'table_search')->assertJsonPath('interpreted_by_ai', false)->assertJsonCount(1, 'table.rows');
});

test('a question that matches nothing stays unanswered', function () {
    Http::fake(['*' => Http::response(['status' => 'OK', 'intent' => null, 'params' => [], 'confidence' => 0])]);
    scanPm('1000000001', 'BOX MAYBELLINE');

    $this->actingAs(User::factory()->create(['role' => 'Staff']))->postJson(route('bot.ask'), ['question' => 'cuaca besok gimana?'])
        ->assertOk()->assertJsonPath('intent', 'unknown');
});

test('words are values, never SQL or wildcards', function (string $word) {
    scanPm('1000000001', 'BOX MAYBELLINE');
    $result = app(TableScanner::class)->run(User::factory()->create(['role' => 'Admin']), ['tables' => ['packaging_materials'], 'keywords' => [$word]]);

    expect($result['rows'])->toBe([])->and(DB::table('md_packaging_materials')->count())->toBe(1);
})->with(["' OR 1=1 --", '%%', '__', "x'); DROP TABLE md_packaging_materials; --"]);

test('picks outside the closed list are thrown away', function (array $raw) {
    expect(app(TableScanner::class)->clean($raw))->toBeNull();
})->with([[['tables' => ['users']]], [['tables' => ['trials', 'sessions']]], [['tables' => []]], [['tables' => 'x; drop']], [[]]]);

test('every table can be read, and none shows people or secrets', function () {
    $user = User::factory()->create(['role' => 'Admin']);
    foreach (app(TableCatalog::class)->sources() as $name => $source) {
        foreach ([[], ['zzz-nothing-1'], ['OK']] as $keywords) {
            app(TableScanner::class)->run($user, ['tables' => [$name], 'keywords' => $keywords]);
        }
        $sql = (string) $source['query']($user)?->toSql();
        expect($sql)->not->toMatch('/from [`"]?(users|sessions|password_reset_tokens|sso_tickets|activity_logs|audit_logs|notifications)\b/i', $name);
        foreach ($source['columns'] as $key => $column) {
            expect($column)->not->toMatch('/password|token|email|phone|tel$|attn|signature|_by|user|reviewer|pic$|contact/i', "$name.$key")
                ->and(__('table_scan.cols.'.$key))->not->toBe('table_scan.cols.'.$key);
        }
        expect(__('table_scan.tables.'.$name))->not->toBe('table_scan.tables.'.$name);
        if (isset($source['link'])) {
            expect(route($source['link']))->toBeString();
        }
    }
});

test('"all trials" is no answer to a question that says more, even when the AI router agrees', function () {
    Http::fake([
        '*/api/insights/route' => Http::response(['status' => 'OK', 'intent' => 'trials_by_status', 'params' => [], 'confidence' => 0.95]),
        '*/api/insights/scan' => Http::response(['status' => 'OK', 'tables' => ['trials'], 'keywords' => ['bocor'], 'confidence' => 0.9]),
    ]);
    $user = User::factory()->create(['role' => 'Staff']);
    scanTrial('TRIAL-20260101-000000-SC20', 'Approved', $user->email, 'Kemasan bocor');
    scanTrial('TRIAL-20260101-000000-SC21', 'Approved', $user->email, 'Ganti warna');
    $this->actingAs($user);

    $this->postJson(route('bot.ask'), ['question' => 'trial apa yang alasannya bocor?'])->assertOk()
        ->assertJsonPath('intent', 'table_search')->assertJsonCount(1, 'table.rows');

    // A plain count keeps its instant rule answer, without the AI.
    Http::fake();
    $this->postJson(route('bot.ask'), ['question' => 'ada berapa trial?'])->assertOk()->assertJsonPath('intent', 'trials_by_status');
});
