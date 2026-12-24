<?php

use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

function polish(object $test, string $text)
{
    return $test->actingAs(User::factory()->create(['role' => 'Staff']))
        ->postJson(route('ai.polish-text'), ['text' => $text, 'field' => 'reason']);
}

function fakePolish(string $text, int $status = 200): void
{
    Http::fake(['*/api/insights/summarize' => Http::response(['status' => 'OK', 'text' => $text], $status)]);
}

beforeEach(function () {
    config(['ai.insights.enabled' => true, 'ai.form_assist.enabled' => true, 'ai.insights.base_url' => 'http://vision.test']);
    Cache::flush();
});

test('a faithful rewording is returned as a suggestion', function () {
    fakePolish('Seal bocor pada 3 dari 10 sampel.');

    polish($this, 'seal bocor 3 dr 10 sampel')->assertOk()->assertJson(['ok' => true, 'text' => 'Seal bocor pada 3 dari 10 sampel.']);
});

test('a rewording that changes the facts is never shown', function (string $source, string $reworded) {
    fakePolish($reworded);

    polish($this, $source)->assertOk()->assertJson(['ok' => false, 'error' => __('assist.unfaithful')])->assertJsonMissingPath('text');
})->with([
    'number changed' => ['berat 12,5 gram', 'Berat 15,5 gram.'],
    'number lost' => ['ada 3 sampel bocor', 'Ada beberapa sampel bocor.'],
    'negation lost' => ['seal tdk rapat', 'Seal rapat.'],
    'guess became a fact' => ['kayanya torsi kurang', 'Torsi kurang.'],
    'negation added' => ['seal rapat', 'Seal tidak rapat.'],
]);

test('shorthand for a repeated word is not mistaken for a number', function () {
    fakePolish('Produk lecet-lecet pada 5 sampel.');
    polish($this, 'produk lecet2 di 5 sampel')->assertOk()->assertJson(['ok' => true]);
});

test('people are masked on the way out and restored on the way back', function () {
    User::factory()->create(['name' => 'Budi Santoso']);
    Http::fake(function (Request $r) {
        expect($r->body())->not->toContain('Budi Santoso')->and($r->body())->not->toContain('budi@local.test');
        preg_match_all('/\[[^\]]+\]/', implode(' ', $r['facts']), $m);

        return Http::response(['status' => 'OK', 'text' => 'Mohon dicek oleh '.implode(' atau ', array_unique($m[0])).'.']);
    });

    expect(polish($this, 'tolong cek Budi Santoso atau budi@local.test')->assertOk()->json('text'))
        ->toContain('Budi Santoso')->toContain('budi@local.test');
});

test('without the AI service the user gets a calm message, and guests get nothing', function () {
    fakePolish('', 500);
    polish($this, 'seal bocor')->assertOk()->assertJson(['ok' => false, 'error' => __('assist.failed')]);

    config(['ai.form_assist.enabled' => false]);
    polish($this, 'seal bocor')->assertNotFound();

    auth()->logout();
    $this->postJson(route('ai.polish-text'), ['text' => 'seal bocor'])->assertUnauthorized();
});
