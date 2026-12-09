<?php

namespace App\Http\Controllers;

use App\Actions\Trials\CheckTrialCompleteness;
use App\Actions\Trials\RecordReportPrint;
use App\Actions\Validation\SaveTrialMeta;
use App\Models\LineConfigurationLane;
use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\Trial;
use App\Models\TrialAdditionalAttachment;
use App\Models\TrialAttachmentFile;
use App\Models\TrialLineConfigurationReport;
use App\Models\TrialResult;
use App\Models\TrialReview;
use App\Models\TrialWeighing;
use App\Models\User;
use App\Models\ValidationParameter;
use App\Services\Ai\TrialSummaryBuilder;
use App\Services\Pdf\ExportFormat;
use App\Services\Pdf\PdfService;
use App\Services\Validation\CaseToolingCodes;
use App\Services\Validation\TrialTimeline;
use App\Support\BomText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Port of legacy's per-trial Report Summary page (app/views/report.php,
 * public/index.php:740-793) and its print-log endpoint
 * (public/index.php:330-337) — the rich read/print view only. The
 * Submit-for-Review form that also lives on legacy's report.php was already
 * carved out into its own wizard Step 6 (see App\Http\Controllers\TrialReviewController),
 * so this controller doesn't duplicate it — show() only surfaces a
 * completeness note plus a link to that page when applicable.
 *
 * Also doubles as the single "detail" page an approver/reviewer lands on from
 * the Approval Queue / Review Queue (see ApprovalController::index() /
 * ReviewController::index()) — canApprove/pendingReviews below let this same
 * page carry the actual decision/review action inline, so acting on a trial
 * never requires bouncing back out to the list.
 */
