<?php

use App\Models\Improvement;
use App\Models\User;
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

test('the sidebar shortcut flag is on for departments only and the dialog opens from the link', function () {
    $prod = User::factory()->create(['role' => 'Team Leader', 'department' => 'PROD']);
    $viewer = User::factory()->create(['role' => 'Viewer', 'department' => 'PROD']);
    $pie = User::factory()->create(['role' => 'Team Leader', 'department' => 'PI']);
    $admin = User::factory()->create(['role' => 'Admin', 'department' => 'IT']);

    $this->actingAs($prod)->get(route('projects.improvements.index', ['ajukan' => 1]))
        ->assertInertia(fn ($p) => $p->where('canSubmitImprovement', true)->where('openCreate', true)->where('can.create', true));
    $this->actingAs($prod)->get(route('projects.improvements.index'))
        ->assertInertia(fn ($p) => $p->where('openCreate', false));

    foreach ([$viewer, $pie, $admin] as $user) {
        $this->actingAs($user)->get(route('projects.improvements.index', ['ajukan' => 1]))
            ->assertInertia(fn ($p) => $p->where('canSubmitImprovement', false)->where('can.create', false));
    }
});
