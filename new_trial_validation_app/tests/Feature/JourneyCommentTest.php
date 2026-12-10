<?php

use App\Models\JourneyComment;
use App\Models\Notification;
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