class TrialReportController extends Controller
{
    public function show(Request $request, int $trial): Response
    {
        $trial = Trial::whereNull('deleted_at')->with(['product', 'approver'])->findOrFail($trial);

        Gate::authorize('view', $trial);

        $user = $request->user();

        $canApprove = $trial->progress_status === 'Ready for Approval' && Gate::allows('approve', $trial);

        $pendingReviews = collect();
        if ($trial->progress_status === 'In Review' && $user->isReviewer()) {
            $pendingReviews = TrialReview::query()
                ->where('trial_id', $trial->id)
                ->where('review_round', $trial->currentReviewRound())
                ->where('status', 'Pending')
                ->visibleToReviewer($user)
                ->get(['id', 'department']);
        }

        $editableReviews = collect();
        if ($trial->final_decision === null
            && in_array($trial->progress_status, ['In Review', 'Ready for Approval'], true)
            && $user->isReviewer()
        ) {
            $editableReviews = TrialReview::query()
                ->where('trial_id', $trial->id)
                ->where('review_round', $trial->currentReviewRound())
                ->where('status', 'Reviewed')
                ->where('edit_count', '<', TrialReview::MAX_EDITS)
                ->visibleToReviewer($user)
                ->get(['id', 'department', 'comment', 'edit_count']);
        }

        $core = $this->reportCore($trial);

        // Built via a plain foreach rather than ->groupBy()->map() — nested
        // Eloquent Collection generics there trip a known PHPStan/Larastan
        // false positive (TValue on Collection is not covariant), not a real
        // type error.
        $attachments = collect();
        foreach (TrialAttachmentFile::query()
            ->where('trial_id', $trial->id)
            ->whereNull('deleted_at')
            ->orderBy('category')
            ->orderBy('id')
            ->get()
            ->groupBy('category') as $category => $files) {
            $attachments[$category] = $files->map(fn (TrialAttachmentFile $file) => [
                'id' => $file->id,
                'file_name' => $file->file_name,
                'caption' => $file->caption,
                'url' => route('trials.attachments.show', [$trial->id, $file->id]),
            ])->values();
        }

        $reviewByDept = $trial->reviewStatusByDepartment();

        $lineConfigurationReport = TrialLineConfigurationReport::where('trial_id', $trial->id)
            ->where('is_locked', false)
            ->first();
        $lineConfigurationReportVersions = TrialLineConfigurationReport::where('trial_id', $trial->id)
            ->where('is_locked', true)
            ->orderByDesc('version')
            ->get(['id', 'version', 'locked_at', 'return_prod', 'return_reason']);
        // Who may sign each stage — shown on the stage tiles ("Menunggu A, B")
        // since nobody is picked on the form any more.
        $lineConfigurationSigners = [
            'checked_prod' => $this->signerNames('checked_prod'),
            'approved_pie' => $this->signerNames('approved_pie'),
        ];

        // Once Returned, the maker needs to actually see why when they
        // reopen the (now-unlocked) form — look at the version immediately
        // before this one, which is exactly the row Return locked.
        $lineConfigurationReturnNote = null;
        if ($lineConfigurationReport && $lineConfigurationReport->version > 1) {
            $previousVersion = TrialLineConfigurationReport::where('trial_id', $trial->id)
                ->where('version', $lineConfigurationReport->version - 1)
                ->where('is_locked', true)
                ->where('return_prod', true)
                ->first();

            if ($previousVersion) {
                $lineConfigurationReturnNote = [
                    'reason' => $previousVersion->return_reason,
                    'by' => $previousVersion->return_prod_by,
                    'at' => $previousVersion->return_prod_at?->toDateTimeString(),
                ];
            }
        }

        $approvalBlockedNote = null;
        if ($trial->progress_status === 'Ready for Approval' && ! $canApprove && $user->canApproveTrials()) {
            $approvalBlockedNote = __('report.notes.approval_blocked', [
                'name' => $trial->pending_with ?: __('report.notes.other_approver'),
            ]);
        }

        $reviewCompletedNote = null;
        if ($trial->progress_status === 'In Review' && $user->isReviewer() && $pendingReviews->isEmpty()) {
            $myDepartments = $user->reviewDepartmentsForUser();
            foreach ($reviewByDept as $dept => $entry) {
                if ($entry['status'] === 'Reviewed' && in_array(User::normalizeReviewDepartment($dept), $myDepartments, true)) {
                    $reviewCompletedNote = __('report.notes.review_completed');
                    break;
                }
            }
        }

        $canEditLine = Gate::allows('manage-line-configuration-report')
            && (
                $user->isAdmin()
                || (
                    (! $lineConfigurationReport || ! $lineConfigurationReport->blocksEditFor($user))
                    && (! $lineConfigurationReport || ! $lineConfigurationReport->isSubmittedForApproval())
                )
            );
        $canUpload = Gate::allows('uploadAdditionalAttachment', $trial);
        $canEdit = Gate::allows('update', $trial);
        $canApprovePie = $lineConfigurationReport ? Gate::allows('approvePie', $lineConfigurationReport) : false;
        $canCheckProd = $lineConfigurationReport ? Gate::allows('checkProd', $lineConfigurationReport) : false;
        $canReturn = $lineConfigurationReport ? Gate::allows('returnReport', $lineConfigurationReport) : false;

        // "View only" mode: the All Trials page links here with
        // ?from=overview. Everyone who lands from there only looks — every
        // action block is switched off — and a user who does have something
        // to act on is pointed to the menu where that work is done. This is a
        // UI mode only; the POST endpoints keep enforcing their own policies.
        $readOnlyMode = $request->query('from') === 'overview';

        // Banner at the very top telling the user what this trial needs from
        // them (computed before view-only mode switches the actions off).
        // Review wins over approval only because a user holding both would
        // see the review block first on the page.
        $actionNeeded = null;
        if ($pendingReviews->isNotEmpty()) {
            $actionNeeded = 'review';
        } elseif ($canApprove) {
            $actionNeeded = 'approve';
        }
        $hasActions = $canEdit || $canApprove || $pendingReviews->isNotEmpty() || $editableReviews->isNotEmpty()
            || $canUpload || $canEditLine || $canApprovePie || $canCheckProd || $canReturn;
        if ($readOnlyMode) {
            $canEdit = $canApprove = $canUpload = $canEditLine = $canApprovePie = $canCheckProd = $canReturn = false;
            $pendingReviews = collect();
            $editableReviews = collect();
            $approvalBlockedNote = null;
            $reviewCompletedNote = null;
        }
        // Jump straight to this very trial (not to a list): the editable
        // form for Draft / Need Revision, the same report page without the
        // view-only flag (so the review / approval blocks show) otherwise.
        $actionHref = match ($trial->progress_status) {
            'Draft', 'Need Revision' => route('trials.edit', $trial->id),
            default => route('trials.report.show', $trial->id),
        };

        // Approver / reviewer digest: the rule-based points always show; the AI button only wraps them.
        $aiSummary = TrialSummaryBuilder::audience($user)
            ? ['points' => (new TrialSummaryBuilder)->build($trial), 'aiEnabled' => (bool) config('ai.insights.enabled')]
            : null;

        return Inertia::render('trials/report', [
            'aiSummary' => $aiSummary,
            'readOnlyMode' => $readOnlyMode,
            'actionHref' => $readOnlyMode && $hasActions ? $actionHref : null,
            'actionNeeded' => $readOnlyMode ? null : $actionNeeded,
            'trial' => $trial,
            'projectLinks' => $this->projectLinksFor($trial),
            'additionalAttachments' => $this->additionalAttachmentsFor($trial),
            'canUploadAdditionalAttachment' => $canUpload,
            'additionalAttachmentLimit' => TrialAdditionalAttachment::MAX_PER_TRIAL,
            'results' => $core['results'],
            'bomItems' => $core['bomItems'],
            'timeline' => $core['timeline'],
            'weighingSections' => $core['weighingSections'],
            'attachments' => $attachments,
            'reviews' => $core['reviews'],
            'approvedByName' => $core['approvedByName'],
            'rejectedByName' => $core['rejectedByName'],
            'completeness' => (new CheckTrialCompleteness)($trial),
            'canEdit' => $canEdit,
            'canApprove' => $canApprove,
            'pendingReviews' => $pendingReviews->map(fn (TrialReview $r) => [
                'id' => $r->id,
                'department' => $r->department,
            ])->values(),
            'editableReviews' => $editableReviews->map(fn (TrialReview $r) => [
                'id' => $r->id,
                'department' => $r->department,
                'comment' => $r->comment,
                'editsRemaining' => TrialReview::MAX_EDITS - $r->edit_count,
            ])->values(),
            'approvalBlockedNote' => $approvalBlockedNote,
            'reviewCompletedNote' => $reviewCompletedNote,
            'toolingCodes' => CaseToolingCodes::forTrial($trial->id),
            'lineConfigurationReport' => $lineConfigurationReport,
            // Combines the general PROD-reviewer/Admin gate with two further
            // narrowings: (1) once a report already has a recorded drafter
            // (updated_by_user_id — whoever actually filled it in), only
            // that drafter may keep editing it, not just any PROD-team
            // member — being on the PROD team only grants the right to
            // start/claim a report nobody has drafted yet; (2) the
            // maker-checker lock — once submitted, even the drafter must
            // wait for a Return. Admin bypasses both.
            'canEditLineConfigurationReport' => $canEditLine,
            'lineConfigurationReportLocked' => $lineConfigurationReport?->isSubmittedForApproval() ?? false,
            'lineConfigurationReturnNote' => $lineConfigurationReturnNote,
            'lineConfigurationReportVersions' => $lineConfigurationReportVersions->map(fn (TrialLineConfigurationReport $v) => [
                'id' => $v->id,
                'version' => $v->version,
                'locked_at' => $v->locked_at?->toDateTimeString(),
                'return_prod' => $v->return_prod,
                'return_reason' => $v->return_reason,
            ])->values(),
            'lineConfigurationSigners' => $lineConfigurationSigners,
            'lineConfigurationLanes' => LineConfigurationLane::labels(),
            'canApprovePieLineConfigurationReport' => $canApprovePie,
            'canCheckProdLineConfigurationReport' => $canCheckProd,
            'canReturnLineConfigurationReport' => $canReturn,
        ]);
    }

