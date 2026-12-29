<?php

namespace App\Actions\Improvements;

use App\Actions\Validation\AssignImprovementNumber;
use App\Models\Improvement;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Self Improvement: PIE opens a Project with category Improvement directly (no
 * request, no approval). A mirror Improvement record (source=self, already To
 * Project / Disetujui) is written and linked to the project, because the IMP
 * number, the before/after result and the Case link hang on it. It is not a
 * request: see Improvement::scopeRequests(). Idempotent per project.
 */
class RecordSelfImprovement
{
    public const CATEGORY = 'Improvement';

    public function __construct(private readonly LogImprovementActivity $log) {}

    public function __invoke(Project $project, User $user): ?Improvement
    {
        if ($project->category !== self::CATEGORY) {
            return null;
        }

        $existing = Improvement::query()->whereNull('deleted_at')->where('project_id', $project->id)->first();
        if ($existing !== null) {
            return $existing;
        }

        $improvement = new Improvement;
        $improvement->fill([
            'title' => $project->name,
            'department' => (string) ($project->area ?: ($user->department ?? 'PIE')),
            'type' => '',
            'source' => Improvement::SOURCE_SELF,
            'issue' => $project->description,
            'links' => [],
            'feedback_log' => [],
            'submitted_by_user_id' => $user->id,
            'submitted_by_name' => $user->name,
            'submitted_at' => Carbon::now(),
            'status' => 'Disetujui',
            'decision' => 'To Project',
            'project_id' => $project->id,
            'updated_by_name' => $user->name,
        ])->save();

        ($this->log)($user, 'CREATE', $improvement, null, ['title' => $improvement->title, 'source' => 'self']);
        AssignImprovementNumber::safely($improvement);

        return $improvement;
    }
}
