<?php

namespace App\Actions\Improvements;

use App\Models\Improvement;
use App\Models\ImprovementFile;
use App\Models\User;

/** Hard delete of the row and the physical file (when nothing else points at it). */
class DeleteImprovementFile
{
    public function __construct(private readonly LogImprovementActivity $log) {}

    public function __invoke(Improvement $improvement, ImprovementFile $file, User $user): void
    {
        $name = $file->file_name;
        $file->deleted_by = $user->id;
        $file->save();
        $file->delete();

        ($this->log)($user, 'DELETE_FILE', $improvement, ['file' => $name]);
    }
}
