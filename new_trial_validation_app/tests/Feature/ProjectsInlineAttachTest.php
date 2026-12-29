<?php

use App\Models\ActivityLog;
use App\Models\Improvement;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\ProjectQuotation;
use App\Models\ProjectStage;
use App\Models\ProjectStageLink;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function inlinePdf(string $name = 'spec.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");
}

function inlineQuotationPayload(array $extra = []): array
{
    return $extra + [
        'vendor_name' => 'PT Keosan',
        'currency' => 'IDR',
        'amount' => 1000,
        'status' => 'Diterima',
    ];
}

beforeEach(function () {
    Storage::fake('project_files');
    $this->staff = User::factory()->create(['role' => 'Staff', 'department' => 'PIE']);
    $this->project = Project::create(['name' => 'P', 'pic_user_id' => $this->staff->id]);
});

test('a quotation can be created with its file in one save, and a new file replaces the old one', function () {
    $this->actingAs($this->staff)
        ->post(route('projects.quotations.store', $this->project), inlineQuotationPayload(['file' => inlinePdf('q1.pdf')]))
        ->assertRedirect()->assertSessionHasNoErrors();

    $quotation = ProjectQuotation::firstOrFail();
    $first = ProjectFile::findOrFail($quotation->file_id);
    expect($first->context)->toBe('quotation')->and($first->file_name)->toBe('q1.pdf');
    Storage::disk('project_files')->assertExists($first->stored_name);

    $this->actingAs($this->staff)
        ->put(route('projects.quotations.update', [$this->project, $quotation]), inlineQuotationPayload(['file' => inlinePdf('q2.pdf')]))
        ->assertSessionHasNoErrors();

    $quotation->refresh();
    expect(ProjectFile::findOrFail($quotation->file_id)->file_name)->toBe('q2.pdf');
});

test('editing a quotation without a file keeps the existing file', function () {
    $this->actingAs($this->staff)->post(route('projects.quotations.store', $this->project), inlineQuotationPayload(['file' => inlinePdf()]));
    $quotation = ProjectQuotation::firstOrFail();
    $fileId = $quotation->file_id;

    $this->actingAs($this->staff)
        ->put(route('projects.quotations.update', [$this->project, $quotation]), inlineQuotationPayload(['vendor_name' => 'PT Baru']))
        ->assertSessionHasNoErrors();

    expect($quotation->fresh()->file_id)->toBe($fileId)->and($quotation->fresh()->vendor_name)->toBe('PT Baru');
});

test('a refused quotation file saves nothing', function () {
    $this->actingAs($this->staff)
        ->post(route('projects.quotations.store', $this->project), inlineQuotationPayload([
            'file' => UploadedFile::fake()->createWithContent('run.php', '<?php echo 1;'),
        ]))
        ->assertSessionHasErrors('file');

    expect(ProjectQuotation::count())->toBe(0)->and(ProjectFile::count())->toBe(0);
});

test('a stage can be saved with several documentation files and a description', function () {
    $this->actingAs($this->staff)
        ->post(route('projects.stages.store', $this->project), [
            'name' => 'Fabrication', 'progress' => 10, 'status' => 'On Progress',
            'files' => [inlinePdf('a.pdf'), inlinePdf('b.pdf')],
            'file_description' => 'Foto progres minggu 1',
        ])
        ->assertRedirect()->assertSessionHasNoErrors();

    $stage = ProjectStage::firstOrFail();
    $files = ProjectFile::where('stage_id', $stage->id)->get();
    expect($files)->toHaveCount(2)
        ->and($files->pluck('context')->unique()->all())->toBe(['stage'])
        ->and($files->pluck('description')->unique()->all())->toBe(['Foto progres minggu 1']);
});

test('a refused stage file rolls the whole stage save back', function () {
    $this->actingAs($this->staff)
        ->post(route('projects.stages.store', $this->project), [
            'name' => 'Fabrication', 'progress' => 10, 'status' => 'On Progress',
            'files' => [inlinePdf('a.pdf'), UploadedFile::fake()->createWithContent('x.exe', 'MZ')],
        ])
        ->assertSessionHasErrors('files');

    expect(ProjectStage::count())->toBe(0)->and(ProjectFile::count())->toBe(0);
});

