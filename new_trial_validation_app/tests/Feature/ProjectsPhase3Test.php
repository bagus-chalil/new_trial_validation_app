<?php

use App\Models\ActivityLog;
use App\Models\Improvement;
use App\Models\ImprovementFile;
use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\User;
use App\Services\Ai\Bot\Data\DataCatalog;
use App\Services\Projects\ProjectDashboard;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('project_files');
});

function improvementPayload(array $overrides = []): array
{
    return array_merge([
        'title' => 'Reduce changeover time',
        'department' => 'PROD',
        'type' => 'Quality',
        'issue' => 'Changeover takes 90 minutes.',
        'background' => 'Manual cleaning.',
        'links' => "https://example.test/a\nhttps://example.test/b\n",
        'files' => [UploadedFile::fake()->image('condition.jpg')],
    ], $overrides);
}

function piUser(): User
{
    return User::factory()->create(['role' => 'Team Leader', 'department' => 'PI']);
}

test('gantt renders stages and milestones and filters by project and status', function () {
    $user = User::factory()->create(['role' => 'Viewer', 'department' => 'PIE']);
    $a = Project::create(['name' => 'Alpha', 'status' => 'On Progress', 'pic_name' => 'Zahra', 'start_date' => '2026-01-01', 'end_date' => '2026-06-30']);
    $b = Project::create(['name' => 'Beta', 'status' => 'Completed', 'pic_name' => 'Rozy']);
    ProjectStage::create(['project_id' => $a->id, 'name' => 'Design', 'status' => 'On Progress', 'plan_start' => '2026-01-01', 'plan_end' => '2026-02-01', 'progress' => 40, 'is_parallel' => true]);
    $a->milestones()->create(['name' => 'FAT', 'due_date' => '2026-03-01', 'status' => 'Pending']);
    Project::create(['name' => 'Gone', 'status' => 'On Progress', 'deleted_at' => now()]);

    $this->actingAs($user)->get(route('projects.gantt'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('projects/gantt')
            ->has('projects', 1)
            ->where('showCompleted', false)
            ->where('completedCount', 1)
            ->where('projects.0.name', 'Alpha')
            ->where('projects.0.stages.0.is_parallel', true)
            ->where('projects.0.milestones.0.name', 'FAT'));

    // Finished projects are hidden by default and only appear on request.
    $this->actingAs($user)->get(route('projects.gantt', ['show_completed' => 1]))
        ->assertInertia(fn ($page) => $page->has('projects', 2)->where('showCompleted', true));

    $this->actingAs($user)->get(route('projects.gantt', ['status' => 'Completed']))
        ->assertInertia(fn ($page) => $page->has('projects', 1)->where('projects.0.id', $b->id));

    $this->actingAs($user)->get(route('projects.gantt', ['project' => $a->id]))
        ->assertInertia(fn ($page) => $page->has('projects', 1)->where('projects.0.id', $a->id));

    $this->actingAs($user)->get(route('projects.gantt', ['pic' => 'Rozy', 'show_completed' => 1]))
        ->assertInertia(fn ($page) => $page->has('projects', 1)->where('projects.0.id', $b->id));
});

test('gantt can group projects by category and lists the categories', function () {
    $user = User::factory()->create(['role' => 'Viewer', 'department' => 'PIE']);
    Project::create(['name' => 'P1', 'status' => 'On Progress', 'category' => 'Quality', 'start_date' => '2026-01-01']);
    Project::create(['name' => 'P2', 'status' => 'On Progress', 'category' => 'Improvement', 'start_date' => '2026-02-01']);
    Project::create(['name' => 'P3', 'status' => 'On Progress', 'category' => 'Quality', 'start_date' => '2026-03-01']);

    $this->actingAs($user)->get(route('projects.gantt', ['group' => 1]))
        ->assertInertia(fn ($page) => $page
            ->where('grouped', true)
            ->where('categories', ['Improvement', 'Quality'])
            ->where('projects.0.category', 'Improvement')
            ->where('projects.1.category', 'Quality')
            ->where('projects.2.category', 'Quality'));
});

test('any non-viewer submits an improvement and a viewer cannot', function () {
    $contributor = User::factory()->create(['role' => 'Team Leader', 'department' => 'PROD']);

    $this->actingAs($contributor)->post(route('projects.improvements.store'), improvementPayload())
        ->assertRedirect();

    $improvement = Improvement::firstOrFail();
    expect($improvement->status)->toBe('Baru')
        ->and($improvement->decision)->toBe('Pending')
        ->and($improvement->submitted_by_user_id)->toBe($contributor->id)
        ->and($improvement->links)->toBe(['https://example.test/a', 'https://example.test/b']);
    expect(ActivityLog::where('module', 'IMPROVEMENT')->where('action', 'CREATE')->count())->toBe(1);

    // An operator account (Viewer, no team) submits too, and only sees its own request.
    $operator = User::factory()->create(['role' => 'Viewer', 'department' => null]);
    $this->actingAs($operator)->post(route('projects.improvements.store'), improvementPayload())->assertRedirect();
    expect(Improvement::where('submitted_by_user_id', $operator->id)->count())->toBe(1);
    $this->actingAs($operator)->get(route('projects.improvements.index'))
        ->assertInertia(fn ($page) => $page->has('items', 1)->where('can.create', true)->where('can.create_project', false));
    $this->actingAs($operator)->get(route('projects.improvements.show', $improvement))->assertForbidden();

    $this->actingAs($contributor)->post(route('projects.improvements.store'), ['title' => ''])
        ->assertSessionHasErrors(['title', 'issue', 'background', 'files']);
});

test('a new improvement request needs evidence, which is stored with it', function () {
    $dept = User::factory()->create(['role' => 'Team Leader', 'department' => 'PROD']);
    $store = fn (array $overrides) => $this->actingAs($dept)->post(route('projects.improvements.store'), improvementPayload($overrides));

    $store(['files' => []])->assertSessionHasErrors(['files' => __('improvements.errors.files_required')]);
    $store(['background' => ''])->assertSessionHasErrors('background');
    // One refused file saves nothing, not even the good one next to it.
    $store(['files' => [UploadedFile::fake()->image('ok.jpg'), UploadedFile::fake()->create('shell.php', 1)]])->assertSessionHasErrors('files');
    $store(['files' => array_fill(0, 11, UploadedFile::fake()->image('many.jpg'))])->assertSessionHasErrors('files');
    expect(Improvement::count())->toBe(0)->and(ImprovementFile::count())->toBe(0);
    expect(Storage::disk('project_files')->allFiles())->toBe([]);

    $store([
        'files' => [UploadedFile::fake()->image('condition.jpg'), UploadedFile::fake()->create('line3.mp4', 200, 'video/mp4')],
        'file_description' => 'Tutup miring di line 3',
    ])->assertSessionHasNoErrors();

    $files = ImprovementFile::where('improvement_id', Improvement::sole()->id)->orderBy('id')->get();
    expect($files->pluck('file_name')->all())->toBe(['condition.jpg', 'line3.mp4'])
        ->and($files->pluck('phase')->unique()->all())->toBe(['before'])
        ->and($files[0]->description)->toBe('Tutup miring di line 3');
    Storage::disk('project_files')->assertExists($files->pluck('stored_name')->all());

    // Editing the text later does not ask for the files again.
    $this->actingAs($dept)->put(route('projects.improvements.update', Improvement::sole()), array_diff_key(improvementPayload(['title' => 'Edited']), ['files' => 1]))
        ->assertSessionHasNoErrors();
});

test('PIE and Admin file a Self Improvement as a Project and never as a request', function () {
    $pie = piUser();

    // The request form is for other departments; PIE is turned away with a hint.
    $this->actingAs($pie)->post(route('projects.improvements.store'), improvementPayload())->assertForbidden();
    expect(Improvement::count())->toBe(0);

    $this->actingAs($pie)->post(route('projects.store'), [
        'name' => 'Faster changeover',
        'category' => 'Improvement',
        'status' => 'Not Started',
        'priority' => 'Medium',
        'pic_user_id' => $pie->id,
    ])->assertRedirect();

    $project = Project::firstOrFail();
    $mirror = Improvement::firstOrFail();
    expect($mirror->source)->toBe('self')
        ->and($mirror->project_id)->toBe($project->id)
        ->and($mirror->status)->toBe('Disetujui')
        ->and($mirror->decision)->toBe('To Project')
        ->and($mirror->submitted_by_user_id)->toBe($pie->id);

    // Saving the project again never writes a second mirror.
    $this->actingAs($pie)->put(route('projects.update', $project), [
        'name' => 'Faster changeover v2', 'category' => 'Improvement', 'status' => 'On Progress',
        'priority' => 'High', 'pic_user_id' => $pie->id,
    ])->assertRedirect();
    expect(Improvement::count())->toBe(1);

    // A normal project (other category) leaves the improvement list alone.
    $this->actingAs($pie)->post(route('projects.store'), [
        'name' => 'New line', 'category' => 'Machine', 'status' => 'Not Started', 'priority' => 'Low', 'pic_user_id' => $pie->id,
    ])->assertRedirect();
    expect(Improvement::count())->toBe(1);

    // Everybody may follow the projects, nobody outside PIE can create one or see the finance pages.
    $outsider = User::factory()->create(['role' => 'Staff', 'department' => 'PROD']);
    $this->actingAs($outsider)->post(route('projects.store'), [
        'name' => 'Sneaky', 'category' => 'Improvement', 'status' => 'Not Started', 'priority' => 'Low', 'pic_user_id' => $outsider->id,
    ])->assertForbidden();
    $this->actingAs($outsider)->get(route('projects.index'))->assertOk();
    $this->actingAs($outsider)->get(route('projects.show', $project))->assertOk()
        ->assertInertia(fn ($page) => $page->where('can.update', false)->where('can.finance', false));
    $this->actingAs($outsider)->get(route('projects.gantt'))->assertOk();
    $this->actingAs($outsider)->get(route('projects.dashboard'))->assertOk();
    $this->actingAs($outsider)->get(route('projects.quotations.index'))->assertForbidden();
});

test('a Self Improvement never counts as an incoming request but stays reachable', function () {
    $pie = piUser();
    $this->actingAs($pie)->post(route('projects.store'), [
        'name' => 'PIE own idea', 'category' => 'Improvement', 'status' => 'Not Started', 'priority' => 'Medium', 'pic_user_id' => $pie->id,
    ])->assertRedirect();
    $self = Improvement::where('source', 'self')->firstOrFail();
    $request = Improvement::create(['title' => 'PROD request', 'source' => 'other_department', 'submitted_by_name' => 'Fauzi', 'department' => 'PROD', 'status' => 'Baru', 'decision' => 'Pending']);
    $trial = Improvement::create(['title' => 'Trial request', 'source' => 'trial', 'status' => 'Baru', 'decision' => 'Pending']);

    // Board: requests only, the Self Improvement is one filter away.
    $this->actingAs($pie)->get(route('projects.improvements.index'))
        ->assertInertia(fn ($page) => $page->has('items', 2)->where('items.0.id', $trial->id)->where('items.1.id', $request->id));
    $this->actingAs($pie)->get(route('projects.improvements.index', ['source' => 'self']))
        ->assertInertia(fn ($page) => $page->has('items', 1)->where('items.0.id', $self->id));
    $this->actingAs($pie)->get(route('projects.improvements.show', $self))->assertOk();

    // Dashboard card with its list, and the main Dashboard overview.
    $this->actingAs($pie)->get(route('projects.dashboard'))
        ->assertInertia(fn ($page) => $page->where('cards.improvement.count', 2)->where('cards.improvement.avg_progress', 25)->has('lists.improvement', 2));
    expect(app(ProjectDashboard::class)->overview($pie)['cards']['improvement']['count'])->toBe(2);

    $csv = $this->actingAs($pie)->get(route('projects.export.improvements'))->assertOk()->streamedContent();
    expect($csv)->toContain('PROD request')->toContain('Trial request')->not->toContain('PIE own idea');

    $dataset = app(DataCatalog::class)->datasets()['improvements'];
    expect($dataset['query']($pie)->count())->toBe(2);

    // The project page tells the two origins apart.
    $this->actingAs($pie)->get(route('projects.show', $self->project_id))
        ->assertInertia(fn ($page) => $page->where('improvement.source', 'self'));
    $this->actingAs(piUser())->post(route('projects.improvements.convert', $request))->assertRedirect();
    $this->actingAs($pie)->get(route('projects.show', $request->refresh()->project_id))
        ->assertInertia(fn ($page) => $page->where('improvement.source', 'other_department')->where('improvement.submitted_by_name', 'Fauzi'));
});

test('an improvement request from another department is stamped with its kind on the server and cannot be tampered with', function () {
    $dept = User::factory()->create(['role' => 'Team Leader', 'department' => 'PROD']);

    // A client-sent source is ignored; so is a trial it may not view.
    $this->actingAs($dept)->post(route('projects.improvements.store'), improvementPayload(['source' => 'self', 'from_trial' => 999999]))
        ->assertRedirect();
    $improvement = Improvement::firstOrFail();
    expect($improvement->source)->toBe('other_department')
        ->and($improvement->source_trial_id)->toBeNull();

    // Department and type must come from the masters.
    $this->actingAs($dept)->post(route('projects.improvements.store'), improvementPayload(['department' => 'Made Up Dept']))
        ->assertSessionHasErrors('department');
    $this->actingAs($dept)->post(route('projects.improvements.store'), improvementPayload(['type' => 'Made Up Type']))
        ->assertSessionHasErrors('type');
    expect(Improvement::count())->toBe(1);

    // Only PIE decides; a self-filed request is never decided by its own submitter.
    $this->actingAs($dept)->post(route('projects.improvements.review', $improvement), ['status' => 'Disetujui', 'decision' => 'To Project'])
        ->assertForbidden();
    $this->actingAs($dept)->post(route('projects.improvements.convert', $improvement))->assertForbidden();
    $this->actingAs($dept)->post(route('projects.improvements.close', $improvement))->assertForbidden();

    // A PIE account that filed one (e.g. from a trial) cannot approve their own submission.
    $pie = piUser();
    $own = Improvement::create(['title' => 'PIE own', 'source' => 'trial', 'submitted_by_user_id' => $pie->id, 'status' => 'Baru', 'decision' => 'Pending']);
    $this->actingAs($pie)->post(route('projects.improvements.convert', $own))->assertForbidden();
    $otherPie = piUser();
    $this->actingAs($otherPie)->post(route('projects.improvements.convert', $own))->assertRedirect();

    // The source filter narrows the PIE list; contributors still only see their own.
    $this->actingAs($otherPie)->get(route('projects.improvements.index', ['source' => 'trial']))
        ->assertInertia(fn ($page) => $page->has('items', 1)->where('items.0.source', 'trial'));
});

test('a requester can open the project they caused, but not when the portfolio is closed to them', function () {
    $dept = User::factory()->create(['role' => 'Team Leader', 'department' => 'PROD']);
    $pie = piUser();
    $improvement = Improvement::create(['title' => 'Mine', 'source' => 'other_department', 'submitted_by_user_id' => $dept->id, 'status' => 'Review PI', 'decision' => 'Pending']);

    $this->actingAs($pie)->post(route('projects.improvements.convert', $improvement))->assertRedirect();

    $this->actingAs($dept)->get(route('projects.improvements.show', $improvement))
        ->assertInertia(fn ($page) => $page->where('project.can_open', true));
    config(['projects.observer_departments' => ['BM']]);
    $this->actingAs($dept)->get(route('projects.improvements.show', $improvement))
        ->assertInertia(fn ($page) => $page->where('project.can_open', false));
    $this->actingAs($pie)->get(route('projects.improvements.show', $improvement))
        ->assertInertia(fn ($page) => $page->where('project.can_open', true));
});

test('a contributor sees only own improvements while PI and staff see all', function () {
    $owner = User::factory()->create(['role' => 'Team Leader']);
    $other = User::factory()->create(['role' => 'Team Leader']);
    $mine = Improvement::create(['title' => 'Mine', 'submitted_by_user_id' => $owner->id, 'status' => 'Baru', 'decision' => 'Pending']);
    $theirs = Improvement::create(['title' => 'Theirs', 'submitted_by_user_id' => $other->id, 'status' => 'Baru', 'decision' => 'Pending']);

    $this->actingAs($owner)->get(route('projects.improvements.index'))
        ->assertInertia(fn ($page) => $page->has('items', 1)->where('items.0.id', $mine->id));
    $this->actingAs($owner)->get(route('projects.improvements.show', $theirs))->assertForbidden();

    $this->actingAs(piUser())->get(route('projects.improvements.index'))
        ->assertInertia(fn ($page) => $page->has('items', 2));
    // A Staff account of another department is just a contributor: no peeking either.
    $this->actingAs(User::factory()->create(['role' => 'Staff', 'department' => 'QAC']))
        ->get(route('projects.improvements.show', $theirs))->assertForbidden();
    $this->actingAs(User::factory()->create(['role' => 'Viewer', 'department' => 'PIE']))
        ->get(route('projects.improvements.show', $theirs))->assertOk();
});

test('the owner edits only while status is Baru', function () {
    $owner = User::factory()->create(['role' => 'Team Leader']);
    $improvement = Improvement::create(['title' => 'Old', 'submitted_by_user_id' => $owner->id, 'status' => 'Baru', 'decision' => 'Pending']);

    $this->actingAs($owner)->put(route('projects.improvements.update', $improvement), improvementPayload(['title' => 'New title']))
        ->assertRedirect();
    expect($improvement->fresh()->title)->toBe('New title');

    $improvement->update(['status' => 'Review PI']);
    $this->actingAs($owner)->put(route('projects.improvements.update', $improvement), improvementPayload(['title' => 'Late edit']))
        ->assertForbidden();
    expect($improvement->fresh()->title)->toBe('New title');
});

test('PI reviews with status decision and feedback and the owner cannot', function () {
    $owner = User::factory()->create(['role' => 'Team Leader']);
    $improvement = Improvement::create(['title' => 'X', 'submitted_by_user_id' => $owner->id, 'status' => 'Baru', 'decision' => 'Pending']);

    $this->actingAs($owner)->post(route('projects.improvements.review', $improvement), ['status' => 'Disetujui', 'decision' => 'Suggestion Only'])
        ->assertForbidden();

    $pi = piUser();
    $this->actingAs($pi)->post(route('projects.improvements.review', $improvement), [
        'status' => 'Menunggu Data',
        'decision' => 'Pending',
        'pi_feedback' => 'Need cycle time data',
    ])->assertRedirect();

    $improvement->refresh();
    expect($improvement->status)->toBe('Menunggu Data')
        ->and($improvement->pi_owner)->toBe($pi->name)
        ->and($improvement->feedback_log)->toHaveCount(1)
        ->and($improvement->feedback_log[0]['text'])->toBe('Need cycle time data');

    $this->actingAs($pi)->post(route('projects.improvements.review', $improvement), ['status' => 'Nope', 'decision' => 'Pending'])
        ->assertSessionHasErrors('status');
});

test('To Project creates a pre-filled project once and links it back', function () {
    $submitter = User::factory()->create(['role' => 'Staff']);
    $improvement = Improvement::create([
        'title' => 'Faster filling',
        'department' => 'PROD',
        'issue' => 'Slow line',
        'goals' => '+10% output',
        'submitted_by_user_id' => $submitter->id,
        'status' => 'Review PI',
        'decision' => 'Pending',
    ]);

    $this->actingAs(User::factory()->create(['role' => 'Team Leader', 'department' => 'PROD']))
        ->post(route('projects.improvements.convert', $improvement))->assertForbidden();

    $pi = piUser();
    $this->actingAs($pi)->post(route('projects.improvements.convert', $improvement))
        ->assertRedirect();

    $improvement->refresh();
    $project = Project::findOrFail($improvement->project_id);
    expect($project->name)->toBe('Faster filling')
        ->and($project->category)->toBe('Improvement')
        // Only PIE opens projects, so the approving PIE owns it, not the requesting department.
        ->and($project->pic_user_id)->toBe($pi->id)
        ->and($project->description)->toContain('Slow line')
        ->and($improvement->decision)->toBe('To Project')
        ->and($improvement->status)->toBe('Disetujui');

    $this->actingAs($pi)->post(route('projects.improvements.convert', $improvement))
        ->assertSessionHasErrors('convert');
    expect(Project::count())->toBe(1);
});

test('improvement files upload download and delete with script and mime guards', function () {
    $owner = User::factory()->create(['role' => 'Team Leader']);
    $improvement = Improvement::create(['title' => 'F', 'submitted_by_user_id' => $owner->id, 'status' => 'Baru', 'decision' => 'Pending']);

    $this->actingAs($owner)->post(route('projects.improvements.files.store', $improvement), [
        'file' => UploadedFile::fake()->create('evidence.pdf', 20, 'application/pdf'),
        'description' => 'photo',
    ])->assertRedirect();

    $file = ImprovementFile::firstOrFail();
    Storage::disk('project_files')->assertExists($file->stored_name);

    $this->actingAs($owner)->get(route('projects.improvements.files.show', [$improvement, $file]))->assertOk();
    $this->actingAs(User::factory()->create(['role' => 'Team Leader']))
        ->get(route('projects.improvements.files.show', [$improvement, $file]))->assertForbidden();

    $this->actingAs($owner)->post(route('projects.improvements.files.store', $improvement), [
        'file' => UploadedFile::fake()->create('shell.php', 1),
    ])->assertSessionHasErrors('file');
    expect(ImprovementFile::count())->toBe(1);

    $this->actingAs($owner)->delete(route('projects.improvements.files.destroy', [$improvement, $file]))->assertRedirect();
    expect(ImprovementFile::count())->toBe(0)->and(ImprovementFile::withTrashed()->find($file->id)->deleted_by)->toBe($owner->id);
    Storage::disk('project_files')->assertExists($file->stored_name);
});

test('only admin deletes an improvement (soft delete)', function () {
    $improvement = Improvement::create(['title' => 'D', 'status' => 'Baru', 'decision' => 'Pending']);

    $this->actingAs(piUser())->delete(route('projects.improvements.destroy', $improvement))->assertForbidden();
    $this->actingAs(User::factory()->create(['role' => 'Admin']))->delete(route('projects.improvements.destroy', $improvement))
        ->assertRedirect(route('projects.improvements.index'));

    expect($improvement->fresh()->deleted_at)->not->toBeNull();
    $this->actingAs(piUser())->get(route('projects.improvements.show', $improvement))->assertNotFound();
});

test('my work lists the improvements PI still has to review', function () {
    $user = User::factory()->create(['role' => 'Staff', 'department' => 'PI']);
    Project::create(['name' => 'Mine', 'status' => 'On Progress', 'pic_user_id' => $user->id]);
    Project::create(['name' => 'Done', 'status' => 'Completed', 'pic_user_id' => $user->id]);
    Project::create(['name' => 'Other', 'status' => 'On Progress', 'pic_user_id' => User::factory()->create()->id]);
    Improvement::create(['title' => 'Mine open', 'submitted_by_user_id' => $user->id, 'status' => 'Baru', 'decision' => 'Pending']);
    Improvement::create(['title' => 'Mine done', 'submitted_by_user_id' => $user->id, 'status' => 'Disetujui', 'decision' => 'To Project']);
    Improvement::create(['title' => 'Someone else', 'status' => 'Review PI', 'decision' => 'Pending']);

    $this->actingAs($user)->get(route('my-work'))
        ->assertInertia(fn ($page) => $page
            ->where('pending.todo', fn ($todo) => collect($todo)->where('doc', 'improvement')->pluck('product')->all() === ['Someone else']));
});

test('imported legacy history shows in the project detail', function () {
    $user = User::factory()->create(['role' => 'Viewer', 'department' => 'PIE']);
    $project = Project::create(['name' => 'Legacy', 'status' => 'On Progress', 'legacy_id' => 'abc-123']);
    ActivityLog::create(['user_name' => 'Zahra', 'action' => 'LEGACY_LOG', 'module' => 'PROJECT', 'record_id' => 'legacy:log-1', 'record_label' => 'old note', 'new_data' => json_encode(['scope' => 'abc-123', 'text' => 'old note'])]);
    ActivityLog::create(['user_name' => 'Zahra', 'action' => 'LEGACY_LOG', 'module' => 'PROJECT', 'record_id' => 'legacy:log-2', 'record_label' => 'not mine', 'new_data' => json_encode(['scope' => 'abc-1234', 'text' => 'not mine'])]);

    $this->actingAs($user)->get(route('projects.show', $project))
        ->assertInertia(fn ($page) => $page->has('logs', 1)
            ->where('logs.0.action', 'LEGACY_LOG')
            ->where('logs.0.detail', 'old note'));
});

test('imported legacy feedback entries are normalised for display', function () {
    config(['app.timezone' => 'Asia/Jakarta']);
    $improvement = Improvement::create([
        'title' => 'Legacy', 'status' => 'Disetujui', 'decision' => 'To Project',
        'feedback_log' => [
            ['at' => 1794289531409, 'by' => 'Rozy', 'status' => 'Disetujui', 'decision' => 'To Project', 'feedback' => 'Try a design first', 'action' => ''],
            ['at' => 1794289531410, 'by' => 'Rozy', 'status' => 'Disetujui', 'decision' => 'To Project', 'feedback' => 'Try a design first', 'action' => 'Project created: PRJ-046'],
            ['at' => '2026-11-20 10:00:00', 'by' => 'Admin', 'status' => 'Disetujui', 'decision' => 'To Project', 'text' => 'Ok'],
        ],
    ]);

    $this->actingAs(User::factory()->create(['role' => 'Admin']))
        ->get(route('projects.improvements.show', $improvement))
        ->assertInertia(fn ($page) => $page
            ->where('improvement.feedback_log.0.at', '2026-11-10 12:45')
            ->where('improvement.feedback_log.0.text', 'Try a design first')
            ->where('improvement.feedback_log.1.text', "Try a design first\nProject created: PRJ-046")
            ->where('improvement.feedback_log.2.at', '2026-11-20 10:00:00')
            ->where('improvement.feedback_log.2.text', 'Ok'));
});

test('improvement lang group has id en ko parity', function () {
    $keys = fn (string $locale) => array_keys(Arr::dot(require lang_path("$locale/improvements.php")));

    expect($keys('en'))->toEqualCanonicalizing($keys('id'))
        ->and($keys('ko'))->toEqualCanonicalizing($keys('id'));
});
