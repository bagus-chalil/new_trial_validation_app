<?php

namespace App\Http\Controllers;

use App\Actions\Projects\ApplyStageTemplate;
use App\Actions\Projects\RescheduleProjectStages;
use App\Actions\Projects\SaveProjectAsStageTemplate;
use App\Actions\Projects\SaveStageTemplates;
use App\Http\Requests\Projects\ApplyStageTemplateRequest;
use App\Http\Requests\Projects\RescheduleStagesRequest;
use App\Http\Requests\Projects\SaveProjectAsTemplateRequest;
use App\Http\Requests\Projects\SaveStageTemplatesRequest;
use App\Models\Project;
use App\Models\ProjectStageTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

/** Stage templates: load/insert into a project, re-date, save a project as one, and manage the shared list. */
class ProjectStageTemplateController extends Controller
{
    public function apply(ApplyStageTemplateRequest $request, int $project, ApplyStageTemplate $action): RedirectResponse
    {
        $project = Project::whereNull('deleted_at')->findOrFail($project);
        $template = ProjectStageTemplate::findOrFail((int) $request->validated('template_id'));

        $count = $action($project, $template, $request->validated('mode'), Carbon::parse($request->validated('start_date')), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.toast.template_applied', ['count' => $count])]);

        return to_route('projects.show', $project);
    }

    public function reschedule(RescheduleStagesRequest $request, int $project, RescheduleProjectStages $action): RedirectResponse
    {
        $project = Project::whereNull('deleted_at')->findOrFail($project);

        $action($project, Carbon::parse($request->validated('start_date')), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.toast.rescheduled')]);

        return to_route('projects.show', $project);
    }

    public function saveFromProject(SaveProjectAsTemplateRequest $request, int $project, SaveProjectAsStageTemplate $action): RedirectResponse
    {
        $project = Project::whereNull('deleted_at')->findOrFail($project);

        $action($project, $request->validated('name'), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.toast.template_saved')]);

        return to_route('projects.show', $project);
    }

    public function saveAll(SaveStageTemplatesRequest $request, SaveStageTemplates $action): RedirectResponse
    {
        $action($request->validated('templates'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.toast.templates_saved')]);

        return back();
    }
}
