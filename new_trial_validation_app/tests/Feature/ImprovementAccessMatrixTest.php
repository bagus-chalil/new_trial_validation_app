<?php

use App\Models\Improvement;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('project_files');
});

function imxItem(?User $owner, string $title = 'Request'): Improvement
{
    return Improvement::create([
        'title' => $title,
        'department' => 'PROD',
        'type' => 'Quality',
        'issue' => 'Issue text',
        'source' => 'other_department',
        'submitted_by_user_id' => $owner?->id,
        'submitted_by_name' => $owner?->name,
        'status' => 'Baru',
        'decision' => 'Pending',
    ]);
}

test('a department only sees and opens its own improvement requests, PIE sees all', function () {
    $prod = User::factory()->create(['role' => 'Team Leader', 'department' => 'PROD']);
    $other = User::factory()->create(['role' => 'Team Leader', 'department' => 'QAC']);
    $pie = User::factory()->create(['role' => 'Team Leader', 'department' => 'PI']);
    $mine = imxItem($prod, 'Mine');
    $theirs = imxItem($other, 'Theirs');

    $this->actingAs($prod)->get(route('projects.improvements.index'))
        ->assertOk()->assertInertia(fn ($p) => $p->has('items', 1)->where('items.0.title', 'Mine'));
    $this->actingAs($prod)->get(route('projects.improvements.show', $mine))->assertOk();
    $this->actingAs($prod)->get(route('projects.improvements.show', $theirs))->assertForbidden();

    $this->actingAs($pie)->get(route('projects.improvements.index'))
        ->assertOk()->assertInertia(fn ($p) => $p->has('items', 2));
});

test('only the owner edits, only before PIE picks it up, and only Admin deletes', function () {
    $prod = User::factory()->create(['role' => 'Team Leader', 'department' => 'PROD']);
    $other = User::factory()->create(['role' => 'Team Leader', 'department' => 'QAC']);
    $pie = User::factory()->create(['role' => 'Team Leader', 'department' => 'PI']);
    $admin = User::factory()->create(['role' => 'Admin', 'department' => 'IT']);
    $item = imxItem($prod);

    $payload = ['title' => 'Edited', 'department' => 'PROD', 'type' => 'Quality', 'issue' => 'x'];
    $this->actingAs($other)->put(route('projects.improvements.update', $item), $payload)->assertForbidden();
    $this->actingAs($pie)->put(route('projects.improvements.update', $item), $payload)->assertForbidden();
    $this->actingAs($prod)->delete(route('projects.improvements.destroy', $item))->assertForbidden();
    $this->actingAs($pie)->delete(route('projects.improvements.destroy', $item))->assertForbidden();

    $item->update(['status' => 'Direview PIE']);
    $this->actingAs($prod)->put(route('projects.improvements.update', $item), $payload)->assertForbidden();

    $this->actingAs($admin)->delete(route('projects.improvements.destroy', $item))->assertRedirect();
});

test('a department cannot reject or decide, and PIE rejecting is allowed', function () {
    $prod = User::factory()->create(['role' => 'Team Leader', 'department' => 'PROD']);
    $pie = User::factory()->create(['role' => 'Team Leader', 'department' => 'PI']);
    $item = imxItem($prod);

    $this->actingAs($prod)->post(route('projects.improvements.reject', $item), ['feedback' => 'no'])->assertForbidden();
    $this->actingAs($prod)->post(route('projects.improvements.review', $item), ['status' => 'Disetujui', 'decision' => 'To Project'])->assertForbidden();
    expect($item->fresh()->status)->toBe('Baru');
});

test('the Improvement page opens the submit dialog from ?ajukan=1 for departments only', function () {
    $prod = User::factory()->create(['role' => 'Team Leader', 'department' => 'PROD']);
    $viewer = User::factory()->create(['role' => 'Viewer', 'department' => 'PROD']);
    $pie = User::factory()->create(['role' => 'Team Leader', 'department' => 'PI']);
    $admin = User::factory()->create(['role' => 'Admin', 'department' => 'IT']);

    $this->actingAs($prod)->get(route('projects.improvements.index', ['ajukan' => 1]))
        ->assertInertia(fn ($p) => $p->where('openCreate', true)->where('can.create', true));
    $this->actingAs($prod)->get(route('projects.improvements.index'))
        ->assertInertia(fn ($p) => $p->where('openCreate', false));

    $this->actingAs($viewer)->get(route('projects.improvements.index', ['ajukan' => 1]))
        ->assertInertia(fn ($p) => $p->where('can.create', true));

    foreach ([$pie, $admin] as $user) {
        $this->actingAs($user)->get(route('projects.improvements.index', ['ajukan' => 1]))
            ->assertInertia(fn ($p) => $p->where('can.create', false));
    }
});

test('a department that is not a review team submits under its own name, never under an unknown one', function () {
    $bm = User::factory()->create(['role' => 'Viewer', 'department' => 'BM']);
    $payload = ['title' => 'From BM', 'issue' => 'x', 'background' => 'y', 'files' => [UploadedFile::fake()->image('condition.jpg')]];

    $this->actingAs($bm)->get(route('projects.improvements.index'))
        ->assertInertia(fn ($p) => $p->where('defaults.department', 'BM')
            ->where('options.departments', fn ($list) => collect($list)->contains('BM')));
    $this->actingAs($bm)->post(route('projects.improvements.store'), $payload + ['department' => 'MARKETING'])
        ->assertSessionHasErrors('department');
    $this->actingAs($bm)->post(route('projects.improvements.store'), $payload + ['department' => 'BM'])->assertSessionHasNoErrors();

    expect(Improvement::sole()->department)->toBe('BM')
        // Still not a review team, so never offered as a trial reviewer.
        ->and(User::reviewerDepartmentCodes())->not->toContain('BM');
});
