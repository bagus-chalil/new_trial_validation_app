<?php

namespace App\Http\Controllers;

use App\Actions\Improvements\CloseImprovement;
use App\Actions\Improvements\ConvertImprovementToProject;
use App\Actions\Improvements\DeleteImprovement;
use App\Actions\Improvements\ReviewImprovement;
use App\Actions\Improvements\SaveImprovement;
use App\Actions\Improvements\StoreImprovementFile;
use App\Actions\Validation\AssignImprovementNumber;
use App\Actions\Validation\LinkCaseImprovement;
use App\Http\Requests\Improvements\ReviewImprovementRequest;
use App\Http\Requests\Improvements\SaveImprovementRequest;
use App\Models\ActivityLog;
use App\Models\Improvement;
use App\Models\ImprovementFile;
use App\Models\Project;
use App\Models\Trial;
use App\Models\User;
use App\Models\ValidationAssessment;
use App\Models\ValidationCase;
use App\Models\ValidationCaseLink;
use App\Models\ValidationClientDecision;
use App\Models\ValidationImprovementEvaluation;
use App\Policies\ImprovementPolicy;
use App\Services\Ai\Bot\Forms\SubmitImprovementForm;
use App\Services\Validation\ValidationRoles;
use App\Support\ProjectOptions;
use App\Support\ProjectUploadGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Improvement board of the Projects module (PROJECT_MODULE_PLAN.md Fase 3):
 * everybody submits, PI reviews, "To Project" creates a project.
 */