    public function logPrint(Request $request, int $trial, RecordReportPrint $action): JsonResponse
    {
        $trial = Trial::whereNull('deleted_at')->findOrFail($trial);

        Gate::authorize('view', $trial);

        $action($trial, $request->user());

        return response()->json(['ok' => true]);
    }

    /**
     * Server-rendered PDF (spatie/browsershot) of the same report page
     * show() renders — see ../../../CLAUDE.md "Print/PDF report approach".
     * Downloading the PDF is treated as "printing" the report, same as
     * legacy's window.print() flow: it fires the same report_printed audit
     * write logPrint() does, so no separate fetch-then-print call is needed
     * from the frontend anymore.
     *
     * The trial data itself is always included; `?attachments=1` adds the
     * photo evidence + additional attachments, and `?line_configuration=1`
     * appends the trial's Line Configuration Report — only its latest
     * version, never the locked historical ones (those stay downloadable
     * individually via TrialLineConfigurationReportController::downloadVersion()).
     */
    public function pdf(Request $request, int $trial, RecordReportPrint $action, PdfService $pdf): HttpResponse
    {
        $trial = Trial::whereNull('deleted_at')->with(['product', 'approver'])->findOrFail($trial);

        Gate::authorize('view', $trial);

        $includeAttachments = $request->boolean('attachments');
        $includeLineConfiguration = $request->boolean('line_configuration');

        $action($trial, $request->user());

        $core = $this->reportCore($trial);

        // See the matching comment in show() above: built via foreach to
        // avoid a PHPStan/Larastan false positive on nested Collection
        // generics from ->groupBy()->map().
        $attachments = collect();
        $additionalAttachments = collect();
        if ($includeAttachments) {
            foreach (TrialAttachmentFile::query()
                ->where('trial_id', $trial->id)
                ->whereNull('deleted_at')
                ->orderBy('category')
                ->orderBy('id')
                ->get()
                ->groupBy('category') as $category => $files) {
                $attachments[$category] = $files->map(fn (TrialAttachmentFile $file) => [
                    'file_name' => $file->file_name,
                    'caption' => $file->caption,
                    'src' => $this->attachmentDataUri($file),
                ])->values();
            }

            $additionalAttachments = TrialAdditionalAttachment::query()
                ->where('trial_id', $trial->id)
                ->orderBy('created_at')
                ->orderBy('id')
                ->get()
                ->map(fn (TrialAdditionalAttachment $a) => [
                    'original_name' => $a->original_name,
                    'description' => $a->description,
                    'uploaded_by_name' => $a->uploaded_by_name,
                    'created_at' => $a->created_at?->toDateTimeString(),
                    'is_pdf' => $a->isPdf(),
                    // PDFs can't be embedded as an image — they're listed by
                    // name only and stay downloadable from the report page.
                    'src' => $a->isPdf() ? '' : $this->additionalAttachmentDataUri($a),
                ]);
        }

        $lineConfigurationReport = $includeLineConfiguration
            ? TrialLineConfigurationReport::where('trial_id', $trial->id)->orderByDesc('version')->first()
            : null;

        // A return locks the rejected version and starts a fresh one with the
        // sign-off reset, so the reasons only survive on the locked versions —
        // list them in full so the report carries the whole revision history.
        $lineConfigurationReturns = $includeLineConfiguration
            ? TrialLineConfigurationReport::where('trial_id', $trial->id)
                ->where('is_locked', true)
                ->whereNotNull('return_reason')
                ->orderBy('version')
                ->get(['version', 'return_reason', 'return_prod_by', 'return_prod_at'])
            : collect();

        return $pdf->fromView('pdf.trial-report', [
            'lineConfigurationReturns' => $lineConfigurationReturns,
            'title' => __('report.page_title', ['code' => $trial->trial_code]),
            'trial' => $trial,
            'results' => $core['results'],
            'bomItems' => $core['bomItems'],
            'timeline' => $core['timeline'],
            'weighingSections' => $core['weighingSections'],
            'includeAttachments' => $includeAttachments,
            'attachments' => $attachments,
            'additionalAttachments' => $additionalAttachments,
            'includeLineConfiguration' => $includeLineConfiguration,
            'lineConfigurationReport' => $lineConfigurationReport,
            'reviews' => $core['reviews'],
            'approvedByName' => $core['approvedByName'],
            'rejectedByName' => $core['rejectedByName'],
        ], "Report-{$trial->trial_code}.pdf");
    }

