<?php

namespace App\Http\Controllers;

use App\Actions\Projects\DeleteProjectQuotation;
use App\Actions\Projects\SaveProjectQuotation;
use App\Actions\Projects\StoreProjectFile;
use App\Http\Requests\Projects\SaveProjectQuotationRequest;
use App\Models\Project;
use App\Models\ProjectQuotation;
use App\Support\ProjectOptions;
use App\Support\ProjectUploadGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Quotation & PO. The cross-project list lives here (`projects.quotations.index`);
 * creating/editing happens inside a project's detail page (K3 default: no
 * budget/actual UI yet, only quotations).
 */
class ProjectQuotationController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Project::class);
        Gate::authorize('access-finance');

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'status' => (string) $request->query('status', ''),
            'vendor' => (string) $request->query('vendor', ''),
        ];

        $like = $filters['q'] === '' ? null : '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['q']).'%';
        $byStatusVendor = fn ($query) => $query
            ->when($filters['status'] !== '', fn ($w) => $w->where('pm_quotations.status', $filters['status']))
            ->when($filters['vendor'] !== '', fn ($w) => $w->where('pm_quotations.vendor_name', $filters['vendor']));

        // One block per project (like the old tracker), so the page is paginated by
        // project and each block can show its own "lowest quotation" summary.
        $matching = ProjectQuotation::query()
            ->join('pm_projects', 'pm_projects.id', '=', 'pm_quotations.project_id')
            ->whereNull('pm_projects.deleted_at')
            ->when($like !== null, fn ($query) => $query->where(fn ($w) => $w->where('pm_quotations.vendor_name', 'like', $like)
                ->orWhere('pm_quotations.quotation_no', 'like', $like)
                ->orWhere('pm_projects.name', 'like', $like)
                ->orWhere('pm_projects.code', 'like', $like)))
            ->tap($byStatusVendor)
            ->select('pm_quotations.project_id');

        $items = Project::query()
            ->whereNull('deleted_at')
            ->whereIn('id', $matching)
            ->with(['quotations' => fn ($query) => $query->with('file')->tap($byStatusVendor)->orderBy('pm_quotations.id')])
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(function (Project $project) {
                $rows = $project->quotations;
                $candidates = $rows->where('status', '!=', 'Ditolak')->where('amount', '>', 0);
                $mixed = $candidates->pluck('currency')->unique()->count() > 1;
                $lowest = $mixed ? null : $candidates->sortBy('amount')->first();

                return [
                    'project_id' => $project->id,
                    'project_name' => $project->name,
                    'project_code' => $project->code,
                    'mixed_currency' => $mixed,
                    'lowest' => $lowest === null ? null : [
                        'id' => $lowest->id,
                        'amount' => (float) $lowest->amount,
                        'currency' => $lowest->currency,
                        'vendor_name' => $lowest->vendor_name,
                    ],
                    'quotations' => $rows->map(fn (ProjectQuotation $q) => [
                        'id' => $q->id,
                        'vendor_name' => $q->vendor_name,
                        'quotation_no' => $q->quotation_no,
                        'amount' => (float) $q->amount,
                        'currency' => $q->currency,
                        'quotation_date' => $q->quotation_date?->format('Y-m-d'),
                        'valid_until' => $q->valid_until?->format('Y-m-d'),
                        'status' => $q->status,
                        'note' => $q->note,
                        'link' => $q->link,
                        'file' => $q->file === null ? null : [
                            'name' => $q->file->file_name,
                            'url' => route('projects.files.show', [$project->id, $q->file->id]),
                        ],
                    ])->values()->all(),
                ];
            });

        return Inertia::render('projects/quotations', [
            'items' => $items,
            'filters' => $filters,
            'options' => [
                'statuses' => ProjectOptions::QUOTATION_STATUSES,
                'vendors' => ProjectQuotation::query()->where('vendor_name', '!=', '')->distinct()->orderBy('vendor_name')->pluck('vendor_name'),
            ],
        ]);
    }

    public function store(SaveProjectQuotationRequest $request, int $project, SaveProjectQuotation $action, StoreProjectFile $storeFile): RedirectResponse
    {
        Gate::authorize('access-finance');
        $project = Project::whereNull('deleted_at')->findOrFail($project);

        if (($error = $this->saveWithOptionalFile($request, $project, null, $action, $storeFile)) !== null) {
            return back()->withErrors(['file' => $error]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.toast.quotation_saved')]);

        return to_route('projects.show', $project);
    }

    public function update(SaveProjectQuotationRequest $request, int $project, int $quotation, SaveProjectQuotation $action, StoreProjectFile $storeFile): RedirectResponse
    {
        Gate::authorize('access-finance');
        $project = Project::whereNull('deleted_at')->findOrFail($project);
        $quotation = ProjectQuotation::where('project_id', $project->id)->findOrFail($quotation);

        if (($error = $this->saveWithOptionalFile($request, $project, $quotation, $action, $storeFile)) !== null) {
            return back()->withErrors(['file' => $error]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.toast.quotation_saved')]);

        return to_route('projects.show', $project);
    }

    public function destroy(Request $request, int $project, int $quotation, DeleteProjectQuotation $action): RedirectResponse
    {
        Gate::authorize('access-finance');
        $project = Project::whereNull('deleted_at')->findOrFail($project);
        $quotation = ProjectQuotation::where('project_id', $project->id)->findOrFail($quotation);

        Gate::authorize('update', $project);

        $action($project, $quotation, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.toast.quotation_deleted')]);

        return to_route('projects.show', $project);
    }

    /**
     * Saves the quotation and, when a file was attached in the same form,
     * stores it as the quotation's file (a new file replaces the old one).
     * The file is checked first so a refused file saves nothing. Returns an
     * error message, or null on success.
     */
    private function saveWithOptionalFile(
        SaveProjectQuotationRequest $request,
        Project $project,
        ?ProjectQuotation $quotation,
        SaveProjectQuotation $action,
        StoreProjectFile $storeFile,
    ): ?string {
        $file = $request->file('file');
        $upload = $file instanceof UploadedFile ? $file : null;

        try {
            if ($upload !== null) {
                ProjectUploadGuard::check($upload);
            }

            DB::transaction(function () use ($request, $project, $quotation, $action, $storeFile, $upload): void {
                $saved = $action($project, $quotation, $request->validated(), $request->user());

                if ($upload !== null) {
                    $storeFile($project, $upload, 'quotation', null, $saved->id, null, $request->user());
                }
            });
        } catch (InvalidArgumentException $e) {
            return $e->getMessage();
        }

        return null;
    }
}
