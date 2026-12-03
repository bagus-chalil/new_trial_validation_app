<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Why a trial attempt was repeated, plus 5W when it failed (Tahap 8a, see TRIAL_VALIDATION_V2_PLAN.md 8.32).
 *
 * @property int $id
 * @property int $trial_id
 * @property string $category
 * @property string $detail
 * @property array<string, string>|null $five_w
 * @property int|null $saved_by_user_id
 * @property string $saved_by_name
 */
class ValidationAttemptReason extends Model
{
    protected $table = 'vd_attempt_reasons';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['five_w' => 'array'];
    }
}
