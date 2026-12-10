<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A comment on a Product Journey, visible to every department.
 *
 * @property int $id
 * @property int $case_id
 * @property int|null $user_id
 * @property string|null $author_dept
 * @property int|null $stage
 * @property string $body
 * @property list<string>|null $mentioned_depts
 * @property Carbon $created_at
 */
class JourneyComment extends Model
{
    protected $table = 'vd_journey_comments';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['mentioned_depts' => 'array', 'stage' => 'integer'];
    }
}
