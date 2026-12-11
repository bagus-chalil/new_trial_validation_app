<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $case_id
 * @property string $qco_number
 * @property \Illuminate\Support\Carbon|null $issue_date
 * @property \Illuminate\Support\Carbon|null $target_launching
 * @property \Illuminate\Support\Carbon|null $monthly_closing
 *
 * The QCO form (NPD) that starts a Product Journey. See ../../PRODUCT_JOURNEY_PLAN.md phase 9.
 */
class QcoForm extends Model
{
    protected $table = 'vd_qco_forms';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'target_launching' => 'date',
            'monthly_closing' => 'date',
            'pm_items' => 'array',
            'certifications' => 'array',
            'validation_stage' => 'array',
            'manufacturing_stage' => 'array',
            'category' => 'array',
            'approvals' => 'array',
            'final_status' => 'array',
            'deleted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ValidationCase, $this> */
    public function validationCase(): BelongsTo
    {
        return $this->belongsTo(ValidationCase::class, 'case_id');
    }
}
