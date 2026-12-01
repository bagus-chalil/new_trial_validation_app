<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * RNI client decision per trial (OK / NOT OK) (Tahap 8a, see TRIAL_VALIDATION_V2_PLAN.md 8.32).
 *
 * @property int $id
 * @property int $trial_id
 * @property string $decision
 * @property string|null $note
 * @property int|null $decided_by_user_id
 * @property string $decided_by_name
 * @property Carbon|null $decided_at
 */
class ValidationClientDecision extends Model
{
    protected $table = 'vd_trial_client_decisions';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }
}
