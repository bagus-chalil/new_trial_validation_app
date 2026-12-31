<?php

use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\Tooling;
use App\Models\User;
use App\Services\Pdf\NodePdfAppender;
use App\Services\Pdf\PdfAppender;
use App\Services\Pdf\PdfRenderer;
use App\Support\ToolingOptions;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

function reportUser(): User
{
    return User::factory()->create(['role' => 'Staff', 'department' => 'PRNI']);
}

function reportTooling(array $attrs): Tooling
{
    return Tooling::create(array_merge([
        'npd_no' => '1100/NPD',
        'product_name' => 'Cream Jar',
        'packaging_type' => 'Jar',
        'status' => ToolingOptions::STATUS_APPROVED,
        'need_invest' => 'NO',
    ], $attrs));
}

test('the report lists only finished documents and filters by invest / project / rejected', function () {
    $project = Project::create(['code' => 'PRJ-900', 'name' => 'Tooling invest', 'category' => 'Improvement', 'status' => 'On Track', 'progress' => 40]);

    reportTooling(['npd_no' => 'A-NOINV', 'need_invest' => 'NO']);
    reportTooling(['npd_no' => 'B-NEED', 'need_invest' => 'YES']);
    reportTooling(['npd_no' => 'C-PROJ', 'need_invest' => 'YES', 'project_id' => $project->id]);
    reportTooling(['npd_no' => 'D-REJ', 'status' => ToolingOptions::STATUS_REJECTED]);
    reportTooling(['npd_no' => 'E-QUEUE', 'status' => ToolingOptions::STATUS_PIE_CHECK]);

    $npds = fn ($response) => collect($response->inertiaProps('items'))->pluck('npd_no')->sort()->values()->all();

    $user = reportUser();

    $all = $this->actingAs($user)->get(route('projects.toolings.report'))->assertOk();
    expect($npds($all))->toBe(['A-NOINV', 'B-NEED', 'C-PROJ', 'D-REJ'])
        ->and($all->inertiaProps('kpi.queue'))->toBe(1)
        ->and($all->inertiaProps('counts'))->toBe(['all' => 4, 'need_invest' => 1, 'no_invest' => 1, 'project' => 1, 'rejected' => 1]);

    expect($npds($this->actingAs($user)->get(route('projects.toolings.report', ['filter' => 'need_invest']))))->toBe(['B-NEED'])
        ->and($npds($this->actingAs($user)->get(route('projects.toolings.report', ['filter' => 'no_invest']))))->toBe(['A-NOINV'])
        ->and($npds($this->actingAs($user)->get(route('projects.toolings.report', ['filter' => 'project']))))->toBe(['C-PROJ'])
        ->and($npds($this->actingAs($user)->get(route('projects.toolings.report', ['filter' => 'rejected']))))->toBe(['D-REJ'])
        ->and($npds($this->actingAs($user)->get(route('projects.toolings.report', ['q' => 'c-proj']))))->toBe(['C-PROJ']);
});

test('the CSV export, PDF and Word forms are available to every signed-in user', function () {
    $tooling = reportTooling(['npd_no' => '1200/NPD/PKD/11/2026', 'product_name' => 'Micellar Refill']);
    $user = reportUser();

    $csv = $this->actingAs($user)->get(route('projects.toolings.report.export'))->assertOk();
    expect($csv->headers->get('content-type'))->toContain('text/csv')
        ->and($csv->streamedContent())->toContain('Micellar Refill');

    $this->actingAs($user)->get(route('projects.toolings.pdf', $tooling))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    $word = $this->actingAs($user)->get(route('projects.toolings.word', $tooling))->assertOk();
    expect($word->headers->get('content-type'))->toContain('application/msword')
        ->and($word->getContent())->toContain('Packaging Proposal to Production Check')
        ->and($word->getContent())->toContain('Micellar Refill');

});

test('only an admin gets the delete button on the report and deleting returns to the report', function () {
    $tooling = reportTooling(['npd_no' => 'DEL-1']);

    $staff = $this->actingAs(reportUser())->get(route('projects.toolings.report'))->assertOk();
    expect($staff->inertiaProps('items.0.can_delete'))->toBeFalse();

    $admin = User::factory()->create(['role' => 'Admin']);
    $page = $this->actingAs($admin)->get(route('projects.toolings.report'))->assertOk();
    expect($page->inertiaProps('items.0.can_delete'))->toBeTrue();

    $this->actingAs($admin)->delete(route('projects.toolings.destroy', $tooling), ['from' => 'report'])
        ->assertRedirect(route('projects.toolings.report'));

    expect(Tooling::whereNull('deleted_at')->where('id', $tooling->id)->exists())->toBeFalse();
});

