<?php

use App\Models\AiDraftFeedback;
use App\Models\ImRevision;
use App\Models\Trial;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/ImMasterTest.php';

/*
 * "Draf saran isi IM (AI)" on the IM revision worksheet: advice for the QA editor built from Approved
 * trials only, off by default, never writes to the worksheet, no people names. Helpers: ImMasterTest.
 */

function idEnable(string $answer = 'Trial TRIAL-X mendukung rentang berat; bagian coding masih kosong.'): void
{
    config(['ai.insights.enabled' => true, 'ai.insights.base_url' => 'http://vision.test']);
    Http::fake(['vision.test/*' => Http::response(['status' => 'OK', 'text' => $answer], 200)]);
    Cache::flush();
}

it('is off by default and only a QA editor may ask', function () {
    $qa = imQa();
    $revision = imDraft($qa);
    $url = route('validation.im-revisions.ai-draft', $revision->id);

    config(['ai.insights.enabled' => false]);
    $this->actingAs($qa)->postJson($url)->assertNotFound();

    idEnable();
    $this->actingAs(User::factory()->role('Staff', 'PRD')->create())->postJson($url)->assertForbidden();
});

it('sends worksheet and approved trial facts without people names and never writes to the worksheet', function () {
    $qa = imQa('Budi Rahasia');
    $revision = imDraft($qa);
    $trial = Trial::query()->latest('id')->firstOrFail();
    $before = $revision->parameters()->count();
    idEnable();

    $draftId = $this->actingAs($qa)->postJson(route('validation.im-revisions.ai-draft', $revision->id))
        ->assertOk()->assertJson(['ok' => true])->json('draft_id');

    Http::assertSent(function ($request) use ($revision, $trial, $qa) {
        $body = json_encode($request['facts']);

        return $request['kind'] === 'im_draft_suggestion'
            && str_contains($body, $revision->im_number)
            && str_contains($body, $trial->trial_code)
            && str_contains($body, 'masih kosong')
            && ! str_contains($body, $qa->name)
            && ! str_contains($body, $qa->email)
            && ! str_contains($body, 'owner@example.test');
    });

    expect($revision->parameters()->count())->toBe($before);

    $rate = route('validation.im-revisions.ai-draft.rate', [$revision->id, $draftId]);
    $this->actingAs($qa)->postJson($rate, ['rating' => 3])->assertStatus(422);
    $this->actingAs($qa)->postJson($rate, ['rating' => -1, 'correction' => 'Kurang detail weighing'])->assertOk();

    expect(AiDraftFeedback::findOrFail($draftId))->rating->toBe(-1)->kind->toBe('im_draft_suggestion');
});

it('does not call the AI without an Approved trial for the product', function () {
    $qa = imQa();
    $revision = imDraft($qa);
    Trial::query()->update(['progress_status' => 'Draft']);
    idEnable();

    $this->actingAs($qa)->postJson(route('validation.im-revisions.ai-draft', $revision->id))
        ->assertOk()->assertJson(['ok' => true, 'none' => true]);

    Http::assertNothingSent();
    expect(ImRevision::count())->toBe(1);
});
