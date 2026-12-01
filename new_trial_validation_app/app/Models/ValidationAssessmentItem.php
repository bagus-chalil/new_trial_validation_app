<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** PM / Bulk code chosen on an Assessment (Tahap 8a, see TRIAL_VALIDATION_V2_PLAN.md 8.32). */
class ValidationAssessmentItem extends Model
{
    protected $table = 'vd_assessment_items';

    protected $guarded = [];
}