test('choosing a quotation un-chooses the previous one and copies the vendor to the project', function () {
    $post = fn (array $p) => $this->actingAs($this->staff)->post(route('projects.quotations.store', $this->project), inlineQuotationPayload($p))->assertSessionHasNoErrors();

    $post(['vendor_name' => 'PT A', 'status' => 'Terpilih']);
    expect($this->project->fresh()->vendor)->toBe('PT A');

    $post(['vendor_name' => 'PT B', 'status' => 'Terpilih']);

    expect(ProjectQuotation::where('vendor_name', 'PT A')->value('status'))->toBe('Diterima')
        ->and(ProjectQuotation::where('vendor_name', 'PT B')->value('status'))->toBe('Terpilih')
        ->and(ProjectQuotation::where('status', 'Terpilih')->count())->toBe(1)
        ->and($this->project->fresh()->vendor)->toBe('PT B');
});

test('a file description can be edited after upload; a viewer cannot', function () {
    $this->actingAs($this->staff)->post(route('projects.files.store', $this->project), ['context' => 'project', 'file' => inlinePdf()]);
    $file = ProjectFile::firstOrFail();

    $this->actingAs($this->staff)
        ->put(route('projects.files.update', [$this->project, $file]), ['description' => 'Kondisi nozzle setelah trial'])
        ->assertSessionHasNoErrors();
    expect($file->fresh()->description)->toBe('Kondisi nozzle setelah trial');

    $this->actingAs($this->staff)->put(route('projects.files.update', [$this->project, $file]), ['description' => '  '])->assertSessionHasNoErrors();
    expect($file->fresh()->description)->toBeNull();

    $viewer = User::factory()->create(['role' => 'Viewer', 'department' => 'PIE']);
    $this->actingAs($viewer)->put(route('projects.files.update', [$this->project, $file]), ['description' => 'x'])->assertForbidden();
});

test('CSV exports: finance ones stay gated, formulas are neutralised, improvements are scoped', function () {
    $this->project->update(['name' => '=HYPERLINK("http://x")', 'code' => 'PRJ-9']);
    ProjectQuotation::create(['project_id' => $this->project->id, 'vendor_name' => 'PT A', 'currency' => 'IDR', 'amount' => 5, 'status' => 'Diterima']);

    $projects = $this->actingAs($this->staff)->get(route('projects.export.projects'));
    $projects->assertOk();
    expect($projects->streamedContent())->toContain('PRJ-9')->and($projects->streamedContent())->toContain("'=HYPERLINK");

    $this->actingAs($this->staff)->get(route('projects.export.stages'))->assertOk();
    $this->actingAs($this->staff)->get(route('projects.export.improvements'))->assertOk();
    $this->actingAs($this->staff)->get(route('projects.export.quotations'))->assertOk();

    $prod = User::factory()->create(['role' => 'Staff', 'department' => 'PROD']);
    $public = $this->actingAs($prod)->get(route('projects.export.projects'))->assertOk()->streamedContent();
    expect($public)->toContain('PRJ-9')->not->toContain('Budget')
        ->and($projects->streamedContent())->toContain('Budget');
    $this->actingAs($prod)->get(route('projects.export.quotations'))->assertForbidden();
    $this->actingAs($prod)->get(route('projects.export.purchase-orders'))->assertForbidden();

    $admin = User::factory()->create(['role' => 'Admin', 'department' => 'PIE']);
    $this->actingAs($admin)->get(route('projects.export.quotations'))->assertOk();
    $this->actingAs($admin)->get(route('projects.export.purchase-orders'))->assertOk();
});

test('improvement review: reason / suggestion rules and To Project approving', function () {
    $pi = User::factory()->create(['role' => 'Staff', 'department' => 'PIE']);
    $improvement = Improvement::create(['title' => 'Guide', 'submitted_by_user_id' => $this->staff->id, 'status' => 'Review PI']);
    $url = route('projects.improvements.review', $improvement);

    $this->actingAs($pi)->post($url, ['status' => 'Review PI', 'decision' => 'Suggestion Only'])
        ->assertSessionHasErrors(['pi_reason', 'pi_suggestion']);
    $this->actingAs($pi)->post($url, ['status' => 'Ditolak', 'decision' => 'Pending'])
        ->assertSessionHasErrors(['pi_reason']);
    expect($improvement->fresh()->status)->toBe('Review PI');

    $this->actingAs($pi)->post($url, ['status' => 'Review PI', 'decision' => 'To Project'])->assertSessionHasNoErrors();
    expect($improvement->fresh()->status)->toBe('Disetujui');
});

