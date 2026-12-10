<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A formula / PM / tooling change recorded after a Risk Assessment was final.
 *
 * @property int $id
 * @property int $risk_assessment_id
 * @property int $case_id
 * @property string $change_type
 * @property string $note
 * @property list<string> $impacted_depts
 * @property string|null $previous_final_risk
 * @property int|null $recorded_by
 * @property Carbon $recorded_at
 */
class RiskAssessmentChange extends Model
{
    protected $table = 'vd_risk_assessment_changes';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['impacted_depts' => 'array', 'recorded_at' => 'datetime'];
    }
}
