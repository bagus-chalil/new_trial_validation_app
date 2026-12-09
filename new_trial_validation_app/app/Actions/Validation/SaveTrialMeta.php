<?php

namespace App\Actions\Validation;

use App\Models\Trial;
use App\Models\User;
use App\Models\ValidationTrialMeta;
use App\Services\Validation\CaseTrialDateSync;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Writes the v2.0 side-table fields of a trial (vd_trial_meta): PM and Bulk
 * ready dates from the trial form, and the client approval evidence from the
 * Product Journey. trials_header is never touched.
 */
class SaveTrialMeta
{
    /**
     * @param  array{pm_ready_date?: string|null, bulk_ready_date?: string|null, bulk_ready_na?: bool|string|null}  $dates
     */
    public function saveDates(Trial $trial, array $dates): void
    {
        if (! Schema::hasTable('vd_trial_meta')) {
            return;
        }

        $pm = $dates['pm_ready_date'] ?? null;
        $bulkNa = (bool) ($dates['bulk_ready_na'] ?? false);
        $bulk = $bulkNa ? null : ($dates['bulk_ready_date'] ?? null);
        $meta = ValidationTrialMeta::query()->where('trial_id', $trial->id)->first();

        if ($meta === null && $pm === null && $bulk === null && ! $bulkNa) {
            return;
        }

        $meta ??= new ValidationTrialMeta(['trial_id' => $trial->id]);

        // Untouched defaulted placeholders stay flagged; a user-entered value replaces them.
        if ($pm !== null || $bulk !== null || $bulkNa || ! $meta->dates_defaulted) {
            $meta->pm_ready_date = $pm === null ? null : Carbon::parse($pm);
            $meta->bulk_ready_date = $bulk === null ? null : Carbon::parse($bulk);
            if (Schema::hasColumn('vd_trial_meta', 'bulk_ready_na')) {
                $meta->bulk_ready_na = $bulkNa;
            }
            $meta->dates_defaulted = false;
        }

        $meta->save();
    }

    /** Piloting #6: the recommended line, kept next to the trial (vd_trial_meta). */
    public function saveRecommendationLine(Trial $trial, ?string $line): void
    {
        if (! Schema::hasTable('vd_trial_meta') || ! Schema::hasColumn('vd_trial_meta', 'recommendation_line')) {
            return;
        }

        $line = $line === null || trim($line) === '' ? null : trim($line);
        $meta = ValidationTrialMeta::query()->where('trial_id', $trial->id)->first();

        if ($meta === null && $line === null) {
            return;
        }

        $meta ??= new ValidationTrialMeta(['trial_id' => $trial->id]);
        $meta->recommendation_line = $line;
        $meta->save();
    }

    public function recommendationLine(Trial $trial): ?string
    {
        if (! Schema::hasTable('vd_trial_meta') || ! Schema::hasColumn('vd_trial_meta', 'recommendation_line')) {
            return null;
        }

        return ValidationTrialMeta::query()->where('trial_id', $trial->id)->value('recommendation_line');
    }

    /**
     * Piloting #8: the dates just saved on the trial also fill its Case's
     * Assessment (last saved wins). Call after the trial is linked to its Case.
     *
     * @param  array<string, mixed>  $dates
     */
    public function syncToAssessment(Trial $trial, array $dates): void
    {
        try {
            $bulkNa = (bool) ($dates['bulk_ready_na'] ?? false);
            $pm = $dates['pm_ready_date'] ?? null;
            $bulk = $dates['bulk_ready_date'] ?? null;
            app(CaseTrialDateSync::class)->fromTrial(
                $trial,
                is_string($pm) && $pm !== '' ? $pm : null,
                ! $bulkNa && is_string($bulk) && $bulk !== '' ? $bulk : null,
                $bulkNa,
            );
        } catch (\Throwable $e) {
            // Never block the trial save on the Assessment copy.
            report($e);
        }
    }

    public function saveClientApproval(Trial $trial, bool $approved, ?string $note, User $by): ValidationTrialMeta
    {
        $meta = ValidationTrialMeta::query()->firstOrNew(['trial_id' => $trial->id]);

        $meta->client_approved = $approved;
        $meta->client_approval_note = $approved ? $note : null;
        $meta->client_approved_at = $approved ? Carbon::now() : null;
        $meta->client_approved_by_user_id = $approved ? $by->id : null;
        $meta->save();

        return $meta;
    }
}