test('the portfolio list sorts by a whitelisted column and ignores anything else', function () {
    Project::create(['name' => 'Zulu', 'pic_user_id' => $this->staff->id]);
    Project::create(['name' => 'Alpha', 'pic_user_id' => $this->staff->id]);

    $names = fn (string $query) => collect($this->actingAs($this->staff)->get(route('projects.index').$query)->viewData('page')['props']['projects']['data'])->pluck('name')->values()->all();

    expect($names('?sort=name&dir=asc')[0])->toBe('Alpha')
        ->and($names('?sort=name&dir=desc')[0])->toBe('Zulu');
    $this->actingAs($this->staff)->get(route('projects.index', ['sort' => 'id; DROP TABLE users']))->assertOk();
});

test('a project cannot be marked Completed while a stage is unfinished', function () {
    ProjectStage::create(['project_id' => $this->project->id, 'name' => 'Open', 'status' => 'On Progress', 'progress' => 40]);
    $payload = ['name' => 'P', 'category' => 'General', 'status' => 'Completed', 'priority' => 'Medium'];

    $this->actingAs($this->staff)->put(route('projects.update', $this->project), $payload)->assertSessionHasErrors('status');

    ProjectStage::query()->update(['status' => 'Completed', 'progress' => 100]);
    $this->actingAs($this->staff)->put(route('projects.update', $this->project), $payload)->assertSessionHasNoErrors();
});

test('the improvement board filters by status and by project origin, and searches the issue text', function () {
    $pi = User::factory()->create(['role' => 'Staff', 'department' => 'PIE']);
    $project = Project::create(['name' => 'Linked']);
    Improvement::create(['title' => 'A', 'status' => 'Baru', 'issue' => 'nozzle bocor', 'submitted_by_user_id' => $this->staff->id]);
    Improvement::create(['title' => 'B', 'status' => 'Disetujui', 'project_id' => $project->id, 'submitted_by_user_id' => $this->staff->id]);

    $titles = fn (array $query) => collect($this->actingAs($pi)->get(route('projects.improvements.index', $query))->viewData('page')['props']['items'])->pluck('title')->sort()->values()->all();

    expect($titles([]))->toBe(['A', 'B'])
        ->and($titles(['status' => 'Baru']))->toBe(['A'])
        ->and($titles(['via' => 'project']))->toBe(['B'])
        ->and($titles(['via' => 'non_project']))->toBe(['A'])
        ->and($titles(['q' => 'nozzle']))->toBe(['A']);
});

test('the project detail shows the improvement form it came from', function () {
    $improvement = Improvement::create(['title' => 'Guide nozzle', 'status' => 'Disetujui', 'project_id' => $this->project->id, 'submitted_by_user_id' => $this->staff->id]);

    $this->actingAs($this->staff)->get(route('projects.show', $this->project))
        ->assertInertia(fn ($page) => $page->where('improvement.id', $improvement->id)->where('improvement.title', 'Guide nozzle'));

    $other = Project::create(['name' => 'No origin', 'pic_user_id' => $this->staff->id]);
    $this->actingAs($this->staff)->get(route('projects.show', $other))
        ->assertInertia(fn ($page) => $page->where('improvement', null));
});

test('stage documentation links need an http(s) url and a description, and can be removed', function () {
    $stage = ProjectStage::create(['project_id' => $this->project->id, 'name' => 'Fabrication']);
    $url = route('projects.stage-links.store', [$this->project, $stage]);

    $this->actingAs($this->staff)->post($url, ['url' => 'javascript:alert(1)', 'description' => 'x'])->assertSessionHasErrors('url');
    $this->actingAs($this->staff)->post($url, ['url' => 'https://cosmax.sharepoint.com/doc', 'description' => ''])->assertSessionHasErrors('description');
    $this->actingAs($this->staff)->post($url, ['url' => 'https://cosmax.sharepoint.com/doc', 'description' => 'Foto trial'])->assertSessionHasNoErrors();

    $link = ProjectStageLink::firstOrFail();
    $this->actingAs($this->staff)->get(route('projects.show', $this->project))
        ->assertInertia(fn ($page) => $page->has('stageLinks', 1)->where('stageLinks.0.description', 'Foto trial'));

    $viewer = User::factory()->create(['role' => 'Viewer', 'department' => 'PIE']);
    $this->actingAs($viewer)->delete(route('projects.stage-links.destroy', [$this->project, $link]))->assertForbidden();

    $this->actingAs($this->staff)->delete(route('projects.stage-links.destroy', [$this->project, $link]))->assertRedirect();
    expect(ProjectStageLink::count())->toBe(0)->and(ProjectStageLink::withTrashed()->count())->toBe(1);
});

