<?php

namespace App\Http\Controllers;

use App\Actions\Validation\JourneyCommentWorkflow;
use App\Actions\Validation\RiskAssessmentWorkflow;
use App\Actions\Validation\SaveAttemptReason;
use App\Actions\Validation\SaveClientDecision;
use App\Models\ActivityLog;
use App\Models\JourneyDocument;
use App\Models\Mixing;
use App\Models\QcoForm;
use App\Models\RiskAssessment;
use App\Models\RiskAssessmentChange;
use App\Models\Tooling;
use App\Models\Trial;
use App\Models\User;
use App\Models\ValidationAssessment;
use App\Models\ValidationAssessmentExtra;
use App\Models\ValidationCase;
use App\Models\ValidationCaseLink;
use App\Services\Localization\Locales;
use App\Services\Pdf\PdfService;
use App\Services\Validation\CaseJourney;
use App\Services\Validation\CaseStatus;
use App\Services\Validation\CaseTimeline;
use App\Services\Validation\FeedbackLoopWorkflow;
use App\Services\Validation\FgMappingStatus;
use App\Services\Validation\IpcBatchLookup;
use App\Services\Validation\JourneyStages;
use App\Services\Validation\QcoFormProps;
use App\Services\Validation\RiskAssessmentRules as RiskRules;
use App\Services\Validation\ValidationRoles;
use App\Support\CaseClassification;
use App\Support\CaseCohort;
use App\Support\ValidationCaseType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Trial Validation v2.0 Product Journey (minimal, Tahap 1): the Case list and
 * one page per Case with how many times it was trialled, the result of each
 * attempt, and what is linked to it. Read-only except for recording the
 * client approval evidence.
 */
class ValidationJourneyController extends Controller
{
    public function index(Request $request, CaseJourney $journey): Response
    {
        Gate::authorize('viewAny', ValidationCase::class);

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'type' => trim((string) $request->query('type', '')),
            'cohort' => trim((string) $request->query('cohort', '')),
            'meeting_from' => trim((string) $request->query('meeting_from', '')),
            'meeting_to' => trim((string) $request->query('meeting_to', '')),
        ];

        $meetingDate = fn () => ValidationAssessment::query()
            ->select('validation_meeting_date')
            ->whereColumn('vd_assessments.case_id', 'vd_cases.id')
            ->whereNull('vd_assessments.deleted_at')
            ->limit(1);

        $ipcFgCodes = $filters['q'] === '' ? [] : app(IpcBatchLookup::class)->fgCodesForBatchTerm($filters['q']);

