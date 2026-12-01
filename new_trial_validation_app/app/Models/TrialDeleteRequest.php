<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * "Pending delete" request for a trial that already left Draft (Tahap 8b, D5).
 *
 * @property int $id
 * @property int $trial_id
 * @property string $reason
 * @property string $status Pending|Approved|Rejected
 * @property int|null $requested_by_user_id
 * @property string $requested_by_name
 * @property int|null $decided_by_user_id
 * @property string $decided_by_name
 * @property string|null $decision_note
 * @property Carbon|null $decided_at
 */
class TrialDeleteRequest extends Model
{
    public const PENDING = 'Pending';

    public const APPROVED = 'Approved';

    public const REJECTED = 'Rejected';

    protected $table = 'vd_trial_delete_requests';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }
}