test('the reviewer can record result links; only http(s) links are kept', function () {
    $pi = User::factory()->create(['role' => 'Staff', 'department' => 'PIE']);
    $improvement = Improvement::create(['title' => 'Guide', 'submitted_by_user_id' => $this->staff->id, 'status' => 'Review PI']);

    $this->actingAs($pi)->post(route('projects.improvements.review', $improvement), [
        'status' => 'Review PI', 'decision' => 'Pending',
        'after_links_text' => "Hasil trial | https://example.test/a\nhttps://example.test/b\njavascript:alert(1)\nftp://x.test/c",
    ])->assertSessionHasNoErrors();

    expect($improvement->fresh()->after_links)->toBe([
        ['title' => 'Hasil trial', 'url' => 'https://example.test/a'],
        ['title' => '', 'url' => 'https://example.test/b'],
    ]);
});

test('vendor offers filed as ordinary files move to the quotation files, closed to other departments', function () {
    $stage = ProjectStage::create(['project_id' => $this->project->id, 'name' => 'Receive Quotation']);
    $make = fn (string $legacy, array $extra) => ProjectFile::create($extra + [
        'legacy_id' => $legacy, 'project_id' => $this->project->id, 'file_name' => 'offer.pdf', 'mime_type' => 'application/pdf',
        'stored_name' => $legacy.'.pdf', 'description' => '143.000.000',
    ]);
    $copy = $make('8e7c3863-6f0c-0c3b-eff9-72274bcc991c', ['context' => 'stage', 'stage_id' => $stage->id]);
    $vigojet = $make('0f979249-c17b-fe4a-8113-d6ca40bfe071', ['context' => 'project']);
    $photo = $make('not-an-offer', ['context' => 'stage', 'stage_id' => $stage->id]);
    Storage::disk('project_files')->put($copy->stored_name, 'x');
    $quotation = ProjectQuotation::create(['project_id' => $this->project->id, 'vendor_name' => 'Vigojet', 'currency' => 'USD', 'amount' => 21000, 'status' => 'Diterima']);

    $migration = require database_path('migrations/2027_01_08_000002_move_quotation_files_out_of_public_project_files.php');
    $migration->up();
    $migration->up();

    expect($copy->refresh()->context)->toBe('quotation')->and($copy->stage_id)->toBeNull()
        ->and($quotation->refresh()->file_id)->toBe($vigojet->id)
        ->and($photo->refresh()->context)->toBe('stage')
        ->and(ActivityLog::where('action', 'UPDATE_FILE')->count())->toBe(2);

    $this->actingAs($this->staff)->get(route('projects.show', $this->project))->assertInertia(fn ($p) => $p
        ->has('looseQuotationFiles', 1)->where('looseQuotationFiles.0.id', $copy->id)->has('files', 1));
    $this->get(route('projects.files.show', [$this->project, $copy]))->assertOk();

    // The history names quotation files and vendors: only finance reads those lines.
    foreach (['Mengunggah file '.$copy->file_name, 'Mengunggah file PRJ-1_QUOTATION_VENDOR.pdf', 'Mengunggah file foto.jpg'] as $text) {
        ActivityLog::create(['user_name' => 'Rozy', 'action' => 'LEGACY_LOG', 'module' => 'PROJECT', 'record_id' => (string) $this->project->id, 'new_data' => json_encode(['text' => $text]), 'created_at' => now()]);
    }
    ActivityLog::create(['user_name' => 'Rozy', 'action' => 'CREATE_PO', 'module' => 'PROJECT', 'record_id' => (string) $this->project->id, 'created_at' => now()]);
    $history = fn (User $user) => collect($this->actingAs($user)->get(route('projects.show', $this->project))->viewData('page')['props']['logs']);

    $viewer = User::factory()->create(['role' => 'Viewer', 'department' => 'BM']);
    expect($history($this->staff)->where('action', 'LEGACY_LOG'))->toHaveCount(3)
        ->and($history($this->staff)->pluck('action'))->toContain('CREATE_PO')
        ->and($history($viewer)->pluck('detail')->filter()->values()->all())->toBe(['Mengunggah file foto.jpg'])
        ->and($history($viewer)->pluck('action'))->not->toContain('CREATE_PO');

    $this->actingAs($viewer)->get(route('projects.show', $this->project))->assertOk()->assertInertia(fn ($p) => $p
        ->has('looseQuotationFiles', 0)->has('quotations', 0)->has('files', 1)->where('files.0.id', $photo->id));
    $this->get(route('projects.files.show', [$this->project, $copy]))->assertForbidden();
});