        $cases = ValidationCase::query()
            ->whereNull('deleted_at')
            ->with('product:id,product_name,finish_good_code')
            ->when($filters['type'] !== '' && in_array($filters['type'], ValidationCaseType::ALL, true), fn ($q) => $q->where('case_type', $filters['type']))
            ->when(in_array($filters['cohort'], [CaseCohort::ELIGIBLE, CaseCohort::HISTORICAL], true), fn ($q) => CaseCohort::scope($q, $filters['cohort']))
            ->when($filters['q'] !== '', function ($q) use ($filters, $ipcFgCodes) {
                $like = '%'.addcslashes($filters['q'], '%_\\').'%';
                $q->where(function ($q) use ($like, $ipcFgCodes) {
                    $q->where('case_no', 'like', $like)
                        ->orWhere('journey_no', 'like', $like)
                        ->orWhere('product_name', 'like', $like)
                        ->orWhereHas('product', fn ($p) => $p->where('product_name', 'like', $like)->orWhere('finish_good_code', 'like', $like))
                        // Tahap 9: find a Case from an IM number or an IPC batch / Run ID.
                        ->orWhereIn('id', ValidationCaseLink::query()->where('kind', 'im')->where('ref_key', 'like', $like)->select('case_id'))
                        ->when($ipcFgCodes !== [], fn ($w) => $w->orWhereHas('product', fn ($p) => $p->whereIn(DB::raw('UPPER(TRIM(finish_good_code))'), $ipcFgCodes)));
                });
            })
            ->when($filters['meeting_from'] !== '' || $filters['meeting_to'] !== '', fn ($q) => $q->whereIn('id', ValidationAssessment::query()
                ->whereNull('deleted_at')
                ->when($filters['meeting_from'] !== '', fn ($a) => $a->whereDate('validation_meeting_date', '>=', $filters['meeting_from']))
                ->when($filters['meeting_to'] !== '', fn ($a) => $a->whereDate('validation_meeting_date', '<=', $filters['meeting_to']))
                ->select('case_id')))
            // Latest meeting first; Cases without a meeting date follow, newest first.
            ->orderByDesc($meetingDate())
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $user = $request->user();
        $meetingDates = ValidationAssessment::query()
            ->whereNull('deleted_at')
            ->whereIn('case_id', $cases->pluck('id'))
            ->get(['case_id', 'validation_meeting_date'])
            ->keyBy('case_id');
        $rows = $cases->getCollection()->map(function (ValidationCase $case) use ($journey, $user, $meetingDates) {
            $built = $journey->build($case, $user);

            return [
                'id' => $case->id,
                'case_no' => $case->case_no,
                'journey_no' => $case->displayNo(),
                'case_type' => $case->case_type,
                'meeting_date' => $meetingDates->get($case->id)?->validation_meeting_date?->toDateString(),
                'product_name' => $built['case']['product_name'],
                'finish_good_code' => $built['case']['finish_good_code'],
                'total' => $built['summary']['total'],
                'counts' => $built['summary']['counts'],
                'last_result' => $built['summary']['last_result'],
                'cohort' => CaseCohort::forCase($case),
                'classification' => CaseClassification::forCase($case),
            ];
        });

