<?php

use App\Models\AiDraftFeedback;
use App\Models\Product;
use App\Models\RiskAssessment;
use App\Models\RiskAssessmentDept;
use App\Models\User;
use App\Models\ValidationCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/*
 * "Riwayat serupa (AI)" on a Risk Assessment card: similar older Journeys (FG, Bulk, customer + packaging),
 * advice text only, never a risk level, no people names, FG still pending handled without an error.
 */

function rhUser(string $department, string $name = 'Orang Uji'): User
{
    return User::factory()->create(['name' => $name, 'role' => 'Staff', 'department' => $department]);
}

function rhCase(string $fg, string $journey, string $productName = 'Riwayat Serum'): ValidationCase
{
    $product = Product::query()->where('finish_good_code', $fg)->first()
        ?? Product::create(['product_name' => $productName.' '.$fg, 'finish_good_code' => $fg]);

    $case = ValidationCase::create([
        'case_no' => 'VAL-'.$journey,
        'journey_no' => $journey,
        'case_type' => 'NPD',
        'period' => '2612',
        'seq' => (int) ValidationCase::max('seq') + 1,
        'product_id' => $product->id,
        'product_name' => $product->product_name,
        'source' => 'assessment',
    ]);
    RiskAssessment::create(['case_id' => $case->id, 'status' => 'open']);

    return $case;
}

function rhFinalOld(ValidationCase $case, string $risk = 'Medium', string $note = 'Tube bocor di sambungan'): void
{
    $ra = RiskAssessment::where('case_id', $case->id)->firstOrFail();
    $ra->status = 'final';
    $ra->final_risk = $risk;
    $ra->save();
    RiskAssessmentDept::create([
        'risk_assessment_id' => $ra->id,
        'dept' => 'prni',
        'risk' => $risk,
        'description' => $note,
        'closed_at' => now(),
    ]);
}

function rhEnable(string $answer = 'Pernah terjadi kebocoran pada kasus lama.'): void
{
    config(['ai.insights.enabled' => true, 'ai.insights.base_url' => 'http://vision.test']);
    Http::fake(['vision.test/*' => Http::response(['status' => 'OK', 'text' => $answer], 200)]);
}

it('is off by default and only the matching department may ask', function () {
    $case = rhCase('FG-RH-1', 'PJ-NPD-2612-101');
    $url = route('journey.risk.ai-history', [$case->id, 'prni']);

    config(['ai.insights.enabled' => false]);
    $this->actingAs(rhUser('PRNI'))->postJson($url)->assertNotFound();

    rhEnable();
    $this->actingAs(rhUser('PIE'))->postJson($url)->assertForbidden();
    $this->actingAs(rhUser('PRNI'))->postJson($url)->assertOk();
});

it('answers without calling the AI when no similar history exists', function () {
    $case = rhCase('FG-RH-2', 'PJ-NPD-2612-102');
    rhEnable();

    $this->actingAs(rhUser('PRNI'))->postJson(route('journey.risk.ai-history', [$case->id, 'prni']))
        ->assertOk()->assertJson(['ok' => true, 'none' => true, 'cases' => []]);

    Http::assertNothingSent();
    expect(AiDraftFeedback::count())->toBe(0);
});

it('sends facts of older cases with the same FG, without people names, and never a risk level request', function () {
    $old = rhCase('FG-RH-3', 'PJ-NPD-2611-050');
    rhFinalOld($old);
    $new = rhCase('FG-RH-3', 'PJ-NPD-2612-103');
    rhEnable();
    $user = rhUser('PRNI', 'Budi Rahasia');

    $this->actingAs($user)->postJson(route('journey.risk.ai-history', [$new->id, 'prni']))
        ->assertOk()
        ->assertJson(['ok' => true, 'text' => 'Pernah terjadi kebocoran pada kasus lama.'])
        ->assertJsonPath('cases.0.no', 'PJ-NPD-2611-050')
        ->assertJsonPath('cases.0.tier', 'fg');

    Http::assertSent(function ($request) use ($user) {
        $body = json_encode($request['facts']);

        return $request['kind'] === 'risk_history_suggestion'
            && str_contains($body, 'PJ-NPD-2611-050')
            && str_contains($body, 'FG sama')
            && str_contains($body, 'Tube bocor di sambungan')
            && str_contains($body, 'risiko akhir Medium')
            && ! str_contains($body, 'PJ-NPD-2612-103')
            && ! str_contains($body, $user->name)
            && ! str_contains($body, $user->email);
    });
});