class ImprovementController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Improvement::class);

        $user = $request->user();
        $q = trim((string) $request->query('q', ''));
        $source = (string) $request->query('source', '');
        $source = in_array($source, Improvement::SOURCES, true) ? $source : '';
        $status = (string) $request->query('status', '');
        $status = in_array($status, Improvement::STATUSES, true) ? $status : '';
        $via = (string) $request->query('via', '');
        $via = in_array($via, ['project', 'non_project'], true) ? $via : '';

        $query = Improvement::query()->whereNull('deleted_at');

        if (! app(ImprovementPolicy::class)->seesAll($user)) {
            $query->where('submitted_by_user_id', $user->id);
        }

        $items = $query
            // PIE's own Self Improvements live in the portfolio; here only on request.
            ->when($source !== '', fn ($w) => $w->where('source', $source), fn ($w) => $w->requests())
            ->when($status !== '', fn ($w) => $w->where('status', $status))
            ->when($via === 'project', fn ($w) => $w->whereNotNull('project_id'))
            ->when($via === 'non_project', fn ($w) => $w->whereNull('project_id'))
            ->when($q !== '', function ($w) use ($q) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
                $w->where(fn ($x) => $x->where('title', 'like', $like)
                    ->orWhere('submitted_by_name', 'like', $like)
                    ->orWhere('department', 'like', $like)
                    ->orWhere('type', 'like', $like)
                    ->orWhere('issue', 'like', $like));
            })
            ->orderByDesc('id')
            ->limit(300)
            ->get();

        $numbers = AssignImprovementNumber::numbersFor($items->pluck('id'));

        $prefill = $this->prefillFromTrial((int) $request->query('from_trial', 0), $user);
        $isPie = ValidationRoles::isPie($user);

        return Inertia::render('improvements/index', [
            'items' => $items->map(fn (Improvement $i) => $this->summary($i) + ['number' => $numbers[$i->id] ?? null])->values(),
            'statuses' => Improvement::STATUSES,
            'sources' => Improvement::SOURCES,
            'filters' => ['q' => $q, 'source' => $source, 'status' => $status, 'via' => $via],
            'defaults' => ['department' => $this->defaultDepartment($user)],
            'options' => [
                'departments' => SaveImprovementRequest::departments($user),
                'types' => SaveImprovementRequest::types(),
            ],
            // PIE/Admin open a Project (Self Improvement) instead of filing a request,
            // except when raising one from a trial report.
            'can' => [
                'create' => $user->can('create', Improvement::class) && (! $isPie || $prefill !== null),
                'create_project' => $user->can('create', Project::class),
            ],
            'prefill' => $prefill,
            // Sidebar shortcut "Ajukan Improvement" opens the dialog straight away.
            'openCreate' => $request->boolean('ajukan'),
            // Answers collected by the chatbot; the photos are added here.
            'draft' => $request->boolean('draft') ? SubmitImprovementForm::draft($user) : null,
            'uploadLimitMb' => ProjectOptions::MAX_UPLOAD_BYTES / 1024 / 1024,
        ]);
    }

    public function store(SaveImprovementRequest $request, SaveImprovement $action, StoreImprovementFile $storeFile): RedirectResponse
    {
        $user = $request->user();

        // The kind is decided here, never taken from the client: a valid trial the
        // submitter may view makes it a trial improvement, anything else a request
        // from another department (which PIE/Admin file as a Project instead).
        $trial = $this->trialFor((int) $request->input('from_trial', 0), $user);
        $source = $trial !== null ? Improvement::SOURCE_TRIAL : Improvement::SOURCE_OTHER_DEPARTMENT;

        if ($source === Improvement::SOURCE_OTHER_DEPARTMENT && ValidationRoles::isPie($user)) {
            abort(403, __('improvements.errors.pie_use_project'));
        }

        /** @var list<UploadedFile> $uploads */
        $uploads = array_values((array) $request->file('files', []));
        $description = $request->filled('file_description') ? (string) $request->input('file_description') : null;

        // Every file is checked first, so one refused file saves nothing.
        try {
            foreach ($uploads as $upload) {
                ProjectUploadGuard::check($upload);
            }

            $improvement = DB::transaction(function () use ($action, $storeFile, $request, $user, $source, $trial, $uploads, $description): Improvement {
                $saved = $action(null, $request->validated(), $user, [
                    'source' => $source,
                    'source_trial_id' => $trial?->id,
                ]);
                foreach ($uploads as $upload) {
                    $storeFile($saved, $upload, $description, $user);
                }

                return $saved;
            });
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['files' => $e->getMessage()]);
        }

        SubmitImprovementForm::forgetDraft($user);

        if ($trial !== null) {
            $this->linkTrialCase($improvement, $trial, $user);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('improvements.toast.submitted')]);

        return to_route('projects.improvements.show', $improvement);
    }

    public function show(Request $request, int $improvement): Response
    {
        $improvement = Improvement::whereNull('deleted_at')->findOrFail($improvement);

        Gate::authorize('view', $improvement);

        $user = $request->user();

        $files = ImprovementFile::where('improvement_id', $improvement->id)->orderByDesc('id')->get();

        $logs = ActivityLog::query()
            ->where('module', 'IMPROVEMENT')
            ->where('record_id', (string) $improvement->id)
            ->orderByDesc('id')
            ->limit(30)
            ->get(['id', 'user_name', 'action', 'created_at']);

        $project = $improvement->project_id
            ? $improvement->project()->whereNull('deleted_at')->first(['id', 'name', 'code'])
            : null;

        return Inertia::render('improvements/show', [
            'improvement' => [
                ...$this->summary($improvement),
                'number' => AssignImprovementNumber::numbersFor([$improvement->id])[$improvement->id] ?? null,
                'source_trial' => $this->sourceTrial($improvement, $user),
                'background' => $improvement->background,
                'purpose' => $improvement->purpose,
                'goals' => $improvement->goals,
                'issue' => $improvement->issue,
                'saving_mp' => $improvement->saving_mp,
                'quality_metric' => $improvement->quality_metric,
                'links' => $this->linkUrls($improvement->links),
                'pi_owner' => $improvement->pi_owner,
                'pi_feedback' => $improvement->pi_feedback,
                'pi_suggestion' => $improvement->pi_suggestion,
                'pi_action' => $improvement->pi_action,
                'pi_reason' => $improvement->pi_reason,
                'feedback_log' => $this->feedbackLog($improvement->feedback_log),
                'updated_by_name' => $improvement->updated_by_name,
                'after_condition' => $improvement->after_condition,
                'after_result' => $improvement->after_result,
                'after_date' => $improvement->after_date?->toDateString(),
                'after_pic' => $improvement->after_pic,
                'after_links' => collect($improvement->after_links ?? [])
                    ->filter(fn ($l) => is_array($l) && preg_match('#^https?://#i', (string) ($l['url'] ?? '')) === 1)
                    ->map(fn ($l) => ['title' => (string) ($l['title'] ?? ''), 'url' => (string) $l['url']])
                    ->values(),
            ],
            'project' => $project ? [
                'id' => $project->id,
                'name' => $project->name,
                'code' => $project->code,
                'can_open' => Gate::forUser($user)->allows('viewAny', Project::class),
            ] : null,
            'validationCase' => $this->linkedCase($improvement),
            'canCreateAssessment' => Schema::hasTable('vd_case_links') && $user->can('create', ValidationAssessment::class),
            'evaluations' => ValidationImprovementEvaluation::query()->where('improvement_id', $improvement->id)->get()
                ->mapWithKeys(fn ($e) => [$e->aspect => [
                    'before_condition' => (string) $e->before_condition,
                    'improvement' => (string) $e->improvement,
                    'after_condition' => (string) $e->after_condition,
                    'trial_date' => $e->trial_date?->toDateString(),
                ]])->all(),
            'files' => $files->map(fn (ImprovementFile $f) => [
                'id' => $f->id,
                'file_name' => $f->file_name,
                'mime_type' => $f->mime_type,
                'size_bytes' => $f->size_bytes,
                'description' => $f->description,
                'uploaded_at' => $f->uploaded_at?->format('Y-m-d H:i'),
                'is_missing' => $f->is_missing,
                'phase' => $f->phase,
                'url' => route('projects.improvements.files.show', [$improvement->id, $f->id]),
            ])->values(),
            'logs' => $logs->map(fn (ActivityLog $l) => [
                'id' => $l->id,
                'user_name' => $l->user_name,
                'action' => $l->action,
                'created_at' => $l->created_at?->format('Y-m-d H:i'),
            ]),
            'options' => [
                'statuses' => Improvement::STATUSES,
                'decisions' => Improvement::DECISIONS,
                'departments' => SaveImprovementRequest::departments($user),
                'types' => SaveImprovementRequest::types(),
            ],
            'can' => [
                'update' => $user->can('update', $improvement),
                'review' => $user->can('review', $improvement),
                'delete' => $user->can('delete', $improvement),
                'attach' => $user->can('update', $improvement) || $user->can('review', $improvement),
                'convert' => $user->can('review', $improvement) && $project === null,
                'close' => $user->can('review', $improvement) && CloseImprovement::isOpen($improvement),
            ],
            'uploadLimitMb' => ProjectOptions::MAX_UPLOAD_BYTES / 1024 / 1024,
        ]);
    }

    public function update(SaveImprovementRequest $request, int $improvement, SaveImprovement $action): RedirectResponse
    {
        $improvement = Improvement::whereNull('deleted_at')->findOrFail($improvement);

        $action($improvement, $request->validated(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('improvements.toast.updated')]);

        return to_route('projects.improvements.show', $improvement);
    }

    public function review(ReviewImprovementRequest $request, int $improvement, ReviewImprovement $action): RedirectResponse
    {
        $improvement = Improvement::whereNull('deleted_at')->findOrFail($improvement);

        $action($improvement, $request->validated(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('improvements.toast.reviewed')]);

        return to_route('projects.improvements.show', $improvement);
    }

    public function convert(Request $request, int $improvement, ConvertImprovementToProject $action): RedirectResponse
    {
        $improvement = Improvement::whereNull('deleted_at')->findOrFail($improvement);

        Gate::authorize('review', $improvement);

        try {
            $project = $action($improvement, $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['convert' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('improvements.toast.converted')]);

        return to_route('projects.show', $project);
    }

    public function close(Request $request, int $improvement, CloseImprovement $action): RedirectResponse
    {
        $improvement = Improvement::whereNull('deleted_at')->findOrFail($improvement);

        Gate::authorize('review', $improvement);

        if (! CloseImprovement::isOpen($improvement)) {
            return back()->withErrors(['close' => __('improvements.errors.already_final')]);
        }

        $action->done($improvement, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('improvements.toast.closed')]);

        return to_route('projects.improvements.show', $improvement);
    }

    public function reject(Request $request, int $improvement, CloseImprovement $action): RedirectResponse
    {
        $improvement = Improvement::whereNull('deleted_at')->findOrFail($improvement);

        Gate::authorize('review', $improvement);

        $data = $request->validate(['reason' => ['required', 'string', 'max:5000']]);

        if (! CloseImprovement::isOpen($improvement)) {
            return back()->withErrors(['reason' => __('improvements.errors.already_final')]);
        }

        $action->reject($improvement, $request->user(), $data['reason']);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('improvements.toast.rejected')]);

        return to_route('projects.improvements.show', $improvement);
    }

    public function destroy(Request $request, int $improvement, DeleteImprovement $action): RedirectResponse
    {
        $improvement = Improvement::whereNull('deleted_at')->findOrFail($improvement);

        Gate::authorize('delete', $improvement);

        $action($improvement, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('improvements.toast.deleted')]);

        return to_route('projects.improvements.index');
    }

    /**
     * The v2.0 Case this Improvement is tied to, if any.
     *
     * @return array{id: int, case_no: string}|null
     */
    private function linkedCase(Improvement $improvement): ?array
    {
        if (! Schema::hasTable('vd_case_links')) {
            return null;
        }

        $caseId = ValidationCaseLink::query()
            ->where('kind', 'improvement')
            ->where('ref_key', (string) $improvement->id)
            ->value('case_id');

        $case = $caseId === null ? null : ValidationCase::query()->whereNull('deleted_at')->where('id', $caseId)->first();

        return $case === null ? null : ['id' => $case->id, 'case_no' => $case->case_no];
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Improvement $i): array
    {
        return [
            'id' => $i->id,
            'title' => $i->title,
            'department' => $i->department,
            'type' => $i->type,
            'source' => $i->source ?: Improvement::SOURCE_OTHER_DEPARTMENT,
            'status' => $i->status,
            'decision' => $i->decision,
            'submitted_by_name' => $i->submitted_by_name,
            'submitted_at' => $i->submitted_at?->format('Y-m-d'),
            'project_id' => $i->project_id,
        ];
    }

    /**
     * Plain list of http(s) URLs. Rows imported before the importer cleaned
     * them hold the old tracker's link objects ({id, url, title, ...}).
     *
     * @param  array<int, mixed>|null  $links
     * @return list<string>
     */
    private function linkUrls(?array $links): array
    {
        $out = [];

        foreach ($links ?? [] as $link) {
            $url = trim((string) (is_array($link) ? ($link['url'] ?? '') : $link));
            if (preg_match('#^https?://#i', $url) === 1) {
                $out[] = $url;
            }
        }

        return $out;
    }

    /**
     * Normalise feedback entries to one shape. Entries written by this app
     * are `{at: 'Y-m-d H:i:s', by, status, decision, text}`; entries imported
     * from Project Tracking carry `at` as epoch milliseconds and keep the
     * message in `feedback` (plus an optional `action` note).
     *
     * @param  array<int, mixed>|null  $log
     * @return list<array{at: string, by: string, status: string, decision: string, text: string}>
     */
    private function feedbackLog(?array $log): array
    {
        $out = [];

        foreach ($log ?? [] as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $at = $entry['at'] ?? '';
            if (is_int($at) || is_float($at) || (is_string($at) && ctype_digit($at))) {
                $at = Carbon::createFromTimestampMs((int) $at)
                    ->setTimezone((string) config('app.timezone'))
                    ->format('Y-m-d H:i');
            }

            $text = trim((string) ($entry['text'] ?? $entry['feedback'] ?? ''));
            $action = trim((string) ($entry['action'] ?? ''));
            if ($action !== '' && ! array_key_exists('text', $entry)) {
                $text = trim($text."\n".$action);
            }

            $out[] = [
                'at' => (string) $at,
                'by' => (string) ($entry['by'] ?? ''),
                'status' => (string) ($entry['status'] ?? ''),
                'decision' => (string) ($entry['decision'] ?? ''),
                'text' => $text,
            ];
        }

        return $out;
    }

    /**
     * "Buat Improvement" from the Improve Next Batch list: opens the create
     * dialog pre-filled with the trial's data (Tahap 8b).
     *
     * @return array{title: string, issue: string, background: string, trial_id: int, trial_code: string}|null
     */
    private function prefillFromTrial(int $trialId, User $user): ?array
    {
        if ($trialId <= 0 || ! $user->can('create', Improvement::class)) {
            return null;
        }

        $trial = $this->trialFor($trialId, $user);
        if ($trial === null) {
            return null;
        }

        $note = Schema::hasTable('vd_trial_client_decisions')
            ? ValidationClientDecision::query()->where('trial_id', $trial->id)->value('note')
            : null;

        return [
            'title' => trim('Improvement '.$trial->product_name),
            'issue' => trim((string) $note),
            'background' => "Dari trial {$trial->trial_code} ({$trial->product_name}, FG {$trial->finish_good_code}).",
            'trial_id' => $trial->id,
            'trial_code' => (string) $trial->trial_code,
        ];
    }

    /** The trial an improvement may be raised from: it must exist and the user must be allowed to view it. */
    private function trialFor(int $trialId, User $user): ?Trial
    {
        if ($trialId <= 0 || ! $user->can('create', Improvement::class)) {
            return null;
        }

        $trial = Trial::query()->whereNull('deleted_at')->find($trialId);

        return $trial !== null && Gate::forUser($user)->allows('view', $trial) ? $trial : null;
    }

    /** Department field default: the user's own, empty when the account has none. */
    private function defaultDepartment(User $user): string
    {
        $own = SaveImprovementRequest::ownDepartment($user);

        return in_array($own, SaveImprovementRequest::departments($user), true) ? $own : '';
    }

    /**
     * The trial a trial-kind improvement came from, for a link on the detail
     * page; null when the viewer may not open that trial (no leak).
     *
     * @return array{id: int, trial_code: string}|null
     */
    private function sourceTrial(Improvement $improvement, User $user): ?array
    {
        if ($improvement->source !== Improvement::SOURCE_TRIAL || ! $improvement->source_trial_id) {
            return null;
        }

        $trial = Trial::query()->whereNull('deleted_at')->find($improvement->source_trial_id);

        return $trial !== null && Gate::forUser($user)->allows('view', $trial)
            ? ['id' => $trial->id, 'trial_code' => (string) $trial->trial_code]
            : null;
    }

    /** Ties a trial improvement to the Case its trial belongs to (derived on the server, not sent by the client). */
    private function linkTrialCase(Improvement $improvement, Trial $trial, User $user): void
    {
        if (! Schema::hasTable('vd_case_links')) {
            return;
        }

        $caseId = ValidationCaseLink::query()->where('kind', 'trial')->where('ref_id', $trial->id)->value('case_id');
        $case = $caseId === null ? null : ValidationCase::query()->whereNull('deleted_at')->where('id', $caseId)->first();

        if ($case !== null) {
            app(LinkCaseImprovement::class)->link($case, $improvement, $user);
        }
    }
}
