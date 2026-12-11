<?php

namespace App\Actions\Projects;

use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\ProjectQuotation;
use App\Models\User;

/** Soft delete of the row; the physical file is kept on disk. */
class DeleteProjectFile
{
    public function __construct(private readonly LogProjectActivity $log) {}

    public function __invoke(Project $project, ProjectFile $file, User $user, bool $log = true): void
    {
        ProjectQuotation::where('file_id', $file->id)->update(['file_id' => null]);

        $name = $file->file_name;

        // Soft delete: the row is hidden but the physical file stays on disk so it can be restored.
        $file->deleted_by = $user->id;
        $file->save();
        $file->delete();

        if ($log) {
            ($this->log)($user, 'DELETE_FILE', $project->id, $project->name, ['file' => $name]);
        }
    }
}
