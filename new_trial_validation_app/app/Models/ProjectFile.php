<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A file attached to a project/stage/quotation or a Check Tooling request
 * (context=tooling, tooling_id). The physical file lives on the
 * `project_files` disk under `stored_name` (see config/filesystems.php).
 *
 * @property int $id
 * @property int|null $project_id
 * @property int|null $stage_id
 * @property int|null $tooling_id
 * @property string $context
 * @property string $stored_name
 * @property bool $is_missing
 * @property string $file_name
 * @property string $mime_type
 * @property int $size_bytes
 * @property string|null $description
 * @property string $uploaded_by_name
 * @property Carbon|null $uploaded_at
 * @property int|null $deleted_by
 */
class ProjectFile extends Model
{
    use SoftDeletes;

    protected $table = 'pm_files';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'uploaded_at' => 'datetime',
            'is_missing' => 'boolean',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    /** @return BelongsTo<ProjectStage, $this> */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(ProjectStage::class, 'stage_id');
    }
}
