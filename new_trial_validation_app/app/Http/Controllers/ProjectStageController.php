<?php

namespace App\Http\Controllers;

use App\Actions\Projects\DeleteProjectStage;
use App\Actions\Projects\MoveProjectStage;
use App\Actions\Projects\ReorderProjectStages;
use App\Actions\Projects\SaveProjectStage;
use App\Actions\Projects\StoreProjectFile;
use App\Http\Requests\Projects\SaveProjectStageRequest;
use App\Models\Project;
use App\Models\ProjectStage;
use App\Support\ProjectUploadGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use InvalidArgumentException;

class ProjectStageController extends Controller
{
    public function store(SaveProjectStageRequest $request, int $project, SaveProjectStage $action, StoreProjectFile $storeFile): RedirectResponse
    {
        $project = Project::whereNull('deleted_at')->findOrFail($project);

        if (($error = $this->saveWithOptionalFiles($request, $project, null, $action, $storeFile)) !== null) {
            return back()->withErrors(['files' => $error]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.toast.stage_saved')]);

        return to_route('projects.show', $project);
    }

    public function update(SaveProjectStageRequest $request, int $project, int $stage, SaveProjectStage $action, StoreProjectFile $storeFile): RedirectResponse
    {
        $project = Project::whereNull('deleted_at')->findOrFail($project);
        $stage = ProjectStage::where('project_id', $project->id)->findOrFail($stage);

        if (($error = $this->saveWithOptionalFiles($request, $project, $stage, $action, $storeFile)) !== null) {
            return back()->withErrors(['files' => $error]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.toast.stage_saved')]);

        return to_route('projects.show', $project);
    }

    public function move(Request $request, int $project, int $stage, MoveProjectStage $action): RedirectResponse
    {
        $project = Project::whereNull('deleted_at')->findOrFail($project);
        $stage = ProjectStage::where('project_id', $project->id)->findOrFail($stage);

        Gate::authorize('update', $project);

        $direction = $request->validate(['direction' => ['required', 'in:up,down']])['direction'];

        $action($project, $stage, $direction, $request->user());

        return to_route('projects.show', $project);
    }

    public function reorder(Request $request, int $project, ReorderProjectStages $action): RedirectResponse
    {
        $project = Project::whereNull('deleted_at')->findOrFail($project);

        Gate::authorize('update', $project);

        $data = $request->validate([
            'order' => ['required', 'array', 'max:200'],
            'order.*' => ['integer'],
        ]);

        $action($project, array_map('intval', $data['order']), $request->user());

        return to_route('projects.show', $project);
    }

    public function destroy(Request $request, int $project, int $stage, DeleteProjectStage $action): RedirectResponse
    {
        $project = Project::whereNull('deleted_at')->findOrFail($project);
        $stage = ProjectStage::where('project_id', $project->id)->findOrFail($stage);

        Gate::authorize('update', $project);

        $action($project, $stage, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.toast.stage_deleted')]);

        return to_route('projects.show', $project);
    }

    /**
     * Saves the stage and any documentation files attached in the same form.
     * Every file is checked first so one refused file saves nothing; a failure
     * while storing rolls the stage back. Returns an error message or null.
     */
    private function saveWithOptionalFiles(
        SaveProjectStageRequest $request,
        Project $project,
        ?ProjectStage $stage,
        SaveProjectStage $action,
        StoreProjectFile $storeFile,
    ): ?string {
        /** @var list<UploadedFile> $uploads */
        $uploads = array_values(array_filter((array) $request->file('files', [])));
        $description = $request->filled('file_description') ? (string) $request->input('file_description') : null;

        try {
            foreach ($uploads as $upload) {
                ProjectUploadGuard::check($upload);
            }

            DB::transaction(function () use ($request, $project, $stage, $action, $storeFile, $uploads, $description): void {
                $saved = $action($project, $stage, $request->validated(), $request->user());

                foreach ($uploads as $upload) {
                    $storeFile($project, $upload, 'stage', $saved->id, null, $description, $request->user());
                }
            });
        } catch (InvalidArgumentException $e) {
            return $e->getMessage();
        }

        return null;
    }
}
