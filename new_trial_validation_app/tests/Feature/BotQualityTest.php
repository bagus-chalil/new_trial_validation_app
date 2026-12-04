<?php

use App\Models\Product;
use App\Models\Trial;
use App\Models\User;
use App\Models\ValidationCase;
use App\Services\Ai\Bot\BotAnswerComposer;
use App\Services\Validation\QualityOverview;
use Illuminate\Support\Facades\DB;

/*
 * Bot intents backed by the Quality Overview / Readiness numbers: ipc_without_im, fg_readiness,
 * quality_overview. They reuse FgReadiness/QualityOverview (same visibility as the pages) and never
 * return trial codes or product data of trials the user cannot open.
 */

beforeEach(function () {
    // IPC unreachable: the bot must still answer and never read the developer's real ipc_system.
    config(['database.connections.ipc_system' => ['driver' => 'sqlite', 'database' => '/nonexistent/dir/ipc.sqlite', 'prefix' => '']]);
    DB::purge('ipc_system');
});

function bqCase(string $fg): ValidationCase
{
    $product = Product::create(['product_name' => 'Quality Cream '.$fg, 'finish_good_code' => $fg]);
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

function bqAsk(User $user, string $question): array
{
    return test()->actingAs($user)->postJson(route('bot.ask'), ['question' => $question])->assertOk()->json();
}

test('fg readiness answers with the four states of a known FG', function () {
    bqCase('605705010');
    $user = User::factory()->create(['role' => 'Admin', 'department' => 'PIE']);

    $answer = bqAsk($user, 'bagaimana kesiapan FG 605705010?');

    expect($answer['intent'])->toBe('fg_readiness')
        ->and($answer['text'])->toContain('605705010')->toContain('Quality Cream 605705010')
        ->toContain(__('readiness.columns.pie').':')->toContain('Trial:')->toContain('IM:')->toContain('IPC:')
        ->and($answer['trials'])->toBe([]);
});

test('fg readiness says so for an FG that does not exist', function () {
    $user = User::factory()->create(['role' => 'Admin', 'department' => 'PIE']);

    $answer = bqAsk($user, 'bagaimana kesiapan FG 999999999?');

    expect($answer['intent'])->toBe('fg_readiness')->and($answer['text'])->toContain('999999999')->and($answer['text'])->not->toContain('PIE:');
});

test('the quality overview intent reuses the overview facts', function () {
    bqCase('600000001');
    bqCase('600000002');
    $user = User::factory()->create(['role' => 'Admin', 'department' => 'PIE']);

    $answer = bqAsk($user, 'ringkas kondisi siklus mutu');

    expect($answer['intent'])->toBe('quality_overview')
        ->and($answer['text'])->toContain('2 FG')
        ->and($answer['text'])->toContain(__('overview.facts.ipc_unavailable'));
});

test('ipc without im lists the FG from the overview attention rule', function () {
    $overview = Mockery::mock(QualityOverview::class);
    $overview->shouldReceive('build')->andReturn([
        'cards' => ['tracked' => 7, 'trial_in_review' => 0, 'im_effective' => 0, 'ipc_active' => 7],
        'extra' => ['loops_open' => 0, 'ipc_fail' => 0, 'ipc_review' => 0, 'needs_attention' => 7],
        'lowRisk' => ['total' => 0, 'no_trial' => 0, 'avoided' => 0],
        'stages' => [],
        'attention' => [['key' => 'ipc_without_im', 'severity' => 'high', 'count' => 7, 'items' => [
            ['fg_code' => '605705010', 'name' => 'Cream A'], ['fg_code' => '605705011', 'name' => 'Cream B'],
        ]]],
        'health' => ['score' => 10, 'flow' => []],
        'ipcAvailable' => true,
    ]);
    app()->instance(QualityOverview::class, $overview);
    $user = User::factory()->create(['role' => 'Staff', 'department' => 'PIE']);

    $answer = bqAsk($user, 'FG mana yang IPC-nya jalan tanpa IM efektif?');

    expect($answer['intent'])->toBe('ipc_without_im')
        ->and($answer['text'])->toContain('7 FG')->toContain('605705010 (Cream A)')->toContain('605705011 (Cream B)')
        ->and($answer['text'])->toContain('5 FG');
});

test('ipc without im says none when no FG matches', function () {
    $user = User::factory()->create(['role' => 'Staff', 'department' => 'PIE']);

    $answer = bqAsk($user, 'which FG has IPC running without an effective IM');

    expect($answer['intent'])->toBe('ipc_without_im')->and($answer['text'])->toBe(__('ai.answers.ipc_without_im.none'));
});

test('the quality answers never expose a trial the asker cannot open', function () {
    $case = bqCase('605705010');
    $secret = Trial::create([
        'trial_code' => 'TRIAL-SECRET-QUALITY', 'product_name' => 'SECRETPRODUCT-QUALITY', 'product_type' => 'Tube',
        'progress_status' => 'Draft', 'current_step' => 'Validation', 'revision_no' => 0, 'created_by' => 'owner-secret@local.test',
    ]);
    DB::table('vd_case_links')->insert(['case_id' => $case->id, 'kind' => 'trial', 'ref_id' => $secret->id, 'ref_key' => (string) $secret->id, 'created_at' => now(), 'updated_at' => now()]);
    $stranger = User::factory()->create(['role' => 'Staff', 'department' => 'PIE', 'email' => 'stranger@local.test']);
    $owner = User::factory()->create(['role' => 'Staff', 'department' => 'PIE', 'email' => 'owner-secret@local.test']);

    // A Draft only exists as "pending" in the matrix, so the answer carries no more than that for anyone.
    expect(bqAsk($owner, 'bagaimana kesiapan FG 605705010?')['text'])->toBe(bqAsk($stranger, 'bagaimana kesiapan FG 605705010?')['text']);

    foreach (['bagaimana kesiapan FG 605705010?', 'ringkas kondisi siklus mutu', 'FG mana yang IPC-nya jalan tanpa IM efektif?'] as $question) {
        $body = json_encode(bqAsk($stranger, $question), JSON_UNESCAPED_UNICODE);

        expect($body)->not->toContain('SECRET')->not->toContain('owner-secret');
    }
});

test('the composer words the denied and unavailable cases for every locale', function (string $locale) {
    app()->setLocale($locale);
    $composer = new BotAnswerComposer;

    expect($composer->compose('quality_overview', ['denied' => true])['text'])->toBe(__('ai.answers.quality_overview.denied'))
        ->and($composer->compose('quality_overview', ['denied' => false, 'cards' => []])['text'])->toBe(__('ai.answers.quality_overview.unavailable'))
        ->and($composer->compose('fg_readiness', ['denied' => true, 'row' => null], ['fg_code' => '1'])['text'])->toBe(__('ai.answers.quality_overview.denied'))
        ->and($composer->compose('ipc_without_im', ['denied' => true, 'count' => 0, 'items' => []])['text'])->toBe(__('ai.answers.quality_overview.denied'))
        ->and(__('ai.examples.fg_readiness'))->not->toBe('ai.examples.fg_readiness');
})->with(['id', 'en', 'ko']);