it('does not error when the FG is still pending (N/A) and finds nothing to match', function () {
    $old = rhCase('FG-RH-4', 'PJ-NPD-2611-060');
    rhFinalOld($old);
    $pending = rhCase('N/A', 'PJ-NPD-2612-104', 'Produk FG Pending');
    rhEnable();

    $this->actingAs(rhUser('PRNI'))->postJson(route('journey.risk.ai-history', [$pending->id, 'prni']))
        ->assertOk()->assertJson(['ok' => true, 'none' => true]);

    Http::assertNothingSent();
});

it('logs the suggestion and stores a rating with the rater department', function () {
    $old = rhCase('FG-RH-5', 'PJ-NPD-2611-070');
    rhFinalOld($old);
    $new = rhCase('FG-RH-5', 'PJ-NPD-2612-105');
    rhEnable();
    $user = rhUser('PRNI');

    $draftId = $this->actingAs($user)->postJson(route('journey.risk.ai-history', [$new->id, 'prni']))->assertOk()->json('draft_id');
    expect($draftId)->not->toBeNull();

    $rate = route('journey.risk.ai-history.rate', [$new->id, $draftId]);
    $this->actingAs($user)->postJson($rate, ['rating' => 5])->assertStatus(422);
    $this->actingAs($user)->postJson($rate, ['rating' => -1, 'correction' => 'Kurang menyebut bulk'])->assertOk();

    $row = AiDraftFeedback::findOrFail($draftId);
    expect($row->kind)->toBe('risk_history_suggestion')
        ->and($row->rating)->toBe(-1)
        ->and($row->rater_department)->toBe('PRNI')
        ->and($row->correction)->toBe('Kurang menyebut bulk');

    $this->actingAs(rhUser('PRD'))->postJson($rate, ['rating' => 1])->assertForbidden();
});

it('reports a Vision Service failure as a readable error', function () {
    $old = rhCase('FG-RH-6', 'PJ-NPD-2611-080');
    rhFinalOld($old);
    $new = rhCase('FG-RH-6', 'PJ-NPD-2612-106');
    config(['ai.insights.enabled' => true, 'ai.insights.base_url' => 'http://vision.test']);
    Http::fake(['vision.test/*' => Http::response('', 500)]);

    $this->actingAs(rhUser('PRNI'))->postJson(route('journey.risk.ai-history', [$new->id, 'prni']))
        ->assertOk()->assertJson(['ok' => false]);
});

it('falls back to the same Bulk when no older case has the same FG', function () {
    $old = rhCase('FG-RH-7B', 'PJ-NPD-2611-090');
    rhFinalOld($old);
    $new = rhCase('FG-RH-7A', 'PJ-NPD-2612-107');
    DB::table('md_fg_bulks')->insert([
        ['fg_code' => 'FG-RH-7A', 'bulk_code' => 'BULK-RH-7'],
        ['fg_code' => 'FG-RH-7B', 'bulk_code' => 'BULK-RH-7'],
    ]);
    rhEnable();

    $this->actingAs(rhUser('PRNI'))->postJson(route('journey.risk.ai-history', [$new->id, 'prni']))
        ->assertOk()
        ->assertJsonPath('cases.0.no', 'PJ-NPD-2611-090')
        ->assertJsonPath('cases.0.tier', 'bulk');
});

it('masks user names and e-mails written in an old card note', function () {
    Cache::forget('risk-history-person-names');
    rhUser('PRNI', 'Siti Nurhaliza');
    $old = rhCase('FG-RH-8', 'PJ-NPD-2611-095');
    rhFinalOld($old, 'Medium', 'Dilaporkan Siti Nurhaliza lewat siti@cosmax.com, tube bocor');
    $new = rhCase('FG-RH-8', 'PJ-NPD-2612-108');
    rhEnable();

    $this->actingAs(rhUser('PRNI', 'Penanya Lain'))->postJson(route('journey.risk.ai-history', [$new->id, 'prni']))->assertOk();

    Http::assertSent(function ($request) {
        $body = json_encode($request['facts']);

        return str_contains($body, 'tube bocor') && str_contains($body, '[orang]')
            && ! str_contains($body, 'Nurhaliza') && ! str_contains($body, 'siti@cosmax.com');
    });
});
