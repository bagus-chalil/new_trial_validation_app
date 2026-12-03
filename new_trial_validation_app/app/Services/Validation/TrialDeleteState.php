<?php

namespace App\Services\Validation;

use App\Models\Trial;
use App\Models\TrialDeleteRequest;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

/**
 * Tahap 8b, D5: marks trial rows with their "Pending delete" state and what
 * the viewer may do about it (request, or Admin approve/reject).
 */
final class TrialDeleteState
{
    /**
     * @param  Collection<int, Trial>  $trials
     */
    public static function decorate(Collection $trials, User $user): void
    {
        $pending = [];
        if ($trials->isNotEmpty() && Schema::hasTable('vd_trial_delete_requests')) {
            $pending = TrialDeleteRequest::query()
                ->whereIn('trial_id', $trials->pluck('id'))
                ->where('status', TrialDeleteRequest::PENDING)
                ->pluck('reason', 'trial_id')
                ->all();
        }

        $gate = Gate::forUser($user);
        foreach ($trials as $trial) {
            $trial->setAttribute('pending_delete', array_key_exists($trial->id, $pending));
            $trial->setAttribute('pending_delete_reason', $pending[$trial->id] ?? null);
            $trial->setAttribute('can_request_delete', $gate->allows('requestDelete', $trial));
            $trial->setAttribute('can_decide_delete', $gate->allows('decideDelete', $trial));
        }
    }
}
