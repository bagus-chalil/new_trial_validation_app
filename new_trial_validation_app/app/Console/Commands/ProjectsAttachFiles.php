<?php

namespace App\Console\Commands;

use App\Models\ImprovementFile;
use App\Models\ProjectFile;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Brings the physical files of the old Project Tracking app into the `project_files` disk for rows that were
 * imported flagged `is_missing`, WITHOUT needing the old `project_tracker` database: it only matches the
 * files in a directory (the old app's `storage/files`) to `pm_files` / `pm_improvement_files` rows by stored
 * name. A file is copied only when its size equals the recorded size (a recorded size of 0 accepts any),
 * the copy is size-verified, and only then is the row's `is_missing` cleared. Rows already fine are left
 * alone; nothing is deleted. Idempotent.
 */
#[Signature('projects:attach-files {path : Directory with the old app\'s uploaded files} {--dry-run : Report what would be copied, write nothing}')]
#[Description('Copies old Project Tracking files into the project_files disk for imported rows flagged is_missing (no project_tracker database needed).')]
class ProjectsAttachFiles extends Command
{
    public function handle(): int
    {
        $dir = rtrim((string) $this->argument('path'), '/\\');
        if (! is_dir($dir)) {
            $this->error("Not a directory: {$dir}");

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $disk = Storage::disk('project_files');
        $tally = ['attached' => 0, 'already_ok' => 0, 'not_in_dir' => 0, 'size_differs' => 0, 'rows_checked' => 0];
        $problems = [];

        foreach ([ProjectFile::query(), ImprovementFile::query()] as $query) {
            foreach ($query->where('is_missing', true)->orderBy('id')->cursor() as $row) {
                $tally['rows_checked']++;
                $stored = basename((string) $row->stored_name);
                $source = $dir.DIRECTORY_SEPARATOR.$stored;

                if ($stored === '' || ! is_file($source)) {
                    $tally['not_in_dir']++;
                    $problems[] = [class_basename($row), $row->id, $stored, 'not in directory'];

                    continue;
                }

                $size = (int) filesize($source);
                if ((int) $row->size_bytes > 0 && (int) $row->size_bytes !== $size) {
                    $tally['size_differs']++;
                    $problems[] = [class_basename($row), $row->id, $stored, "size {$size} != recorded {$row->size_bytes}"];

                    continue;
                }

                if ($dryRun) {
                    $tally['attached']++;

                    continue;
                }

                if (! ($disk->exists($stored) && $disk->size($stored) === $size)) {
                    $stream = fopen($source, 'rb');
                    if ($stream === false) {
                        $problems[] = [class_basename($row), $row->id, $stored, 'cannot read'];

                        continue;
                    }
                    $disk->put($stored, $stream);
                    fclose($stream);
                    if ($disk->size($stored) !== $size) {
                        $disk->delete($stored);
                        $problems[] = [class_basename($row), $row->id, $stored, 'size mismatch after copy'];

                        continue;
                    }
                } else {
                    $tally['already_ok']++;
                }

                $row->is_missing = false;
                if ((int) $row->size_bytes === 0) {
                    $row->size_bytes = $size;
                }
                $row->save();
                $tally['attached']++;
            }
        }

        $this->line(($dryRun ? '[dry-run] ' : '').json_encode($tally));
        if ($problems !== []) {
            $this->table(['Model', 'Id', 'Stored name', 'Problem'], array_slice($problems, 0, 40));
        }

        return self::SUCCESS;
    }
}
