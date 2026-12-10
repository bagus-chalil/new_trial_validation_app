<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One department card of a Risk Assessment.
 *
 * @property int $id
 * @property string $dept
 * @property array<string, mixed>|null $details
 * @property string|null $risk
 * @property bool|null $same_as_existing
 * @property string|null $existing_sku
 * @property string|null $description
 * @property string|null $trial_recommendation
 * @property Carbon|null $closed_at
 */
class RiskAssessmentDept extends Model
{
    protected $table = 'vd_risk_assessment_depts';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['same_as_existing' => 'boolean', 'details' => 'array', 'closed_at' => 'datetime'];
    }

    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }
}
