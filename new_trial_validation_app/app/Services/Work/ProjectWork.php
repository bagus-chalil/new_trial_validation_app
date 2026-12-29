<?php

namespace App\Services\Work;

use App\Models\Project;
use App\Models\Tooling;
use App\Models\User;
use App\Services\Projects\ToolingWorkflow;
use App\Support\ToolingOptions;

/**
 * Data for the "Project Tracker" tab of Pekerjaan Saya, shaped like the old
 * Project Tracking "My Work": KPI cards plus one table of the projects the user
 * is PIC of and the Check Tooling / Improvement tasks waiting on them.
 */
class ProjectWork
{
    /** Rough progress of a Check Tooling request, by its status. */
    private const TOOLING_PROGRESS = [
        ToolingOptions::STATUS_WAITING_RNI_SAMPLE => 25,
        ToolingOptions::STATUS_WAITING_RNI => 25,
        ToolingOptions::STATUS_WAITING_SAMPLE => 35,
        ToolingOptions::STATUS_PIE_CHECK => 50,
        ToolingOptions::STATUS_PRODUCTION => 75,
        ToolingOptions::STATUS_HOLD => 50,
    ];

    /**
     * @param  array<int, array<string, mixed>>  $todo  the user's pending items
     * @return array{rows: array<int, array<string, mixed>>}
     */
    public static function for(User $user, array $todo): array
    {
        $projects = Project::query()
            ->whereNull('deleted_at')
            ->where('pic_user_id', $user->id)
            ->where('status', '!=', 'Completed')
            ->with(['stages' => fn ($q) => $q->whereNull('deleted_at')])
            ->orderBy('end_date')
            ->get();

        $projectRows = $projects->map(function (Project $p) {
            $stage = $p->stages->first(fn ($s) => $s->status !== 'Completed');
            // Same rule as the project dashboard: on hold or 100% is not late.
            $overdue = $p->effectiveStatus() === 'Delayed';

            return [
                'key' => 'project-'.$p->id,
                'kind' => 'project',
                'code' => (string) $p->code,
                'name' => (string) $p->name,
                'sub' => (string) $p->pic_name,
                'category' => (string) $p->category,
                'status' => (string) $p->status,
                'progress' => (int) $p->progress,
                'stage' => $stage?->name,
                'stage_sub' => $stage?->pic_name ? 'PIC: '.$stage->pic_name : null,
                'priority' => (string) $p->priority,
                'overdue' => $overdue,
                'approval' => false,
                'url' => route('projects.show', $p->id),
            ];
        })->values();

        $toolingIds = collect($todo)->where('doc', 'tooling')
            ->map(fn (array $i) => (int) str_replace('tooling-', '', (string) $i['key']))->all();

        $toolingRows = Tooling::query()
            ->whereIn('id', $toolingIds)
            ->get()
            ->map(fn (Tooling $t) => [
                'key' => 'tooling-'.$t->id,
                'kind' => 'tooling',
                'code' => (string) $t->npd_no,
                'name' => (string) $t->product_name,
                'sub' => trim($t->client_code.' · '.($t->brand ?: $t->client_name), ' ·'),
                'category' => 'Packaging / Tooling',
                'status' => (string) $t->status,
                'progress' => self::TOOLING_PROGRESS[$t->status] ?? 0,
                'stage' => ToolingWorkflow::pendingActionFor($t, $user),
                'stage_sub' => null,
                'priority' => $t->is_critical ? 'Critical' : null,
                'overdue' => false,
                'approval' => ToolingWorkflow::pendingActionFor($t, $user) === 'sign_production',
                'url' => route('projects.toolings.show', $t->id),
            ])->values();

        $improvementRows = collect($todo)->where('doc', 'improvement')->map(fn (array $i) => [
            'key' => (string) $i['key'],
            'kind' => 'improvement',
            'code' => (string) $i['label'],
            'name' => (string) $i['product'],
            'sub' => '',
            'category' => 'Improvement',
            'status' => 'Review',
            'progress' => null,
            'stage' => null,
            'stage_sub' => null,
            'priority' => null,
            'overdue' => false,
            'approval' => true,
            'url' => (string) $i['url'],
        ])->values();

        $rows = $projectRows->concat($toolingRows)->concat($improvementRows)->values();

        return [
            'rows' => $rows->all(),
        ];
    }
}
