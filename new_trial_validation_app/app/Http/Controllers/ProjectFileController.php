<?php

namespace App\Http\Controllers;

use App\Actions\Projects\DeleteProjectFile;
use App\Actions\Projects\LogProjectActivity;
use App\Actions\Projects\StoreProjectFile;
use App\Http\Requests\Projects\StoreProjectFileRequest;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Support\ProjectOptions;
use App\Support\RangeFileResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Upload / download / delete of project files. Files are never reachable by a
 * public path: the `project_files` disk is private and `show()` streams
 * through the policy-gated route.
 */
class ProjectFileController extends Controller
{
    public function store(StoreProjectFileRequest $request, int $project, StoreProjectFile $action): RedirectResponse
    {
        $project = Project::whereNull('deleted_at')->findOrFail($project);

        if ((string) $request->input('context') === 'quotation') {
            Gate::authorize('access-finance');
        }

        try {
            $action(
                $project,
                $request->file('file'),
                (string) $request->input('context'),
                $request->filled('stage_id') ? (int) $request->input('stage_id') : null,
                $request->filled('quotation_id') ? (int) $request->input('quotation_id') : null,
                $request->filled('description') ? (string) $request->input('description') : null,
                $request->user(),
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.toast.file_uploaded')]);

        return to_route('projects.show', $project);
    }

    public function show(int $project, int $file): SymfonyResponse
    {
        $project = Project::whereNull('deleted_at')->findOrFail($project);

        Gate::authorize('view', $project);

        $file = ProjectFile::where('project_id', $project->id)->findOrFail($file);

        if ($file->context === 'quotation') {
            Gate::authorize('access-finance');
        }

        $stored = basename($file->stored_name);
        $disk = Storage::disk('project_files');

        abort_unless($stored !== '' && ! $file->is_missing && $disk->exists($stored), 404);

        $extension = strtolower(pathinfo($stored, PATHINFO_EXTENSION));
        $inlineType = ProjectOptions::INLINE_TYPES[$extension] ?? null;

        return RangeFileResponse::make($disk, $stored, $file->file_name, [
            'Content-Type' => $inlineType ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ], $inlineType !== null);
    }

    /**
     * Edits the description ("keterangan") of an uploaded file. Legacy let the
     * PIC fill it in after the upload, so documentation could be annotated
     * later.
     */
    public function update(Request $request, int $project, int $file, LogProjectActivity $log): RedirectResponse
    {
        $project = Project::whereNull('deleted_at')->findOrFail($project);
        $file = ProjectFile::where('project_id', $project->id)->findOrFail($file);

        Gate::authorize('update', $project);

        if ($file->context === 'quotation') {
            Gate::authorize('access-finance');
        }

        $data = $request->validate(['description' => ['nullable', 'string', 'max:500']]);
        $description = trim((string) ($data['description'] ?? ''));

        $file->description = $description === '' ? null : $description;
        $file->save();

        $log($request->user(), 'UPDATE_FILE', $project->id, $project->name, null, ['file' => $file->file_name]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.toast.file_updated')]);

        return to_route('projects.show', $project);
    }

    public function destroy(Request $request, int $project, int $file, DeleteProjectFile $action): RedirectResponse
    {
        $project = Project::whereNull('deleted_at')->findOrFail($project);
        $file = ProjectFile::where('project_id', $project->id)->findOrFail($file);

        Gate::authorize('update', $project);

        $action($project, $file, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.toast.file_deleted')]);

        return to_route('projects.show', $project);
    }
}
