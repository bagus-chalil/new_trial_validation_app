<?php

use App\Models\AiDraftFeedback;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * "Ringkasan agenda (AI)" on Meeting Mode: facts come from the agenda, no people names, advice only,
 * off by default, nothing to summarise means no AI call. Reuses helpers from ValidationAssessmentTest
 * and RiskAssessmentTest.
 */

function maEnable(string $answer = 'Satu Journey perlu dibahas karena ada risiko High.'): void
{
    config(['ai.insights.enabled' => true, 'ai.insights.base_url' => 'http://vision.test']);
    Http::fake(['vision.test/*' => Http::response(['status' => 'OK', 'text' => $answer], 200)]);
    Cache::flush();
}

it('is off by default and shares the flag with the page', function () {
    config(['ai.insights.enabled' => false]);

    $this->actingAs(vaUser('PIE'))->postJson(route('validation.meeting.ai-summary'))->assertNotFound();

    $this->actingAs(vaUser('PIE'))->get(route('validation.meeting.index'))
        ->assertInertia(fn (Assert $page) => $page->where('aiEnabled', false));
});

it('does not call the AI when the agenda has nothing to discuss or confirm', function () {
    maEnable();

    $this->actingAs(vaUser('PIE'))->postJson(route('validation.meeting.ai-summary'))
        ->assertOk()->assertJson(['ok' => true, 'none' => true]);

    Http::assertNothingSent();
    expect(AiDraftFeedback::count())->toBe(0);
});

it('sends agenda facts without people names and logs a rateable draft', function () {
    $high = vaAssessment()->case;
    raCloseAll($this, $high, ['pie' => ['risk' => 'High']]);
    maEnable();
    $user = vaUser('PIE');

    $draftId = $this->actingAs($user)->postJson(route('validation.meeting.ai-summary'))
        ->assertOk()
        ->assertJson(['ok' => true, 'text' => 'Satu Journey perlu dibahas karena ada risiko High.'])
        ->json('draft_id');

    Http::assertSent(function ($request) use ($high, $user) {
        $body = json_encode($request['facts']);

        return $request['kind'] === 'meeting_agenda_summary'
            && str_contains($body, $high->displayNo())
            && str_contains($body, 'ada risiko High')
            && str_contains($body, 'PIE: High')
            && ! str_contains($body, $user->name)
            && ! str_contains($body, $user->email);
    });

    $rate = route('validation.meeting.ai-summary.rate', $draftId);
    $this->actingAs($user)->postJson($rate, ['rating' => 5])->assertStatus(422);
    $this->actingAs($user)->postJson($rate, ['rating' => -1, 'correction' => 'Kurang menyebut CT'])->assertOk();

    $row = AiDraftFeedback::findOrFail($draftId);
    expect($row->rating)->toBe(-1)
        ->and($row->correction)->toBe('Kurang menyebut CT')
        ->and($row->kind)->toBe('meeting_agenda_summary');
});

it('shows a friendly error when the Vision Service is down', function () {
    $high = vaAssessment()->case;
    raCloseAll($this, $high, ['pie' => ['risk' => 'High']]);
    config(['ai.insights.enabled' => true, 'ai.insights.base_url' => 'http://vision.test']);
    Http::fake(['vision.test/*' => Http::response([], 500)]);
    Cache::flush();

    $this->actingAs(vaUser('PIE'))->postJson(route('validation.meeting.ai-summary'))
        ->assertOk()->assertJson(['ok' => false]);
});
