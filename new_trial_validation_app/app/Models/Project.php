<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Projects module: a tracked project (machine purchase, improvement, tooling
 * NPD, ...). Merged from the standalone Project Tracking PIE app, see
 * ../../PROJECT_MODULE_PLAN.md. `pic_name` always holds the plain-text name
 * from the legacy app; `pic_user_id` is only set when it could be matched to a
 * real Trial-app user (never auto-creating accounts).
 *
 * @property int $id
 * @property string|null $legacy_id
 * @property string $code
 * @property string $name
 * @property string $category
 * @property string $status
 * @property string $priority
 * @property int|null $pic_user_id
 * @property string $pic_name
 * @property int|null $created_by_user_id
 * @property int|null $machine_option_id
 * @property int|null $product_id
 * @property Carbon|null $start_date
 * @property Carbon|null $end_date
 * @property int|null $deleted_by
 * @property Carbon|null $updated_at
 * @property Carbon|null $end_date
 * @property int $progress
 * @property Carbon|null $deleted_at
 */
class Project extends Model
{
    protected $table = 'pm_projects';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'progress' => 'integer',
            'budget' => 'decimal:2',
            'actual' => 'decimal:2',
            'legacy_meta' => 'array',
            'deleted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_user_id');
    }

    /**
     * Machine (master_options row of type `machine_used`).
     *
     * @return BelongsTo<MasterOption, $this>
     */
    public function machine(): BelongsTo
    {
        return $this->belongsTo(MasterOption::class, 'machine_option_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /** @return HasMany<ProjectStage, $this> */
    public function stages(): HasMany
    {
        return $this->hasMany(ProjectStage::class, 'project_id')->orderBy('sort_order');
    }

    /** @return HasMany<ProjectMilestone, $this> */
    public function milestones(): HasMany
    {
        return $this->hasMany(ProjectMilestone::class, 'project_id');
    }

    /** @return HasMany<ProjectQuotation, $this> */
    public function quotations(): HasMany
    {
        return $this->hasMany(ProjectQuotation::class, 'project_id');
    }

    /** @return HasMany<ProjectFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(ProjectFile::class, 'project_id');
    }

    /** @return HasMany<Improvement, $this> */
    public function improvements(): HasMany
    {
        return $this->hasMany(Improvement::class, 'project_id');
    }

    /** effectiveStatus() in SQL; the one binding is today's date. Keep both in step. */
    public const EFFECTIVE_STATUS_SQL = "CASE WHEN status = 'Completed' OR progress >= 100 THEN 'Completed' WHEN status = 'On Hold' THEN 'On Hold' WHEN end_date < ? THEN 'Delayed' ELSE status END";

    /**
     * The one status every count and list uses: 100% counts as Completed even
     * when nobody changed the status, On Hold stays On Hold, and an open
     * project past its end date is Delayed.
     */
    public function effectiveStatus(?Carbon $today = null): string
    {
        if ($this->status === 'Completed' || (int) $this->progress >= 100) {
            return 'Completed';
        }

        if ($this->status === 'On Hold') {
            return 'On Hold';
        }

        if ($this->end_date !== null && $this->end_date->copy()->startOfDay()->lt(($today ?? Carbon::today())->copy()->startOfDay())) {
            return 'Delayed';
        }

        return (string) $this->status;
    }

    /**
     * Projects that are not deleted, as table `j` with effectiveStatus() in
     * `status`: for SQL counts (chatbot) that must match the screens.
     */
    public static function effectiveQuery(): Builder
    {
        $rows = DB::table('pm_projects')
            ->whereNull('deleted_at')
            ->select(['id', 'code', 'name', 'category', 'priority', 'area', 'progress', 'start_date', 'end_date', 'description'])
            ->selectRaw(self::EFFECTIVE_STATUS_SQL.' as status', [Carbon::today()->toDateString()]);

        return DB::query()->fromSub($rows, 'j');
    }
}
