<?php

namespace App\Http\Controllers;

use App\Actions\Approvals\RequestApprovalRevision;
use App\Actions\Approvals\SaveApproval;
use App\Http\Controllers\Concerns\BuildsIpcReportPayloads;
use App\Http\Requests\SaveApprovalRequest;
use App\Models\IpcApproval;
use App\Models\IpcBatch;
use App\Models\IpcReportDocument;
use App\Services\ImRules\ImRulesPanel;
use App\Services\Insights\BatchSummaryAnalyzer;
use App\Services\Insights\BatchSummaryBuilder;
use App\Services\Pdf\PdfService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Ports legacy's gallery_TEST -> {StartReport_Approval, FIllingPackingReport_Approval,
 * FinishedReport_Approval} -> gallery_TEST flow. Originally a single long page rendering all
 * three report sections at once (see git history) — split 2026-09-04 into an overview
 * (edit()) plus one detail route per stage, per direct user feedback that seeing all three
 * forms exposed simultaneously was overwhelming/confusing. Each detail route also has a
 * Browsershot-rendered print-preview twin (print()) styled to closely match the legacy
 * Excel-style report screenshots the user shared, mirroring the pattern already established in
 * ../../../new_trial_validation_app/app/Services/Pdf.
 */
class ApprovalController extends Controller
{
    use BuildsIpcReportPayloads;

    public function edit(IpcBatch $batch, BatchSummaryBuilder $summary): Response
    {
        $this->guardFinished($batch);

        $batch->load(['masterProduct', 'masterLine', 'startupCheck', 'fillingCheck', 'packingCheck', 'finishedCheck', 'approvals.approver', 'approvals.l2Approver']);

        return Inertia::render('approval/index', [
            'batch' => $batch,
            'stages' => $this->stagesSummary($batch),
            // Rule-based digest for the approver (always shown) + the optional AI paragraph (button).
            'summary' => $summary->build($batch),
            'aiSummaryEnabled' => (bool) config('vision.batch_summary.enabled'),
            'imRules' => $this->imRulesFor($batch, null),
        ]);
    }

    /** "Tulis ringkasan AI": advisory paragraph over the rule-based digest, via the Vision Service's Ollama route. */
    public function summary(IpcBatch $batch, BatchSummaryAnalyzer $analyzer): JsonResponse
    {
        abort_unless(config('vision.batch_summary.enabled'), 404);
        $this->guardFinished($batch);

        // The Ollama server is serial, so a long summary must not be stacked by double clicks.
        $lock = Cache::lock('ipc-batch-summary-ai', 200);
        if (! $lock->get()) {
            return response()->json(['ok' => false, 'error' => 'Ringkasan sebelumnya masih berjalan, tunggu sebentar.'], 429);
        }

        try {
            return response()->json($analyzer->analyze($batch));
        } finally {
            $lock->release();
        }
    }

    public function startup(IpcBatch $batch): Response
    {
        $this->guardFinished($batch);

        $batch->load([
            'masterProduct',
            'masterLine',
            'startupCheck.user',
            'startupInspection.items',
            'startupInspection.samples',
            'startupInspection.testResults.testType',
            'approvals.approver', 'approvals.l2Approver',
            'approvals.revisions' => fn ($query) => $query->latest('revision_no'),
            'approvals.revisions.user',
        ]);

        return Inertia::render('approval/startup', [
            'batch' => $batch,
            'stage' => $this->stageInfo($batch, IpcApproval::STAGE_STARTUP),
            'decisions' => IpcApproval::DECISIONS,
            'imRules' => $this->imRulesFor($batch, IpcApproval::STAGE_STARTUP),
            ...$this->startupPayload($batch, $this->photoUrls($batch, ['startup'])),
        ]);
    }

    public function filling(IpcBatch $batch): Response
    {
        return $this->fillingOrPacking($batch, IpcApproval::STAGE_FILLING);
    }

    public function packing(IpcBatch $batch): Response
    {
        return $this->fillingOrPacking($batch, IpcApproval::STAGE_PACKING);
    }

