<?php

use App\Models\ProjectFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

function pafDir(array $files): string
{
    $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'paf_'.uniqid();
    mkdir($dir);
    foreach ($files as $name => $content) {
        file_put_contents($dir.DIRECTORY_SEPARATOR.$name, $content);
    }

    return $dir;
}

function pafRow(string $stored, int $size, bool $missing = true): ProjectFile
{
    return ProjectFile::create([
        'context' => 'project', 'file_name' => 'x.png', 'mime_type' => 'image/png',
        'size_bytes' => $size, 'stored_name' => $stored, 'is_missing' => $missing,
    ]);
}

it('copies matching files, clears is_missing and leaves size-different or absent ones flagged', function () {
    Storage::fake('project_files');
    $dir = pafDir(['a.png' => 'AAAA', 'b.png' => 'BBBBBB']);
    $ok = pafRow('a.png', 4);
    $wrongSize = pafRow('b.png', 99);
    $absent = pafRow('c.png', 3);
    $unknownSize = pafRow('a.png', 0);

    $this->artisan('projects:attach-files', ['path' => $dir, '--dry-run' => true])->assertSuccessful();
    expect($ok->fresh()->is_missing)->toBeTrue();
    Storage::disk('project_files')->assertMissing('a.png');

    $this->artisan('projects:attach-files', ['path' => $dir])->assertSuccessful();

    expect($ok->fresh()->is_missing)->toBeFalse()
        ->and($unknownSize->fresh()->is_missing)->toBeFalse()
        ->and($unknownSize->fresh()->size_bytes)->toBe(4)
        ->and($wrongSize->fresh()->is_missing)->toBeTrue()
        ->and($absent->fresh()->is_missing)->toBeTrue();
    expect(Storage::disk('project_files')->get('a.png'))->toBe('AAAA');
    Storage::disk('project_files')->assertMissing('b.png');

    File::deleteDirectory($dir);
});

it('is idempotent and never touches rows that are already fine', function () {
    Storage::fake('project_files');
    $dir = pafDir(['a.png' => 'AAAA']);
    $fine = pafRow('a.png', 4, false);

    $this->artisan('projects:attach-files', ['path' => $dir])->assertSuccessful();
    $this->artisan('projects:attach-files', ['path' => $dir])->assertSuccessful();

    expect($fine->fresh()->is_missing)->toBeFalse();
    Storage::disk('project_files')->assertMissing('a.png');

    File::deleteDirectory($dir);
});

it('fails on a directory that does not exist', function () {
    $this->artisan('projects:attach-files', ['path' => '/no/such/dir'])->assertFailed();
});
