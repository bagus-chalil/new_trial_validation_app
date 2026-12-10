<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Risk Assessment (QCO Light) of one Product Journey (Case).
 *
 * @property int $id
 * @property int $case_id
 * @property string $status
 * @property string|null $final_risk
 * @property string|null $final_trial_scope
 * @property string|null $final_note
 * @property string|null $confirmed_via
 * @property Carbon|null $confirmed_at
 */
class RiskAssessment extends Model
{
    protected $table = 'vd_risk_assessments';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime'];
    }

    /** @return HasMany<RiskAssessmentDept, $this> */
    public function depts(): HasMany
    {
        return $this->hasMany(RiskAssessmentDept::class, 'risk_assessment_id');
    }

    public function isFinal(): bool
    {
        return $this->status === 'final';
    }
}
