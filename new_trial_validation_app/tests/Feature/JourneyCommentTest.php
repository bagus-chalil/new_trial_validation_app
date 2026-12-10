<?php

use App\Actions\Validation\CarryOverValidationPlans;
use App\Actions\Validation\SyncPlanScope;
use App\Models\ActivityLog;
use App\Models\JourneyComment;
use App\Models\Notification;
use App\Models\Product;
use App\Models\ToolingItem;
use App\Models\ValidationAssessment;
use App\Models\ValidationCaseLink;
use App\Models\ValidationPlan;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Product Journey phase 5: cross-department comment thread. Reuses the
 * Assessment and Risk Assessment helpers (vaUser, vaAssessment, raFinal).
 */

it('stores a comment with author department and stage, and notifies mentioned departments', function () {
    $case = vaAssessment()->case;

    $this->actingAs(vaUser('PRNI'))
        ->post(route('journey.comments.store', $case->id), ['body' => 'PM baru perlu dicek', 'stage' => 2, 'mentions' => ['PIE', 'RNI']])
        ->assertSessionHasNoErrors();

    $c = JourneyComment::where('case_id', $case->id)->first();
    expect($c->author_dept)->toBe('PRNI')
        ->and($c->stage)->toBe(2)
        ->and($c->mentioned_depts)->toBe(['RNI', 'PIE'])
        ->and(Notification::where('type', 'journey_comment')->count())->toBeGreaterThan(0);

    $this->actingAs(vaUser('PIE'))->get(route('journey.show', $case->id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('thread.0.kind', 'comment')
            ->where('thread.0.body', 'PM baru perlu dicek')
            ->where('thread.0.dept', 'PRNI')
            ->where('canComment', true));
});

it('rejects an empty comment with the translated message and unknown mentions or stages', function () {
    $case = vaAssessment()->case;
    $user = vaUser('PIE');

    $this->actingAs($user)->post(route('journey.comments.store', $case->id), ['body' => ''])
        ->assertSessionHasErrors(['body' => __('journey.comments.errors.body_required')]);
    $this->actingAs($user)->post(route('journey.comments.store', $case->id), ['body' => 'x', 'stage' => 9])
        ->assertSessionHasErrors('stage');
    $this->actingAs($user)->post(route('journey.comments.store', $case->id), ['body' => 'x', 'mentions' => ['HR']])
        ->assertSessionHasErrors('mentions.0');

    expect(JourneyComment::count())->toBe(0);
});

it('keeps Viewer accounts read-only', function () {
    $case = vaAssessment()->case;

    $this->actingAs(vaUser('PIE', 'Viewer'))
        ->post(route('journey.comments.store', $case->id), ['body' => 'hi'])
        ->assertForbidden();
});

it('merges recorded Risk Assessment changes into the thread, newest first', function () {
    $case = raFinal($this);

    $this->actingAs(vaUser('PRNI'))
        ->post(route('journey.comments.store', $case->id), ['body' => 'Mohon tinjau ulang PM'])
        ->assertSessionHasNoErrors();
    $this->travel(5)->seconds();
    $this->actingAs(vaUser('RNI'))
        ->post(route('journey.risk.change', $case->id), ['change_type' => 'formula', 'note' => 'Viscosity naik'])
        ->assertSessionHasNoErrors();

    $this->actingAs(vaUser('PIE'))->get(route('journey.show', $case->id))
        ->assertInertia(fn (Assert $page) => $page
            ->has('thread', 2)
            ->where('thread.0.kind', 'change')
            ->where('thread.0.change_type', 'formula')
            ->where('thread.0.stage', 1)
            ->where('thread.1.kind', 'comment'));
});

it('shows the translated message when the change note is empty', function () {
    $case = raFinal($this);

    $this->actingAs(vaUser('RNI'))
        ->post(route('journey.risk.change', $case->id), ['change_type' => 'formula', 'note' => ''])
        ->assertSessionHasErrors(['note' => __('risk.errors.change_note_required')]);
});

/*
 * Product Journey phase 6: one-line summaries on stages 4-6 of the strip.
 */

it('explains why stages 4-6 cannot start on a Case without a passed trial', function () {
    $case = vaAssessment()->case;

    $this->actingAs(vaUser('PIE'))->get(route('journey.show', $case->id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('stages.3.key', 'im')->where('stages.3.detail.code', 'waiting_trial')
            ->where('stages.4.key', 'ipc')->where('stages.4.detail.code', 'waiting_im')
            ->where('stages.5.key', 'surveillance')->where('stages.5.detail.code', 'waiting_ipc'));
});

/*
 * Product Journey phase 7: Validation Plan notes follow the confirmed scope
 * without overwriting edited notes.
 */

function spCase($test): object
{
    $a = vaAssessment();
    raCloseAll($test, $a->case);

    return $a;
}

function spConfirm($test, $case, string $scope): void
{
    $test->actingAs(vaUser('PIE'))->post(route('journey.risk.confirm', $case->id), ['final_trial_scope' => $scope])->assertSessionHasNoErrors();
}

it('refreshes auto-filled plan notes when the confirmed scope changes, also after a recorded change', function () {
    $a = spCase($this);
    $plan = vaPlanFor($a);
    expect($plan->notes)->toContain('PRNI:')->and($plan->notes_scope)->toBe($plan->notes);

    spConfirm($this, $a->case, '2x trial di Line A');
    $plan->refresh();
    expect($plan->notes)->toBe('2x trial di Line A')->and($plan->notes_scope)->toBe('2x trial di Line A');
    expect(Notification::where('title', 'Validation Plan Scope Updated')->count())->toBeGreaterThan(0);
    expect(ActivityLog::where('action', 'SCOPE_SYNC')->count())->toBe(1);

    $this->actingAs(vaUser('RNI'))->post(route('journey.risk.change', $a->case->id), ['change_type' => 'formula', 'note' => 'Viscosity naik'])
        ->assertSessionHasNoErrors();
    raClose($this, $a->case, 'rni_formulator', vaUser('RNI'));
    raClose($this, $a->case, 'rni_ct', vaUser('RNI'));
    spConfirm($this, $a->case, '3x trial di Line B');

    expect($plan->refresh()->notes)->toBe('3x trial di Line B');
});

it('leaves hand-written notes alone and tells PPIC and PIE once per change', function () {
    $a = spCase($this);
    $this->actingAs(vaUser('PIE'))->post(route('validation.plans.store'), ['case_id' => $a->case_id, 'week' => '2026-12-09', 'notes' => 'Catatan PIE sendiri'])->assertRedirect();
    $plan = ValidationPlan::where('case_id', $a->case_id)->firstOrFail();
    expect($plan->notes_scope)->toBeNull();

    spConfirm($this, $a->case, '2x trial di Line A');

    $plan->refresh();
    expect($plan->notes)->toBe('Catatan PIE sendiri')->and($plan->notes_scope)->toBe('2x trial di Line A');
    expect(Notification::where('title', 'Validation Plan Scope Changed, Review Notes')->count())->toBeGreaterThanOrEqual(2);
    expect(ActivityLog::where('action', 'SCOPE_CHANGED')->count())->toBe(1);

    $before = Notification::count();
    app(SyncPlanScope::class)($a->case, vaUser('PIE'));
    expect(Notification::count())->toBe($before);
});

it('never touches a confirmed plan but flags it, and ignores cancelled plans', function () {
    $a = spCase($this);
    $confirmed = vaPlanFor($a);
    $confirmed->update(['status' => 'Confirmed']);
    $cancelled = vaPlanFor($a, '2026-12-16');
    $cancelled->update(['status' => 'Cancelled']);
    $oldNotes = $confirmed->notes;

    spConfirm($this, $a->case, 'Scope baru');

    expect($confirmed->refresh()->notes)->toBe($oldNotes)->and($cancelled->refresh()->notes)->not->toBe('Scope baru');
    expect(ActivityLog::where('action', 'SCOPE_CHANGED')->count())->toBe(1);
});

it('keeps the auto-fill link when a plan is carried over', function () {
    $a = spCase($this);
    $plan = vaPlanFor($a, '2020-01-06');

    (new CarryOverValidationPlans)(Carbon::now());

    $next = ValidationPlan::where('carried_from_id', $plan->id)->firstOrFail();
    expect($next->notes_scope)->toBe($plan->notes_scope);
});

/*
 * Product Journey phase 8: one door for Check Tooling. The PIE card reads the
 * Need invest answer from the linked request instead of asking for it.
 */

function ctClosePie($test, $case, array $extra = [])
{
    return $test->actingAs(vaUser('PIE'))->put(route('journey.risk.save', [$case->id, 'pie']), array_merge(['close' => '1', 'risk' => 'Low', 'trial_recommendation' => 'Tidak perlu trial'], $extra));
}

it('closes the PIE card without a tooling question when a Check Tooling is linked, and reads the answer from it', function () {
    $a = vaAssessment();
    $tooling = vaTooling(vaUser('PRNI'));
    $tooling->update(['need_invest' => 'YES', 'need_invest_note' => 'Butuh cetakan baru']);
    $this->actingAs(vaUser('PIE'))->post(route('journey.toolings.store', $a->case_id), ['tooling_id' => $tooling->id])->assertSessionHasNoErrors();

    ctClosePie($this, $a->case)->assertSessionHasNoErrors();

    $this->actingAs(vaUser('PIE'))->get(route('journey.show', $a->case_id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('riskAssessment.tooling_derived', true)
            ->where('riskAssessment.tooling_outcome', 'NEED INVEST')
            ->where('riskAssessment.toolings.0.need_invest', 'YES')
            ->where('riskAssessment.cards.3.details.tooling_result', 'NEED INVEST')
            ->where('riskAssessment.cards.3.details.tooling_note', 'Butuh cetakan baru')
            ->where('riskAssessment.cards.3.closed', true));
});

it('keeps the card closable while the linked Check Tooling has no answer yet', function () {
    $a = vaAssessment();
    $tooling = vaTooling(vaUser('PRNI'));
    $this->actingAs(vaUser('PIE'))->post(route('journey.toolings.store', $a->case_id), ['tooling_id' => $tooling->id]);

    ctClosePie($this, $a->case)->assertSessionHasNoErrors();

    $this->actingAs(vaUser('PIE'))->get(route('journey.show', $a->case_id))
        ->assertInertia(fn (Assert $page) => $page->where('riskAssessment.tooling_outcome', null)->where('riskAssessment.cards.3.closed', true));
});

it('still asks for the result by hand when no Check Tooling is linked', function () {
    $a = vaAssessment();

    ctClosePie($this, $a->case)->assertSessionHasErrors('tooling_result');
    ctClosePie($this, $a->case, ['tooling_result' => 'NO NEED INVEST'])->assertSessionHasNoErrors();
});

it('starts a Check Tooling from a Journey and links it at once', function () {
    $a = vaAssessment();
    $prni = vaUser('PRNI');

    $this->actingAs($prni)->get(route('projects.toolings.create', ['case' => $a->case_id]))
        ->assertInertia(fn (Assert $page) => $page->where('linkCase.id', $a->case_id));

    $this->actingAs($prni)->post(route('projects.toolings.store'), array_merge(toolingRequestPayload(), ['case_id' => $a->case_id]))
        ->assertRedirect(route('journey.show', $a->case_id));

    expect(ValidationCaseLink::where('case_id', $a->case_id)->where('kind', 'tooling')->count())->toBe(1);
});

/*
 * An Assessment saved with only an FG (no legacy product row yet) must still
 * show that FG on its Journey.
 */

function fgOnlyAssessment($test, string $code = 'FG-ONLY1'): object
{
    vaOptions();
    vaFg($code);
    $payload = vaPayload(['fg_code' => $code]);
    unset($payload['product_id']);
    $test->actingAs(vaUser('PIE'))->post(route('validation.assessments.store'), $payload)->assertSessionHasNoErrors();

    return ValidationAssessment::query()->latest('id')->firstOrFail();
}

it('creates the legacy product row when an Assessment is saved with only an FG, so the Journey shows its code', function () {
    $a = fgOnlyAssessment($this);

    expect($a->product_id)->not->toBeNull()
        ->and(Product::find($a->product_id)->finish_good_code)->toBe('FG-ONLY1');

    $this->actingAs(vaUser('PIE'))->get(route('journey.show', $a->case_id))
        ->assertInertia(fn (Assert $page) => $page->where('case.finish_good_code', 'FG-ONLY1')->where('fgMapping.fg_code', 'FG-ONLY1'));
});

it('falls back to the Assessment FG for a Case that has no product row and backfills it on demand', function () {
    $a = fgOnlyAssessment($this, 'FG-OLD1');
    Product::query()->whereKey($a->product_id)->delete();
    $a->update(['product_id' => null]);
    $a->case->update(['product_id' => null]);

    $this->actingAs(vaUser('PIE'))->get(route('journey.show', $a->case_id))
        ->assertInertia(fn (Assert $page) => $page->where('case.finish_good_code', 'FG-OLD1')->where('fgMapping.fg_code', 'FG-OLD1'));

    $this->artisan('validation:backfill-assessment-products')->assertSuccessful();
    expect($a->refresh()->product_id)->toBeNull();

    $this->artisan('validation:backfill-assessment-products', ['--apply' => true])->assertSuccessful();
    expect($a->refresh()->product_id)->not->toBeNull()->and($a->case->refresh()->product_id)->toBe($a->product_id);
});

/*
 * Pop-up overview of a Check Tooling from the PIE card.
 */

it('returns a Check Tooling overview for the pop-up and says whether it is linked here', function () {
    $a = vaAssessment();
    $tooling = vaTooling(vaUser('PRNI'));
    $tooling->update(['need_invest' => 'NO']);
    ToolingItem::create(['tooling_id' => $tooling->id, 'tool' => 'Mandrel', 'actual' => 'Ada', 'status' => 'OK', 'sort_order' => 1]);

    $this->actingAs(vaUser('PIE'))->getJson(route('journey.toolings.preview', [$a->case_id, $tooling->id]))
        ->assertOk()
        ->assertJsonPath('product_name', 'Serum Tube 30ml')
        ->assertJsonPath('need_invest', 'NO')
        ->assertJsonPath('items.0.tool', 'Mandrel')
        ->assertJsonPath('linked_here', false)
        ->assertJsonPath('linked_case_id', null);

    $this->actingAs(vaUser('PIE'))->post(route('journey.toolings.store', $a->case_id), ['tooling_id' => $tooling->id]);

    $this->actingAs(vaUser('PIE'))->getJson(route('journey.toolings.preview', [$a->case_id, $tooling->id]))
        ->assertJsonPath('linked_here', true);
});

it('does not preview a missing Check Tooling', function () {
    $a = vaAssessment();

    $this->actingAs(vaUser('PIE'))->getJson(route('journey.toolings.preview', [$a->case_id, 999999]))->assertNotFound();
});
