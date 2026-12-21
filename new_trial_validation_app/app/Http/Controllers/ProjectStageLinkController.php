<?php

namespace App\Http\Controllers;

use App\Actions\Projects\LogProjectActivity;
use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\ProjectStageLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/** Documentation links per stage: http(s) URL plus a mandatory description. */
class ProjectStageLinkController extends Controller
{
    public function store(Request $request, int $project, int $stage, LogProjectActivity $log): RedirectResponse
    {
        $project = Project::whereNull('deleted_at')->findOrFail($project);
        $stage = ProjectStage::where('project_id', $project->id)->findOrFail($stage);

        Gate::authorize('update', $project);

        $data = $request->validate([
            'url' => ['required', 'string', 'max:1000', 'url:http,https'],
            'description' => ['required', 'string', 'max:500'],
        ]);

        $link = ProjectStageLink::create([
            'project_id' => $project->id,
            'stage_id' => $stage->id,
            'url' => $data['url'],
            'description' => trim($data['description']),
            'created_by_user_id' => $request->user()->id,
            'created_by_name' => $request->user()->name,
        ]);

        $log($request->user(), 'ADD_STAGE_LINK', $project->id, $project->name, null, ['stage' => $stage->name, 'url' => $link->url]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.toast.link_added')]);

        return to_route('projects.show', $project);
    }

    public function destroy(Request $request, int $project, int $link, LogProjectActivity $log): RedirectResponse
    {
        $project = Project::whereNull('deleted_at')->findOrFail($project);
        $link = ProjectStageLink::where('project_id', $project->id)->findOrFail($link);

        Gate::authorize('update', $project);

        $link->deleted_by = $request->user()->id;
        $link->deleted_at = Carbon::now();
        $link->save();

        $log($request->user(), 'DELETE_STAGE_LINK', $project->id, $project->name, ['url' => $link->url]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.toast.link_removed')]);

        return to_route('projects.show', $project);
    }
}