    /**
     * Server-side Excel export (PhpSpreadsheet) of the same report data
     * show()/pdf() render — one sheet each for the header info, validation
     * parameters, weighing stats, department reviews, and the final
     * Manager QAC decision. Counts as "printing" the same way the PDF
     * download does, so it fires the same report_printed audit write.
     */
    public function excel(Request $request, int $trial, RecordReportPrint $action): StreamedResponse
    {
        $trial = Trial::whereNull('deleted_at')->with(['product', 'approver'])->findOrFail($trial);

        Gate::authorize('view', $trial);

        $action($trial, $request->user());

        $core = $this->reportCore($trial);
        $spreadsheet = $this->buildExcel($trial, $core);
        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, "Report-{$trial->trial_code}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * @param  array<string, mixed>  $core
     */
    private function buildExcel(Trial $trial, array $core): Spreadsheet
    {
        $displayDecision = in_array($trial->progress_status, ['Approved', 'Rejected'], true)
            ? ($trial->final_decision ?? $trial->progress_status)
            : $trial->progress_status;

        $spreadsheet = new Spreadsheet;

        // Labels follow the current UI language (reusing the Report page's
        // report.* keys); stored values (statuses, decisions, departments,
        // DB data) are written as-is.
        $this->writeKeyValueSheet($spreadsheet->getActiveSheet(), $this->sheetTitle('info'), $this->label('exports.excel.info_title'), [
            [$this->label('report.info.trial_id'), $trial->trial_code],
            [$this->label('report.info.product_name'), $trial->product_name],
            [$this->label('report.info.fg_code'), $trial->finish_good_code],
            [$this->label('report.info.validation_category'), $trial->validation_category],
            [$this->label('report.info.validation_scope'), implode(', ', $trial->validation_scope ?? [])],
            [$this->label('report.info.product_type'), $trial->product_type],
            [$this->label('report.info.validation_date'), $trial->validation_date ? ExportFormat::date($trial->validation_date) : null],
            [$this->label('report.info.risk_level'), $trial->risk_level],
            [$this->label('report.info.machine_used'), implode(', ', $trial->machine_used ?? [])],
            [$this->label('report.info.recommendation_line'), $trial->recommendation_line],
            [$this->label('report.header.batch_number'), $trial->batch_number],
            [$this->label('report.header.bulk_code'), $trial->bulk_code],
            [$this->label('report.header.estimate_qty'), $trial->estimate_qty],
            [$this->label('report.header.support_team'), $trial->support_team],
            [$this->label('report.header.initiated_person_team'), $trial->initiated_person_team],
            [$this->label('report.header.reason'), $trial->reason],
            [$this->label('report.header.bom'), $trial->bom],
            [$this->label('report.info.created_by'), $trial->created_by],
            [$this->label('report.header.status'), $trial->progress_status],
            [$this->label('report.header.pending_with'), $trial->pending_with],
            [$this->label('report.header.selected_approver'), $trial->approver ? ($trial->approver->name ?: $trial->approver->email) : null],
            [$this->label('report.header.revision_no'), $trial->revision_no],
            [$this->label('report.info.approval_status'), $displayDecision],
        ]);

        $tl = $core['timeline'];
        $this->writeKeyValueSheet($spreadsheet->createSheet(), $this->sheetTitle('timeline'), $this->label('report.timeline.title'), [
            [$this->label('report.timeline.sales_date'), $tl['sales_date']],
            [$this->label('report.timeline.trial_request_date'), $tl['trial_request_date'] ? ExportFormat::date($tl['trial_request_date']) : null],
            [$this->label('report.timeline.actual_pm_date'), $tl['actual_pm_date'] ? ExportFormat::date($tl['actual_pm_date']) : null],
            [$this->label('report.timeline.actual_bulk_date'), $tl['actual_bulk_na'] ? $this->label('report.timeline.na') : ($tl['actual_bulk_date'] ? ExportFormat::date($tl['actual_bulk_date']) : null)],
            [$this->label('report.timeline.actual_trial_date'), collect($tl['runs'])->map(fn (array $r) => $this->label('report.timeline.run', ['n' => $r['seq']]).': '.($r['trial_date'] ? ExportFormat::date($r['trial_date']) : '-'))->implode('; ')],
            [$this->label('report.timeline.trial_category'), $tl['trial_category']],
            [$this->label('report.timeline.result'), $tl['result']],
            [$this->label('report.timeline.plan_remarks'), collect([$tl['plan_week'] ? $this->label('report.timeline.plan_week', ['date' => ExportFormat::date($tl['plan_week'])]) : null, $tl['remarks']])->filter()->implode(' · ')],
        ]);

        $this->writeTableSheet($spreadsheet->createSheet(), $this->sheetTitle('bom'), [
            $this->label('report.bom.code'),
            $this->label('report.bom.kind'),
            $this->label('report.bom.name'),
            $this->label('report.bom.component'),
        ], array_values(array_map(fn (array $item) => [
            $item['code'],
            $this->label('report.bom.kind_'.$item['kind']),
            $item['name'],
            $item['component'],
        ], $core['bomItems'])));

        $this->writeTableSheet($spreadsheet->createSheet(), $this->sheetTitle('validation'), [
            $this->label('report.validation.parameter'),
            $this->label('report.validation.specification'),
            $this->label('report.validation.decision'),
            $this->label('report.validation.result'),
            $this->label('report.validation.remark'),
        ], $core['results']->map(fn (array $r) => [
            $r['parameter_name'], $r['specification'], $r['decision'], $r['result_value'], $r['remark'],
        ])->all());

        $this->writeTableSheet($spreadsheet->createSheet(), $this->sheetTitle('weighing'), [
            $this->label('exports.excel.section'),
            $this->label('report.weighing.total_sample'),
            $this->label('report.weighing.average'),
            $this->label('report.weighing.minimum'),
            $this->label('report.weighing.maximum'),
        ], $core['weighingSections']->map(fn (array $section) => [
            $section['section'],
            $section['stats']['count'],
            $section['stats']['avg'] !== null ? round($section['stats']['avg'], 2) : null,
            $section['stats']['min'],
            $section['stats']['max'],
        ])->all());

        $assigned = $this->label('report.review.assigned');

        $this->writeTableSheet($spreadsheet->createSheet(), $this->sheetTitle('review'), [
            $this->label('report.review.round'),
            $this->label('report.review.department'),
            $this->label('report.review.status'),
            $this->label('exports.excel.reviewer'),
            $this->label('report.review.reviewed_at'),
            $this->label('report.review.comment'),
        ], $core['reviews']->map(fn (array $r) => [
            $r['review_round'], $r['department'], $r['status'], $r['reviewer_name'] ?? ($r['assigned_to'] ? $r['assigned_to'].' '.$assigned : null), $r['reviewed_at'] ? ExportFormat::dateTime($r['reviewed_at']) : null, $r['comment'],
        ])->all());

        $managerDecision = $trial->final_decision ?? $trial->progress_status;
        $decisionBy = $managerDecision === 'Approved' ? $core['approvedByName'] : $core['rejectedByName'];
        $decisionAt = $managerDecision === 'Approved' ? $trial->approved_at : $trial->rejected_at;

        $this->writeKeyValueSheet($spreadsheet->createSheet(), $this->sheetTitle('decision'), $this->label('report.decision.title'), [
            [$this->label('report.decision.decision'), $managerDecision],
            [$this->label('report.decision.status'), $trial->progress_status],
            [$this->label('report.decision.decision_by'), $decisionBy],
            [$this->label('report.decision.decision_at'), $decisionAt ? ExportFormat::dateTime($decisionAt) : null],
            [$this->label('report.decision.comment'), $trial->approval_comment],
        ]);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /**
     * @param  list<array{0: string, 1: mixed}>  $rows
     */
    private function writeKeyValueSheet(Worksheet $sheet, string $sheetTitle, string $heading, array $rows): void
    {
        $sheet->setTitle($sheetTitle);

        $sheet->setCellValue('A1', $heading);
        $sheet->mergeCells('A1:B1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        $rowIndex = 3;
        foreach ($rows as [$label, $value]) {
            $sheet->setCellValue("A{$rowIndex}", $label);
            $sheet->setCellValue("B{$rowIndex}", $this->cellValue($value));
            $sheet->getStyle("A{$rowIndex}")->getFont()->setBold(true);
            $rowIndex++;
        }

        $sheet->getColumnDimension('A')->setWidth(28);
        $sheet->getColumnDimension('B')->setWidth(50);
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<mixed>>  $rows
     */
    private function writeTableSheet(Worksheet $sheet, string $sheetTitle, array $headers, array $rows): void
    {
        $sheet->setTitle($sheetTitle);

        $lastColumn = Coordinate::stringFromColumnIndex(count($headers));
        foreach ($headers as $i => $header) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($i + 1).'1', $header);
        }
        $headerRange = "A1:{$lastColumn}1";
        $sheet->getStyle($headerRange)->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $sheet->getStyle($headerRange)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('EA1D22');

        $rowIndex = 2;
        foreach ($rows as $row) {
            foreach ($row as $i => $value) {
                $sheet->setCellValue(Coordinate::stringFromColumnIndex($i + 1).$rowIndex, $this->cellValue($value));
            }
            $rowIndex++;
        }

        if ($rows === []) {
            $sheet->setCellValue('A2', $this->label('exports.excel.no_data'));
        }

        foreach (range(1, count($headers)) as $i) {
            $sheet->getColumnDimensionByColumn($i)->setAutoSize(true);
        }
        $sheet->freezePane('A2');
    }

    private function label(string $key, array $replace = []): string
    {
        $line = __($key, $replace);

        return is_string($line) ? $line : $key;
    }

    /**
     * Translated worksheet name, kept within Excel's rules (max 31 chars,
     * none of []:*?/\).
     */
    private function sheetTitle(string $sheet): string
    {
        $title = str_replace(['[', ']', ':', '*', '?', '/', '\\'], ' ', $this->label('exports.excel.sheets.'.$sheet));

        return mb_substr(trim($title), 0, 31);
    }

    private function cellValue(mixed $value): string|int|float
    {
        if ($value === null || $value === '') {
            return '-';
        }

        if (is_string($value) || is_int($value) || is_float($value)) {
            return $value;
        }

        return (string) $value;
    }

    /**
     * @return array<string, mixed>
     */
    private function reportCore(Trial $trial): array
    {
        $trial->setAttribute('recommendation_line', app(SaveTrialMeta::class)->recommendationLine($trial));

        // Scoped to the trial's current product_type so a trials_results row
        // left over from before product_type was changed (rows are never
        // deleted on change) doesn't surface as a validation result for a
        // product it no longer belongs to.
        $currentParameterIds = ValidationParameter::query()
            ->where('product_type', $trial->product_type)
            ->pluck('id');

        $results = TrialResult::query()
            ->where('trial_id', $trial->id)
            ->whereIn('parameter_id', $currentParameterIds)
            ->with('parameter')
            ->get()
            ->sortBy(fn (TrialResult $r) => sprintf('%010d-%010d', $r->parameter->sort_order, $r->parameter_id))
            ->values();

        $weighings = TrialWeighing::query()
            ->where('trial_id', $trial->id)
            ->orderBy('item_no')
            ->get()
            ->groupBy('section');

        $weighingSections = collect(['Packaging', 'Filling'])->map(function (string $section) use ($weighings) {
            $items = $weighings->get($section, collect());

            return [
                'section' => $section,
                'stats' => TrialWeighing::statsForSection($items),
            ];
        });

        $reviewByDept = $trial->reviewStatusByDepartment();

        return [
            'results' => $results->map(fn (TrialResult $r) => [
                'parameter_name' => $r->parameter->parameter_name,
                'specification' => $r->parameter->specification,
                'decision' => $r->decision,
                'result_value' => $r->result_value,
                'remark' => $r->remark,
            ])->values(),
            'weighingSections' => $weighingSections,
            'reviews' => collect($reviewByDept)->map(fn (array $entry, string $dept) => [
                'department' => $dept,
                'review_round' => $trial->currentReviewRound(),
                'status' => $entry['status'],
                'reviewer_name' => $entry['review']?->reviewer_name ? User::displayName($entry['review']->reviewer_name) : null,
                // reviewer_name is only stamped once the review is actually
                // submitted; until then show who it's assigned to.
                'assigned_to' => $entry['review']?->reviewer ? trim((string) ($entry['review']->reviewer->name ?: $entry['review']->reviewer->email)) : null,
                'reviewed_at' => $entry['review']?->reviewed_at?->toDateTimeString(),
                'comment' => $entry['review']?->comment,
            ])->values(),
            // Piloting feedback #4: the iERP BOM paste read into Bulk / PM rows (text itself unchanged).
            'bomItems' => BomText::parse($trial->bom)['items'],
            // Piloting #15: Timeline block (dates, category, result, plan / remarks).
            'timeline' => TrialTimeline::for($trial),
            'approvedByName' => $trial->approved_by ? User::displayName($trial->approved_by) : null,
            'rejectedByName' => $trial->rejected_by ? User::displayName($trial->rejected_by) : null,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function additionalAttachmentsFor(Trial $trial): array
    {
        return TrialAdditionalAttachment::query()
            ->where('trial_id', $trial->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (TrialAdditionalAttachment $a) => [
                'id' => $a->id,
                'original_name' => $a->original_name,
                'mime_type' => $a->mime_type,
                'is_pdf' => $a->isPdf(),
                'size_bytes' => $a->size_bytes,
                'description' => $a->description,
                'uploaded_by_name' => $a->uploaded_by_name,
                'uploader_role' => $a->uploader_role,
                'created_at' => $a->created_at?->toDateTimeString(),
                'url' => route('trials.additional-attachments.show', [$trial->id, $a->id]),
                'can_delete' => Gate::allows('deleteAdditionalAttachment', [$trial, $a]),
            ])
            ->values()
            ->all();
    }

    /**
     * Browsershot renders a standalone HTML string with no HTTP context, so
     * a relative/authenticated route URL (what show()'s attachments use)
     * would never load — embed the file directly as a data: URI instead.
     */
    private function attachmentDataUri(TrialAttachmentFile $file): string
    {
        $disk = Storage::disk('legacy_uploads');
        $path = $file->trial_id.'/'.$file->file_name;

        if (! $disk->exists($path)) {
            return '';
        }

        $mime = $disk->mimeType($path) ?: 'application/octet-stream';

        return 'data:'.$mime.';base64,'.base64_encode($disk->get($path));
    }

    private function additionalAttachmentDataUri(TrialAdditionalAttachment $file): string
    {
        $disk = Storage::disk('local');

        if (! $disk->exists($file->storagePath())) {
            return '';
        }

        return 'data:'.$file->mime_type.';base64,'.base64_encode((string) $disk->get($file->storagePath()));
    }

    /**
     * Names of the active users who may sign a Line Configuration Report
     * stage (see LineConfigurationLane::userMaySign()).
     *
     * @return array<int, string>
     */
    private function signerNames(string $stageKey): array
    {
        return LineConfigurationLane::signersQuery($stageKey)
            ->orderBy('name')
            ->get(['name', 'email'])
            ->map(fn (User $u) => trim((string) ($u->name ?: $u->email)))
            ->values()
            ->all();
    }

    /**
     * Projects module Fase 4: the project stage(s) this trial is linked to,
     * shown as a back-link on the Report Summary. Empty when the pm_* tables
     * don't exist yet.
     *
     * @return list<array{project_id: int, project_name: string, project_code: string, stage_name: string}>
     */
    private function projectLinksFor(Trial $trial): array
    {
        // Project pages are PIE/Admin only; hide the back-link from everybody else.
        if (! Gate::allows('viewAny', Project::class)) {
            return [];
        }

        try {
            $stages = ProjectStage::query()->where('trial_id', $trial->id)->get();
        } catch (\Throwable) {
            return [];
        }

        $projects = Project::query()->whereNull('deleted_at')->whereIn('id', $stages->pluck('project_id'))->get()->keyBy('id');

        return array_values($stages
            ->filter(fn (ProjectStage $s) => $projects->has($s->project_id))
            ->map(fn (ProjectStage $s) => [
                'project_id' => (int) $s->project_id,
                'project_name' => (string) $projects->get($s->project_id)?->name,
                'project_code' => (string) $projects->get($s->project_id)?->code,
                'stage_name' => $s->name,
            ])
            ->all());
    }
}
