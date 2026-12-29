<?php

namespace App\Http\Controllers;

use App\Models\Improvement;
use App\Models\Project;
use App\Models\ProjectQuotation;
use App\Models\ProjectStage;
use App\Models\PurchaseOrder;
use App\Policies\ImprovementPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV exports that the legacy Project Tracking app offered: projects, stage
 * plan vs actual, quotations, purchase orders and improvements. Each export
 * applies the same visibility rule as the page it comes from (quotations and
 * POs stay behind the finance gate, improvements are limited to the user's own
 * unless they review them).
 */
class ProjectExportController extends Controller
{
    public function projects(): StreamedResponse
    {
        Gate::authorize('viewAny', Project::class);

        // Everybody may export the list; the amounts are finance data.
        $canFinance = Gate::allows('access-finance');

        $rows = Project::query()->whereNull('deleted_at')->orderBy('end_date')->orderBy('id')->get()
            ->map(fn (Project $p) => [
                $p->code, $p->name, $p->category, $p->effectiveStatus(), $p->priority, $p->pic_name, $p->area,
                $p->start_date?->format('Y-m-d'), $p->end_date?->format('Y-m-d'), $p->progress,
                $p->vendor, $p->po, ...($canFinance ? [$p->budget, $p->actual] : []), $p->description,
            ]);

        return $this->csv('projects', [
            'Code', 'Name', 'Category', 'Status', 'Priority', 'PIC', 'Area', 'Start', 'End', 'Progress %',
            'Vendor', 'PO', ...($canFinance ? ['Budget', 'Actual'] : []), 'Description',
        ], $rows);
    }

    public function stages(): StreamedResponse
    {
        Gate::authorize('viewAny', Project::class);

        $rows = ProjectStage::query()
            ->whereNull('deleted_at')
            ->whereHas('project', fn ($q) => $q->whereNull('deleted_at'))
            ->with('project:id,code,name')
            ->orderBy('project_id')->orderBy('sort_order')->orderBy('id')
            ->get()
            ->map(fn (ProjectStage $s) => [
                $s->project?->code, $s->project?->name, $s->name, $s->stage_type, $s->pic_name,
                $s->plan_start?->format('Y-m-d'), $s->plan_end?->format('Y-m-d'),
                $s->actual_start?->format('Y-m-d'), $s->actual_end?->format('Y-m-d'),
                $s->status, $s->progress, $s->is_parallel ? 'Yes' : 'No', $s->note,
            ]);

        return $this->csv('project-stages', [
            'Project Code', 'Project', 'Stage', 'Type', 'PIC', 'Plan Start', 'Plan End', 'Actual Start', 'Actual End',
            'Status', 'Progress %', 'Parallel', 'Note',
        ], $rows);
    }

    public function quotations(): StreamedResponse
    {
        Gate::authorize('viewAny', Project::class);
        Gate::authorize('access-finance');

        $rows = ProjectQuotation::query()
            ->whereHas('project', fn ($q) => $q->whereNull('deleted_at'))
            ->with('project:id,code,name')
            ->orderBy('project_id')->orderBy('id')
            ->get()
            ->map(fn (ProjectQuotation $q) => [
                $q->project?->code, $q->project?->name, $q->vendor_name, $q->quotation_no, $q->amount, $q->currency,
                $q->quotation_date?->format('Y-m-d'), $q->valid_until?->format('Y-m-d'), $q->status, $q->link, $q->note,
            ]);

        return $this->csv('quotations', [
            'Project Code', 'Project', 'Vendor', 'Quotation No', 'Amount', 'Currency', 'Date', 'Valid Until', 'Status', 'Link', 'Note',
        ], $rows);
    }

    public function purchaseOrders(): StreamedResponse
    {
        Gate::authorize('viewAny', Project::class);
        Gate::authorize('access-finance');

        $rows = PurchaseOrder::query()
            ->whereHas('project', fn ($q) => $q->whereNull('deleted_at'))
            ->with(['project:id,code,name', 'items'])
            ->orderBy('po_date')->orderBy('id')
            ->get()
            ->map(function (PurchaseOrder $po) {
                $totals = $po->totals();

                return [
                    $po->po_no, $po->po_date?->format('Y-m-d'), $po->project?->code, $po->project?->name, $po->vendor_name,
                    $po->currency, $po->items->count(), $totals['sub'], $totals['disc'], $totals['tax'], $totals['total'],
                    $po->quotation_no, $po->subject,
                ];
            });

        return $this->csv('purchase-orders', [
            'PO No', 'PO Date', 'Project Code', 'Project', 'Vendor', 'Currency', 'Items', 'Sub Total', 'Discount', 'Tax', 'Total',
            'Quotation No', 'Subject',
        ], $rows);
    }

    public function improvements(Request $request): StreamedResponse
    {
        Gate::authorize('viewAny', Improvement::class);

        $query = Improvement::query()->requests()->whereNull('deleted_at');

        if (! app(ImprovementPolicy::class)->seesAll($request->user())) {
            $query->where('submitted_by_user_id', $request->user()->id);
        }

        $rows = $query->orderByDesc('id')->get()->map(fn (Improvement $i) => [
            $i->title, $i->department, $i->type, $i->submitted_by_name, $i->submitted_at?->format('Y-m-d'),
            $i->status, $i->decision, $i->pi_owner, $i->issue, $i->purpose, $i->goals, $i->saving_mp, $i->quality_metric,
            $i->pi_feedback, $i->pi_action, $i->pi_suggestion, $i->pi_reason,
        ]);

        return $this->csv('improvements', [
            'Title', 'Department', 'Type', 'Submitted By', 'Submitted At', 'Status', 'Decision', 'PI Owner', 'Issue', 'Purpose',
            'Goals', 'Saving MP', 'Quality Metric', 'PI Feedback', 'PI Action Plan', 'PI Suggestion', 'PI Reason',
        ], $rows);
    }

    /**
     * @param  list<string>  $header
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    private function csv(string $name, array $header, iterable $rows): StreamedResponse
    {
        $filename = $name.'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w') ?: throw new RuntimeException('Cannot open the output stream.');
            fwrite($out, "\xEF\xBB\xBF"); // BOM so Excel reads UTF-8
            fputcsv($out, $header);

            foreach ($rows as $row) {
                fputcsv($out, array_map($this->cell(...), $row));
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Neutralises spreadsheet formulas typed into free-text fields. */
    private function cell(mixed $value): string
    {
        $text = (string) ($value ?? '');

        return $text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($text)
            ? "'".$text
            : $text;
    }
}
