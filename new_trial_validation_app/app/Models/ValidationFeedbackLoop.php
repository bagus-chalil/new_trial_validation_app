<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Conditional quality feedback loop on a Case (Tahap 9, see
 * TRIAL_VALIDATION_V2_PLAN.md 8.41).
 *
 * @property int $id
 * @property int $case_id
 * @property string $fg_code
 * @property string $trigger_type
 * @property string|null $ipc_batch_no
 * @property string|null $trigger_note
 * @property string $status
 * @property int|null $opened_by_user_id
 * @property string $opened_by_name
 * @property Carbon|null $closed_at
 * @property string $closed_by_name
 * @property string|null $close_note
 * @property Carbon|null $created_at
 * @property-read Collection<int, ValidationFeedbackLoopStep> $steps
 */
class ValidationFeedbackLoop extends Model
{
    public const STEPS = ['assessment', 'improvement', 'revalidation', 'im_revision'];

    public const TRIGGERS = ['ipc_fail', 'ipc_review', 'manual'];

    protected $table = 'vd_feedback_loops';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'closed_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    /** @return HasMany<ValidationFeedbackLoopStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(ValidationFeedbackLoopStep::class, 'loop_id');
    }
}
