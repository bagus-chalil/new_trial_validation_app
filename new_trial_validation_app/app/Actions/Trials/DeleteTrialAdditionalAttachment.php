<?php

namespace App\Actions\Trials;

use App\Models\ActivityLog;
use App\Models\TrialAdditionalAttachment;
use App\Models\User;

class DeleteTrialAdditionalAttachment
{
    public function __invoke(TrialAdditionalAttachment $attachment, User $user): void
    {
        $snapshot = $attachment->only(['id', 'trial_id', 'original_name', 'file_name', 'mime_type', 'uploaded_by_name', 'uploader_role']);

        // Soft delete: the stored file stays on disk.
        $attachment->deleted_by = $user->id;
        $attachment->save();
        $attachment->delete();

        ActivityLog::create([
            'user_id' => $user->id,
            'user_name' => $user->name,
            'user_role' => $user->role,
            'action' => 'DELETE',
            'module' => 'ADDITIONAL_ATTACHMENT',
            'record_id' => (string) $snapshot['id'],
            'record_label' => $snapshot['original_name'],
            'old_data' => json_encode($snapshot),
            'new_data' => null,
        ]);
    }
}
