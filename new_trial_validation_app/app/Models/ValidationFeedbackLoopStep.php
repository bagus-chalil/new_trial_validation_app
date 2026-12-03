<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One step of a feedback loop: `done` (optionally linked to the document that
 * handled it) or `skipped` (with a reason). A missing row means still pending.
 *
 * @property int $id
 * @property int $loop_id
 * @property string $step
 * @property string $state
 * @property string|null $ref_kind
 * @property int|null $ref_id
 * @property string|null $note
 * @property int|null $set_by_user_id
 * @property string $set_by_name
 */
class ValidationFeedbackLoopStep extends Model
{
    protected $table = 'vd_feedback_loop_steps';

    protected $guarded = [];
}