        return Inertia::render('journey/index', [
            'cases' => [
                'data' => $rows->values(),
                'current_page' => $cases->currentPage(),
                'last_page' => $cases->lastPage(),
                'per_page' => $cases->perPage(),
                'total' => $cases->total(),
                'links' => $cases->linkCollection()->all(),
            ],
            'filters' => $filters,
            'caseTypes' => ValidationCaseType::ALL,
            'canStart' => Gate::forUser($user)->allows('create', ValidationAssessment::class),
            'canStartQco' => ValidationRoles::isQaEditor($user),
        ]);
    }

    public function show(Request $request, int $case, CaseJourney $journey, CaseTimeline $timeline): Response
    {
        $case = ValidationCase::query()->whereNull('deleted_at')->findOrFail($case);
        Gate::authorize('view', $case);

        $built = $journey->build($case, $request->user());
        $fgFallback = $this->assessmentFgCode($case);
        if (($built['case']['finish_good_code'] ?? null) === null && $fgFallback !== null) {
            $built['case']['finish_good_code'] = $fgFallback;
        }
        $ipc = app(IpcBatchLookup::class)->forCase($case);
        $mixings = $journey->mixings($case);
        $extras = $journey->extras($case);
        $numbers = $journey->numbers($case, $request->user());
        $feedbackLoops = app(FeedbackLoopWorkflow::class)->forCase($case, $request->user());

        $risk = $this->riskPayload($case, $request->user(), $extras);

        $qcoModel = QcoForm::query()->whereNull('deleted_at')->where('case_id', $case->id)->first();
        $qcoProps = $qcoModel === null ? null : QcoFormProps::for($request, $qcoModel);

        return Inertia::render('journey/show', [
            'qcoPanel' => $qcoProps,
            'journeyDocuments' => $this->documentsFor($case),
            'canUploadDocuments' => JourneyCommentWorkflow::canComment($request->user()),
            'riskAssessment' => $risk,
            ...$built,
            ...$extras,
            ...$numbers,
            'stages' => app(JourneyStages::class)->build([
                'qcoForm' => $qcoProps['form'] ?? null,
                ...$built,
                ...$extras,
                ...$numbers,
                'riskAssessment' => $risk,
                'ipc' => $ipc,
                'feedbackLoops' => $feedbackLoops,
            ]),
            'ipc' => $ipc,
            'mixings' => $mixings,
            'timeline' => $timeline->build($case, $built['attempts'], $mixings, $ipc, $request->user()),
            'feedbackLoops' => $feedbackLoops,
            'thread' => app(JourneyCommentWorkflow::class)->thread($case),
            'canComment' => JourneyCommentWorkflow::canComment($request->user()),
            'loopCandidates' => FeedbackLoopWorkflow::available() ? app(FeedbackLoopWorkflow::class)->candidates($case, $request->user()) : null,
            'canManageLoops' => Gate::forUser($request->user())->allows('manageFeedbackLoop', $case),
            'aiEnabled' => (bool) config('ai.insights.enabled'),
            'canCreateMixing' => Gate::forUser($request->user())->allows('create', Mixing::class),
            'canCreateTrial' => Gate::forUser($request->user())->allows('create', Trial::class),
            'canManageCase' => ValidationRoles::isPie($request->user()),
            // Phase 9: the QCO form that started this Journey (null for older Journeys).
            'qcoFormId' => $qcoModel?->id,
            'canEditAssessment' => Gate::forUser($request->user())->allows('create', ValidationAssessment::class),
            'canRecordClientApproval' => Gate::forUser($request->user())->allows('recordClientApproval', $case),
            'classification' => CaseClassification::forCase($case),
            'classificationOptions' => [
                'process_areas' => CaseClassification::PROCESS_AREAS,
                'purposes' => CaseClassification::PURPOSES,
                'subjects' => CaseClassification::SUBJECTS,
                'document_types' => CaseClassification::DOCUMENT_TYPES,
            ],
            'canClassify' => ValidationRoles::isPie($request->user()) || $request->user()->isStaff(),
            'cohort' => CaseCohort::forCase($case),
            'cohortCutoff' => CaseCohort::cutoff()->toDateString(),
            'fgMapping' => FgMappingStatus::forProduct($case->product, $fgFallback),
            'canVerifyFg' => ValidationRoles::isPie($request->user()) || ValidationRoles::isQa($request->user()),
            'caseStatus' => CaseStatus::forCase($case),
            'caseStatusOptions' => CaseStatus::MANUAL,
            'canSetStatus' => ValidationRoles::isPie($request->user()),
            'canRecordReason' => ValidationRoles::isPie($request->user()) || ValidationRoles::isRni($request->user()) || $request->user()->isStaff(),
            'reasonCategories' => SaveAttemptReason::CATEGORIES,
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    private function documentsFor(ValidationCase $case): array
    {
        return JourneyDocument::query()->whereNull('deleted_at')->where('case_id', $case->id)
            ->orderByDesc('id')->get()
            ->map(fn (JourneyDocument $d) => [
                'id' => $d->id,
                'kind' => $d->kind,
                'form_no' => JourneyDocument::KINDS[$d->kind] ?? '',
                'doc_date' => $d->doc_date?->toDateString(),
                'lab_numbers' => $d->lab_numbers ?? [],
                'cosmax_pic' => $d->cosmax_pic,
                'client_pic' => $d->client_pic,
                'cosmax_signed_at' => $d->cosmax_signed_at?->toDateString(),
                'client_signed_at' => $d->client_signed_at?->toDateString(),
                'notes' => $d->notes,
                'file_name' => $d->file_name,
                'uploaded_by' => $d->uploaded_by_name,
                'url' => route('journey.documents.show', [$case->id, $d->id]),
            ])->all();
    }

    /** FG code the Assessment stored while the Case still has no legacy product row. */
    private function assessmentFgCode(ValidationCase $case): ?string
    {
        if ($case->product?->finish_good_code !== null && trim((string) $case->product->finish_good_code) !== '') {
            return null;
        }

        $code = ValidationAssessmentExtra::query()
            ->whereIn('assessment_id', ValidationAssessment::query()->where('case_id', $case->id)->select('id'))
            ->value('fg_code');

        return $code !== null && trim((string) $code) !== '' ? trim((string) $code) : null;
    }

    /**
     * Risk Assessment (QCO Light) panel data: the four department cards, what the
     * viewer may do, and the Meeting-by-Exception agenda state. Null when the Case
     * has none yet (older Cases) so the panel can offer "start".
     *
     * @param  array<string, mixed>  $extras
     * @return array<string, mixed>
     */
    private function riskPayload(ValidationCase $case, User $user, array $extras): array
    {
        $canStart = RiskRules::canConfirm($user) || array_filter(RiskRules::DEPTS, fn ($d) => RiskRules::canFill($user, $d)) !== [];
        $ra = RiskAssessment::query()->where('case_id', $case->id)->first();
        if ($ra === null) {
            return ['exists' => false, 'status' => null, 'canStart' => $canStart];
        }

        $depts = $ra->depts()->get()->keyBy('dept');
        $changeRows = RiskAssessmentChange::query()->where('risk_assessment_id', $ra->id)->orderByDesc('recorded_at')->orderByDesc('id')->get();
        $pendingReview = RiskAssessmentWorkflow::pendingReview($depts->values(), $changeRows);
        $toolings = $extras['toolings'] ?? [];
        $toolingOutcome = RiskRules::toolingOutcome($toolings);
        $toolingNote = RiskRules::toolingNote($toolings);
        $cards = [];
        foreach (RiskRules::DEPTS as $key) {
            $d = $depts->get($key);
            $details = $d === null ? [] : ($d->details ?? []);
            if ($key === 'pie' && $toolings !== []) {
                // Phase 8: the result is read live from the linked Check Tooling, never asked.
                unset($details['tooling_result'], $details['tooling_note']);
                if ($toolingOutcome !== null) {
                    $details['tooling_result'] = $toolingOutcome;
                }
                if ($toolingNote !== null) {
                    $details['tooling_note'] = $toolingNote;
                }
            }
            $cards[] = [
                'dept' => $key,
                'closed' => $d?->isClosed() ?? false,
                'same_as_existing' => $d?->same_as_existing,
                'existing_sku' => $d?->existing_sku,
                'description' => $d?->description,
                'details' => $details,
                'trial_recommendation' => $d?->trial_recommendation,
                'risk' => $d?->risk,
                'closed_at' => $d?->closed_at?->toDateTimeString(),
                'canFill' => ! $ra->isFinal() && RiskRules::canFill($user, $key),
                'waiting_me' => ! $ra->isFinal() && ! ($d?->isClosed() ?? false) && RiskRules::canFill($user, $key),
                'needs_review' => in_array($key, $pendingReview, true),
            ];
        }

        $agenda = RiskRules::agendaState($ra, $depts->values());

        return [
            'exists' => true,
            'status' => $ra->status,
            'agenda' => $agenda,
            'cards' => $cards,
            'final_risk' => $ra->final_risk,
            'final_trial_scope' => $ra->final_trial_scope,
            'final_note' => $ra->final_note,
            'confirmed_via' => $ra->confirmed_via,
            'confirmed_at' => $ra->confirmed_at?->toDateTimeString(),
            'suggested_risk' => RiskRules::highest($depts->pluck('risk')),
            'meeting_reasons' => $agenda === 'meeting' ? RiskRules::meetingReasons($depts->values()) : [],
            'waiting_me' => RiskRules::waitingFor($user, $ra, $depts->values()),
            'scope_draft' => RiskAssessmentWorkflow::scopeDraft($case),
            'canConfirm' => RiskRules::canConfirm($user),
            'canStart' => $canStart,
            'canRecordChange' => RiskRules::canRecordAnyChange($user),
            'changeTypes' => array_values(array_filter(RiskRules::CHANGE_TYPES, fn ($t) => RiskRules::canRecordChange($user, $t))),
            'changes' => $changeRows->take(20)->map(fn ($c) => [
                'id' => $c->id,
                'type' => $c->change_type,
                'note' => $c->note,
                'impacted' => $c->impacted_depts,
                'previous_final_risk' => $c->previous_final_risk,
                'recorded_at' => $c->recorded_at->toDateTimeString(),
                'by' => $c->recorded_by === null ? null : User::query()->whereKey($c->recorded_by)->value('name'),
            ])->values()->all(),
            'toolings' => array_map(fn ($t) => [
                'id' => $t['id'],
                'label' => trim(($t['npd_no'] ?? '').' · '.($t['product_name'] ?? ''), ' ·'),
                'status' => $t['status'] ?? '',
                'need_invest' => strtoupper(trim((string) ($t['need_invest'] ?? ''))),
            ], $toolings),
            'tooling_derived' => $toolings !== [],
            'tooling_outcome' => $toolingOutcome,
            'available_toolings' => RiskRules::canFill($user, 'pie') ? ($extras['availableToolings'] ?? []) : [],
            'canCreateTooling' => Gate::forUser($user)->allows('create', Tooling::class),
        ];
    }

    /**
     * Stakeholder PDF of the whole Journey in id / en / ko (`?locale=`; default
     * is the viewer's own language). No personal names or free-text notes.
     */
    public function pdf(Request $request, int $case, CaseJourney $journey, CaseTimeline $timeline, PdfService $pdf): HttpResponse
    {
        $case = ValidationCase::query()->whereNull('deleted_at')->findOrFail($case);
        Gate::authorize('view', $case);

        $locale = $request->query('locale');
        if (Locales::isSupported($locale)) {
            app()->setLocale($locale);
        }

        $built = $journey->build($case, $request->user());
        $ipc = app(IpcBatchLookup::class)->forCase($case);
        $mixings = $journey->mixings($case);
        $assessment = $journey->extras($case)['assessment'];

        $attempts = array_map(fn (array $a) => Arr::only($a, ['attempt_no', 'id', 'trial_code', 'status', 'validation_date', 'result', 'line_config', 'lead_time_days']), $built['attempts']);

        return $pdf->fromView('pdf.journey', [
            'title' => __('exports.journey.title'),
            'formNumber' => '',
            'case' => $built['case'],
            'summary' => $built['summary'],
            'attempts' => $attempts,
            'risk' => $assessment['risk_level'] ?? null,
            'cohort' => __('readiness.cohort.'.CaseCohort::forCase($case)),
            'timeline' => $timeline->build($case, $built['attempts'], $mixings, $ipc, $request->user()),
            'ipc' => $ipc,
        ], 'journey-'.preg_replace('/[^A-Za-z0-9._-]+/', '_', $case->case_no).'.pdf');
    }

    /**
     * RNI records the client decision (OK / NOT OK / clear) for one trial.
     * The Tahap 1 form still posts `approved` (true = OK, false = clear).
     */
    public function clientApproval(Request $request, int $case, int $trial, SaveClientDecision $action): RedirectResponse
    {
        $case = ValidationCase::query()->whereNull('deleted_at')->findOrFail($case);
        Gate::authorize('recordClientApproval', $case);

        // The trial must really belong to this Case.
        abort_unless(
            ValidationCaseLink::query()->where('case_id', $case->id)->where('kind', 'trial')->where('ref_key', (string) $trial)->exists(),
            404,
        );

        $trialModel = Trial::query()->whereNull('deleted_at')->findOrFail($trial);

        $data = $request->validate([
            'decision' => ['nullable', Rule::in(['OK', 'NOT OK', 'clear'])],
            'approved' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $decision = $data['decision'] ?? (isset($data['approved']) ? ($data['approved'] ? 'OK' : 'clear') : null);
        abort_if($decision === null, 422);
        $decision = $decision === 'clear' ? null : $decision;

        $user = $request->user();
        $action($trialModel, $decision, $data['note'] ?? null, $user);

        ActivityLog::create([
            'user_id' => $user->id,
            'user_name' => $user->name,
            'user_role' => $user->role,
            'action' => 'UPDATE',
            'module' => 'VALIDATION_CASE',
            'record_id' => (string) $case->id,
            'record_label' => $case->case_no,
            'old_data' => null,
            'new_data' => json_encode(['trial' => $trialModel->trial_code, 'client_decision' => $decision, 'note' => $data['note'] ?? null]),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('journey.toast.client_approval_saved')]);

        return back();
    }
}