test('the PDF form prints the attached pictures but not deleted, missing or non-image files', function () {
    Storage::fake('project_files');
    $tooling = reportTooling(['npd_no' => 'PHOTO-1']);

    $attach = function (string $stored, bool $onDisk = true) use ($tooling): ProjectFile {
        if ($onDisk) {
            Storage::disk('project_files')->put($stored, 'content of '.$stored);
        }

        return ProjectFile::create([
            'tooling_id' => $tooling->id,
            'context' => 'tooling',
            'file_name' => $stored,
            'mime_type' => 'application/octet-stream',
            'size_bytes' => 10,
            'stored_name' => $stored,
            'uploaded_by_name' => 'Tester',
        ]);
    };

    $attach('photo.jpeg');
    $attach('sample.png');
    $attach('drawing.pdf');
    $attach('gone.jpg', onDisk: false);
    $attach('deleted.jpg')->delete();

    $renderer = new class implements PdfRenderer
    {
        public string $html = '';

        public function render(string $html, array $options = []): string
        {
            $this->html = $html;

            return '%PDF-1.4';
        }
    };
    app()->instance(PdfRenderer::class, $renderer);

    $this->actingAs(reportUser())->get(route('projects.toolings.pdf', $tooling))->assertOk();

    expect($renderer->html)
        ->toContain('data:image/jpeg;base64,'.base64_encode('content of photo.jpeg'))
        ->toContain('data:image/png;base64,'.base64_encode('content of sample.png'))
        ->and(substr_count($renderer->html, '<img '))->toBe(2)
        ->and($renderer->html)->toContain('gone.jpg</b> (File not found)')
        ->not->toContain('deleted.jpg');
});

/** @param  array<string, string>  $files  file name => content */
function attachToTooling(Tooling $tooling, array $files): void
{
    foreach ($files as $name => $content) {
        $stored = md5($name).'.'.pathinfo($name, PATHINFO_EXTENSION);
        Storage::disk('project_files')->put($stored, $content);
        ProjectFile::create([
            'tooling_id' => $tooling->id, 'context' => 'tooling', 'file_name' => $name, 'mime_type' => 'application/octet-stream',
            'size_bytes' => strlen($content), 'stored_name' => $stored, 'uploaded_by_name' => 'Tester',
        ]);
    }
}

test('attached PDFs are printed behind the form and other documents are named in row 12', function () {
    Storage::fake('project_files');
    $tooling = reportTooling(['npd_no' => 'PDF-1']);
    attachToTooling($tooling, ['Print Area Ø30.pdf' => 'pdf', 'spec.docx' => 'docx']);

    $print = $this->actingAs(reportUser())->get(route('projects.toolings.pdf', $tooling))->assertOk()->getContent();
    expect($print)->toContain('Print Area Ø30.pdf</b> (Attachment 1, printed on the pages behind)')
        ->toContain('spec.docx</b> (Open it in the app)')
        ->toContain('APPENDED Attachment 1: Print Area Ø30.pdf');

    $word = $this->actingAs(reportUser())->get(route('projects.toolings.word', $tooling))->assertOk()->getContent();
    expect($word)->toContain('Print Area Ø30.pdf</b> (Open it in the app)');
});

test('the form still prints when the attachments cannot be combined', function () {
    Storage::fake('project_files');
    $tooling = reportTooling(['npd_no' => 'PDF-2']);
    attachToTooling($tooling, ['drawing.pdf' => 'pdf']);
    app()->instance(PdfAppender::class, new class implements PdfAppender
    {
        public function append(string $pdf, array $attachments): string
        {
            throw new RuntimeException('Node was not found.');
        }
    });

    $print = $this->actingAs(reportUser())->get(route('projects.toolings.pdf', $tooling))->assertOk()->getContent();
    expect($print)->toContain('drawing.pdf</b> (Open it in the app)')->not->toContain('printed on the pages behind');
});

test('the Node script adds readable PDFs at their own size and a notice for a damaged one', function () {
    if (! is_dir(base_path('node_modules/@cantoo/pdf-lib'))) {
        $this->markTestSkipped('Node packages are not installed.');
    }

    $pdf = fn (int $width) => "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
        ."3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 {$width} 842]>>endobj\ntrailer<</Root 1 0 R/Size 4>>\n%%EOF";
    $files = array_map(function (string $content) {
        $path = tempnam(sys_get_temp_dir(), 'att');
        file_put_contents($path, $content);

        return ['path' => $path, 'title' => 'Attachment Ø 한글', 'notice' => ['Open it in the app']];
    }, [$pdf(1191), '%PDF-1.7 broken']);

    $result = (new NodePdfAppender)->append($pdf(595), $files);
    $output = tempnam(sys_get_temp_dir(), 'out');
    file_put_contents($output, $result);
    $sizes = (new Process(['node', '--input-type=module', '-e', "import {PDFDocument} from '@cantoo/pdf-lib'; import {readFileSync} from 'node:fs';"
        .'const d = await PDFDocument.load(readFileSync(process.argv[1])); console.log(d.getPages().map(p => Math.round(p.getWidth())).join())', $output], base_path()))
        ->mustRun()->getOutput();
    array_map(unlink(...), [...array_column($files, 'path'), $output]);

    expect(trim($sizes))->toBe('595,1191,595');
});
