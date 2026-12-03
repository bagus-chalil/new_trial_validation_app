<?php

namespace App\Actions\Trials;

use App\Actions\Notifications\CreateNotification;
use App\Models\ActivityLog;
use App\Models\Trial;
use App\Models\TrialDeleteRequest;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Tahap 8b, D5: request, approve or reject deleting a trial that already left
 * Draft. Approving does the same soft delete as TrialController::destroy()
 * (deleted_at/deleted_by), so the trial lands in the existing Trash page.
 */
class DecideTrialDelete
{
    public function request(Trial $trial, string $reason, User $user): TrialDeleteRequest
    {
        $request = TrialDeleteRequest::create([
            'trial_id' => $trial->id,
            'reason' => $reason,
            'status' => TrialDeleteRequest::PENDING,
            'requested_by_user_id' => $user->id,
            'requested_by_name' => $user->name,
        ]);

        $this->log($trial, $user, 'REQUEST_DELETE', ['reason' => $reason]);

        (new CreateNotification)([
            'role_target' => 'Admin',
            'trial_id' => $trial->id,
            'title' => 'Trial Delete Requested',
            'message' => "{$user->name} meminta penghapusan trial {$trial->trial_code}: {$reason}",
            'type' => 'info',
        ]);

        return $request;
    }

    public function decide(Trial $trial, TrialDeleteRequest $request, bool $approve, ?string $note, User $admin): void
    {
        DB::transaction(function () use ($trial, $request, $approve, $note, $admin) {
            $request->status = $approve ? TrialDeleteRequest::APPROVED : TrialDeleteRequest::REJECTED;
            $request->decided_by_user_id = $admin->id;
            $request->decided_by_name = $admin->name;
            $request->decision_note = $note;
            $request->decided_at = Carbon::now();
            $request->save();

            if ($approve) {
                $trial->deleted_at = Carbon::now();
                $trial->deleted_by = $admin->id;
                $trial->save();
            }

            $this->log($trial, $admin, $approve ? 'APPROVE_DELETE' : 'REJECT_DELETE', ['note' => $note]);
        });

        if ($request->requested_by_user_id !== null) {
            (new CreateNotification)([
                'user_id' => $request->requested_by_user_id,
                'trial_id' => $trial->id,
                'title' => $approve ? 'Trial Delete Approved' : 'Trial Delete Rejected',
                'message' => "Permintaan hapus trial {$trial->trial_code} ".($approve ? 'disetujui.' : 'ditolak.'),
                'type' => 'info',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function log(Trial $trial, User $user, string $action, array $data): void
    {
        ActivityLog::create([
            'user_id' => $user->id,
            'user_name' => $user->name,
            'user_role' => $user->role,
            'action' => $action,
            'module' => 'TRIAL',
            'record_id' => (string) $trial->id,
            'record_label' => $trial->trial_code,
            'old_data' => null,
            'new_data' => json_encode($data),
        ]);
    }
}