    /** Filling and Packing are separate reports/approvals sharing one page component (`side`). */
    private function fillingOrPacking(IpcBatch $batch, string $side): Response
    {
        $this->guardFinished($batch);
        abort_unless(in_array($side, $batch->activeStages(), true), 404, 'Tahap ini tidak digunakan pada alur batch ini.');

        $batch->load([
            'masterProduct',
            'masterLine',
            'startupCheck',
            ...$this->fillingPackingRelations($side),
            'approvals.approver', 'approvals.l2Approver',
            'approvals.revisions' => fn ($query) => $query->latest('revision_no'),
            'approvals.revisions.user',
        ]);

        return Inertia::render('approval/filling-packing', [
            'batch' => $batch,
            'stage' => $this->stageInfo($batch, $side),
            'decisions' => IpcApproval::DECISIONS,
            'imRules' => $this->imRulesFor($batch, $side),
            ...$this->fillingPackingPayload($batch, $this->photoUrls($batch, ['startup', $side]), $side),
        ]);
    }

    public function finished(IpcBatch $batch): Response
    {
        $this->guardFinished($batch);

        $batch->load([
            'masterProduct',
            'masterLine',
            'finishedCheck.user',
            'finishedCheck.samples',
            'finishedCheck.revisions' => fn ($query) => $query->latest('revision_no'),
            'finishedCheck.revisions.user',
            'finishedCheck.revisions.samples',
            'approvals.approver', 'approvals.l2Approver',
            'approvals.revisions' => fn ($query) => $query->latest('revision_no'),
            'approvals.revisions.user',
        ]);

        return Inertia::render('approval/finished', [
            'batch' => $batch,
            'stage' => $this->stageInfo($batch, IpcApproval::STAGE_FINISHED),
            'decisions' => IpcApproval::DECISIONS,
            ...$this->finishedPayload($batch, $this->photoUrls($batch, ['finished'])),
        ]);
    }

    /** Flow Lengkap: the one combined Fillpack + FG approval (decision applies to all three stages). */
    public function fillpack(IpcBatch $batch): Response
    {
        $this->guardFinished($batch);
        abort_unless(IpcApproval::combinedStagesFor($batch) !== [], 404);

        $batch->load(['masterProduct', 'masterLine', 'approvals.approver', 'approvals.l2Approver']);

        return Inertia::render('approval/fillpack', [
            'batch' => $batch,
            'stage' => [
                'stage' => IpcReportDocument::KEY_FILLING_PACKING_FG,
                'label' => $this->combinedLabel($batch),
                'ready' => IpcApproval::stageReady($batch, IpcReportDocument::KEY_FILLING_PACKING_FG),
                'approval' => $batch->approvals->firstWhere('stage', IpcApproval::STAGE_FINISHED),
            ],
            'decisions' => IpcApproval::DECISIONS,
            'imRules' => $this->imRulesFor($batch, IpcReportDocument::KEY_FILLING_PACKING_FG),
            'reviseOptions' => collect(IpcApproval::combinedStagesFor($batch))
                ->map(fn (string $part) => ['value' => $part, 'label' => IpcApproval::STAGE_LABELS[$part]])
                ->values(),
        ]);
    }

    public function update(
        SaveApprovalRequest $request,
        IpcBatch $batch,
        string $stage,
        SaveApproval $action,
        RequestApprovalRevision $revision,
    ): RedirectResponse {
        $this->guardFinished($batch);
        abort_unless(IpcApproval::stageReady($batch, $stage), 403, 'Tahap ini belum selesai, belum bisa di-approve.');

        if ($request->validated('decision') === IpcApproval::DECISION_REVISION) {
            $revision->handle($batch, $request->user(), $stage, $request->validated('revise_stages'), $request->validated('remarks'), $request->validated('revise_rounds') ?? []);

            return redirect()->route('approvals.index')->with('success', 'Revisi diminta. Laporan dikembalikan ke QC untuk diperbaiki.');
        }

        $level = $request->level();

        if ($stage === IpcReportDocument::KEY_FILLING_PACKING_FG) {
            // One document, one decision for all its parts: all of them or none (a Level 2 refusal
            // on one part must not leave the others already decided).
            DB::transaction(function () use ($action, $batch, $request, $level) {
                foreach (IpcApproval::combinedStagesFor($batch) as $part) {
                    $action->handle($batch, $request->user(), $part, $request->validated(), $level);
                }
            });
        } else {
            $action->handle($batch, $request->user(), $stage, $request->validated(), $level);
        }

        $route = match ($stage) {
            IpcApproval::STAGE_STARTUP => 'approval.startup',
            IpcApproval::STAGE_FILLING => 'approval.filling',
            IpcApproval::STAGE_PACKING => 'approval.packing',
            IpcApproval::STAGE_FINISHED => 'approval.finished',
            IpcReportDocument::KEY_FILLING_PACKING_FG => 'approval.fillpack',
            default => 'approval.edit',
        };

        return redirect()->route($route, $batch)->with('success', 'Keputusan approval tersimpan.');
    }

