<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $project_id
 * @property string $name
 * @property Carbon|null $due_date
 * @property string $status
 * @property string|null $note
 * @property int|null $deleted_by
 */
class ProjectMilestone extends Model
{
    use SoftDeletes;

    protected $table = 'pm_milestones';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['due_date' => 'date'];
    }

    /**
     * Rows imported from the old tracker say "Completed"; this app says "Done".
     * Without this a finished milestone was shown as late.
     *
     * @return Attribute<string, string>
     */
    protected function status(): Attribute
    {
        return Attribute::get(fn (?string $value) => $value === 'Completed' ? 'Done' : (string) $value);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }
}
