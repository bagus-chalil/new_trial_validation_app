<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * FG code and SKU name of an Assessment (Tahap 8a, see TRIAL_VALIDATION_V2_PLAN.md 8.32),
 * plus the free-text PO quantity (piloting #5).
 *
 * @property int $assessment_id
 * @property string|null $fg_code
 * @property string $sku_name
 * @property string|null $qty_po_text
 */
class ValidationAssessmentExtra extends Model
{
    protected $table = 'vd_assessment_extras';

    protected $guarded = [];
}
