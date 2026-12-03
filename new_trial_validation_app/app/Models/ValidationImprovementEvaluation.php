<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Improvement before/after per aspect (Tahap 8a, see TRIAL_VALIDATION_V2_PLAN.md 8.32).
 *
 * @property int $id
 * @property int $improvement_id
 * @property string $aspect
 * @property string|null $before_condition
 * @property string|null $improvement
 * @property string|null $after_condition
 * @property Carbon|null $trial_date
 * @property int|null $trial_id
 * @property int|null $saved_by_user_id
 */
class ValidationImprovementEvaluation extends Model
{
    protected $table = 'vd_improvement_evaluations';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['trial_date' => 'date'];
    }
}
