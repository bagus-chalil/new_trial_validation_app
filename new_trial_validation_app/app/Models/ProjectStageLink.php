<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A documentation link (OneDrive / SharePoint) attached to a project stage.
 *
 * @property int $id
 * @property int $project_id
 * @property int $stage_id
 * @property string $url
 * @property string $description
 * @property string $created_by_name
 * @property int|null $deleted_by
 */
class ProjectStageLink extends Model
{
    use SoftDeletes;

    protected $table = 'pm_stage_links';

    protected $guarded = [];

    /** @return BelongsTo<ProjectStage, $this> */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(ProjectStage::class, 'stage_id');
    }
}
