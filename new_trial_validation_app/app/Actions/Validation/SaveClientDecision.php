<?php

namespace App\Actions\Validation;

use App\Models\Trial;
use App\Models\User;
use App\Models\ValidationClientDecision;
use App\Models\ValidationTrialMeta;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records the client decision on a trial (axis 2 of the trial result, D15),
 * entered by RNI. An OK decision needs evidence (STD, approval or statement
 * letter) among the trial attachments, uploaded by any team. `null` clears the
 * decision again (back to "Waiting Client").
 */
class SaveClientDecision
{
    public function __invoke(Trial $trial, ?string $decision, ?string $note, User $by): ?ValidationClientDecision
    {
        return DB::transaction(function () use ($trial, $decision, $note, $by) {
            if ($decision === null) {
                ValidationClientDecision::query()->where('trial_id', $trial->id)->delete();
                $this->syncLegacyFlag($trial, false, null, $by);

                return null;
            }

            if ($decision === 'OK' && ! $this->hasEvidence($trial)) {
                throw ValidationException::withMessages(['decision' => __('journey.client.evidence_required')]);
            }

            $row = ValidationClientDecision::query()->firstOrNew(['trial_id' => $trial->id]);
            $row->decision = $decision;
            $row->note = $note;
            $row->decided_by_user_id = $by->id;
            $row->decided_by_name = $by->name;
            $row->decided_at = Carbon::now();
            $row->save();

            $this->syncLegacyFlag($trial, $decision === 'OK', $note, $by);

            return $row;
        });
    }

    public function hasEvidence(Trial $trial): bool
    {
        return $trial->attachments()->exists() || $trial->additionalAttachments()->exists();
    }

    /** Keep the Tahap 1 columns coherent for code that still reads them. */
    private function syncLegacyFlag(Trial $trial, bool $approved, ?string $note, User $by): void
    {
        $meta = ValidationTrialMeta::query()->firstOrNew(['trial_id' => $trial->id]);
        $meta->client_approved = $approved;
        $meta->client_approval_note = $approved ? $note : null;
        $meta->client_approved_at = $approved ? Carbon::now() : null;
        $meta->client_approved_by_user_id = $approved ? $by->id : null;
        $meta->save();
    }
}
