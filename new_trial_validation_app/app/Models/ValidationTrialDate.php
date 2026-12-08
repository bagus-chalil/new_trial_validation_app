<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One dated validation run of a trial (piloting #10): Trial 1 Filling,
 * Trial 2 Sealing, ... with the PM date of that run.
 *
 * @property int $id
 * @property int $trial_id
 * @property int $seq
 * @property string|null $scope
 * @property Carbon $trial_date
 * @property Carbon|null $pm_date
 * @property string|null $note
 */
class ValidationTrialDate extends Model
{
    protected $table = 'vd_trial_validation_dates';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'trial_date' => 'date:Y-m-d',
            'pm_date' => 'date:Y-m-d',
            'seq' => 'integer',
        ];
    }
}