    /**
     * Server-rendered PDF (spatie/browsershot) of one report section, styled to mirror the
     * legacy Excel-style form the user shared screenshots of.
     */
    public function print(IpcBatch $batch, string $stage, PdfService $pdf): HttpResponse
    {
        $this->guardFinished($batch);

        $batch->load(['masterProduct', 'masterLine']);

        [$view, $data, $filename] = $this->resolveReportPdf($batch, $stage);

        // Finished Good (FR.QAC.193.00 page 2) is a landscape paper form.
        return $pdf->fromView($view, ['batch' => $batch, ...$data], $filename, $stage === IpcApproval::STAGE_FINISHED, $stage === IpcReportDocument::KEY_FILLING_PACKING_FG);
    }

    /**
     * @return array<int, array{stage: string, label: string, ready: bool, approval: ?IpcApproval}>
     */
    private function stagesSummary(IpcBatch $batch): array
    {
        $approvals = $batch->approvals->keyBy('stage');

        // Startup is deliberately hidden from the Approval overview per direct user request
        // (2026-09-23) — its own detail/decision page (`approval.startup`) is left in place and
        // still reachable directly, this only removes its card from this list. Print's own
        // overview (PrintController::stagesSummary(), a separate method) is untouched — the user
        // scoped this to Approval only.
        // Flow Lengkap approves 2 forms: Startup, and Fillpack + FG (one decision that is written
        // to the Filling, Packing and Finished approvals alike - see update()).
        $summaryStages = IpcApproval::combinedStagesFor($batch) !== []
            ? [IpcApproval::STAGE_STARTUP, IpcReportDocument::KEY_FILLING_PACKING_FG]
            : IpcApproval::requiredStagesFor($batch);

        $stages = collect($summaryStages)
            ->map(fn (string $stage) => [
                'stage' => $stage,
                'label' => $stage === IpcReportDocument::KEY_FILLING_PACKING_FG ? $this->combinedLabel($batch) : IpcApproval::STAGE_LABELS[$stage],
                'ready' => IpcApproval::stageReady($batch, $stage),
                'approval' => $stage === IpcReportDocument::KEY_FILLING_PACKING_FG ? $approvals->get(IpcApproval::STAGE_FINISHED) : $approvals->get($stage),
            ]);

        return $stages->values()->all();
    }

    /**
     * @return array{stage: string, label: string, ready: bool, approval: ?IpcApproval}
     */
    private function stageInfo(IpcBatch $batch, string $stage): array
    {
        return [
            'stage' => $stage,
            'label' => IpcApproval::STAGE_LABELS[$stage],
            'ready' => IpcApproval::stageReady($batch, $stage),
            'approval' => $batch->approvals->firstWhere('stage', $stage),
        ];
    }

    /**
     * The "Aturan IM batch ini" card (same as Detail Batch, so Approver L1 can confirm FAIL / REVIEW
     * or decide on a changed IM here). Overview (`$stage` null) always gets it; a stage page only
     * when its report carries the IM box too (Startup and the reports holding Filling).
     *
     * @return array<string, mixed>|null
     */
    private function imRulesFor(IpcBatch $batch, ?string $stage): ?array
    {
        if ($stage !== null && ! ImRulesPanel::pdfShowsBox($batch, $stage)) {
            return null;
        }

        return app(ImRulesPanel::class)->forPage($batch);
    }

    private function combinedLabel(IpcBatch $batch): string
    {
        return $batch->flow_type === IpcBatch::FLOW_PACKING_FG ? 'Packing & FG' : 'Filling, Packing & FG';
    }

    private function guardFinished(IpcBatch $batch): void
    {
        abort_unless($batch->isReadyForApproval(), 403, 'Tahap pemeriksaan untuk batch ini belum selesai — batch belum masuk tahap Approval.');
        abort_if($batch->hasOpenRevision(), 403, 'Laporan sedang direvisi oleh QC — tunggu sampai diselesaikan ulang.');
    }
}
