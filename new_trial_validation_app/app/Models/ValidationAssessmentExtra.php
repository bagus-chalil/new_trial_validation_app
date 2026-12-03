<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** FG code and SKU name of an Assessment (Tahap 8a, see TRIAL_VALIDATION_V2_PLAN.md 8.32). */
class ValidationAssessmentExtra extends Model
{
    protected $table = 'vd_assessment_extras';

    protected $guarded = [];
}
