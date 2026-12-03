<?php

namespace App\Services\Validation;

use App\Models\ValidationClientDecision;
use App\Models\ValidationTrialMeta;
use Illuminate\Support\Facades\Schema;

/** Reads the client decision per trial, falling back to the Tahap 1 flag. */
final class ClientDecisions
{
    /**
     * @param  list<int>  $trialIds
     * @return array<int, string> trial id => `OK` | `NOT OK` (absent = not answered)
     */
    public static function forTrials(array $trialIds): array
    {
        if ($trialIds === []) {
            return [];
        }

        $out = [];

        if (Schema::hasTable('vd_trial_meta')) {
            foreach (ValidationTrialMeta::query()->whereIn('trial_id', $trialIds)->where('client_approved', true)->pluck('trial_id') as $id) {
                $out[(int) $id] = TrialOutcome::CLIENT_OK;
            }
        }

        if (Schema::hasTable('vd_trial_client_decisions')) {
            foreach (ValidationClientDecision::query()->whereIn('trial_id', $trialIds)->get() as $row) {
                $out[(int) $row->trial_id] = $row->decision;
            }
        }

        return $out;
    }
}
