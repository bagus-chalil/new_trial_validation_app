<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Manual Case status (hold, po_cancel, pm_not_ready, bulk_not_ready) (Tahap 8a, see TRIAL_VALIDATION_V2_PLAN.md 8.32).
 *
 * @property int $id
 * @property int $case_id
 * @property string $status
 * @property string $note
 * @property int|null $set_by_user_id
 * @property string $set_by_name
 */
class ValidationCaseStatus extends Model
{
    protected $table = 'vd_case_statuses';

    protected $guarded = [];
}
