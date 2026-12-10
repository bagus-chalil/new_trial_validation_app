<?php

namespace App\Http\Controllers;

use App\Actions\Validation\SaveValidationPlan;
use App\Models\ValidationAssessment;
use App\Models\ValidationCase;
use App\Models\ValidationPlan;
use App\Services\Pdf\PdfService;
use App\Services\Validation\ValidationPlanTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Trial Validation v2.0 Tahap 2: the weekly Validation Plan. PIE asks PPIC
 * for a trial week for a SKU (Case); PPIC confirms. Everybody reads.
 */
class ValidationPlanController extends Controller
{
    /** @return array{q: string, status: string, week: string} */
    private function filters(Request $request): array
    {
        return [
            'q' => trim((string) $request->query('q', '')),
            'status' => trim((string) $request->query('status', '')),
            'week' => trim((string) $request->query('week', '')),
        ];
    }

    /**
     * @param  array{q: string, status: string, week: string}  $f
     * @return Builder<ValidationPlan>
     */
    private function filteredQuery(array $f): Builder
    {
        return ValidationPlan::query()
            ->whereNull('deleted_at')
            ->with('case:id,case_no,case_type')
            ->when($f['q'] !== '', function ($q) use ($f) {
                $like = '%'.addcslashes($f['q'], '%_\\').'%';
                $q->where(fn ($w) => $w->where('product_name', 'like', $like)
                    ->orWhereHas('case', fn ($c) => $c->where('case_no', 'like', $like)));
            })
            ->when(in_array($f['status'], ValidationPlan::STATUSES, true), fn ($q) => $q->where('status', $f['status']))
            ->when($f['week'] !== '', fn ($q) => $q->whereDate('week_start', Carbon::parse($f['week'])->startOfWeek()->toDateString()));
    }

    public function index(Request $request, ValidationPlanTable $table): Response
    {
        Gate::authorize('viewAny', ValidationPlan::class);

        $f = $this->filters($request);

        $plans = $this->filteredQuery($f)
            ->orderByDesc('week_start')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $tableRows = $table->rows($plans->getCollection());

        $user = $request->user();
        $policy = Gate::forUser($user);

        $rows = $plans->getCollection()->values()->map(fn (ValidationPlan $p, int $i) => $tableRows[$i] + [
            'id' => $p->id,
            'case_id' => $p->case_id,
            'case_no' => $p->case->case_no ?? null,
            'product_name' => $p->product_name,
            'week_start' => $p->week_start->toDateString(),
            'status' => $p->status,
            'notes' => $p->notes,
            'ppic_note' => $p->ppic_note,
            'carried_from_id' => $p->carried_from_id,
            'carry_reason' => $p->carry_reason,
            'can_edit_reason' => $p->carried_from_id !== null && $policy->allows('create', ValidationPlan::class),
            'requested_by_name' => $p->requested_by_name,
            'confirmed_by_name' => $p->confirmed_by_name,
            'confirmed_at' => $p->confirmed_at?->toDateString(),
            'can_confirm' => $p->status === 'Requested' && $policy->allows('confirm', $p),
            'can_cancel' => $p->status === 'Requested' && $policy->allows('cancel', $p),
        ]);

        // Cases that can be planned: every live Case with an Assessment.
        $cases = $policy->allows('create', ValidationPlan::class)
            ? ValidationAssessment::query()
                ->whereNull('vd_assessments.deleted_at')
                ->with('case:id,case_no')
                ->orderByDesc('id')
                ->limit(300)
                ->get()
                ->map(fn (ValidationAssessment $a) => [
                    'id' => $a->case_id,
                    'label' => ($a->case->case_no ?? '').' · '.$a->product_name,
                ])
                ->values()
            : [];

        return Inertia::render('validation/plans/index', [
            'plans' => [
                'data' => $rows->values(),
                'current_page' => $plans->currentPage(),
                'last_page' => $plans->lastPage(),
                'per_page' => $plans->perPage(),
                'total' => $plans->total(),
                'links' => $plans->linkCollection()->all(),
            ],
            'filters' => $f,
            'statuses' => ValidationPlan::STATUSES,
            'cases' => $cases,
            'can' => ['create' => $policy->allows('create', ValidationPlan::class)],
        ]);
    }

    /**
     * Same rows as the page, every page of them, oldest week first (W50 before W51).
     *
     * @return list<array<string, mixed>>
     */
    private function exportRows(Request $request, ValidationPlanTable $table): array
    {
        Gate::authorize('viewAny', ValidationPlan::class);

        $plans = $this->filteredQuery($this->filters($request))
            ->orderBy('week_start')
            ->orderBy('id')
            ->limit(2000)
            ->get();

        return $table->rows($plans);
    }

    public function export(Request $request, ValidationPlanTable $table): StreamedResponse
    {
        $rows = $this->exportRows($request, $table);

        $headers = [
            __('assessment.plan.columns.no'),
            __('assessment.plan.columns.week'),
            __('assessment.plan.columns.sales_month'),
            __('assessment.plan.columns.client'),
            __('assessment.plan.columns.product'),
            __('assessment.plan.columns.qty'),
            __('assessment.plan.columns.pm'),
            __('assessment.plan.columns.bulk'),
            __('assessment.plan.columns.status'),
            __('assessment.plan.columns.remark'),
        ];

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(mb_substr(__('assessment.plan.title'), 0, 31));
        $sheet->fromArray($headers, null, 'A1');

        foreach ($rows as $i => $r) {
            $sheet->fromArray([
                $i + 1,
                $r['week_label'],
                $r['sales_month'],
                $r['client'],
                $r['product_name'],
                $r['qty'],
                ValidationPlanTable::readinessText($r['pm']),
                ValidationPlanTable::readinessText($r['bulk']),
                __('assessment.plan.status.'.$r['status']),
                $r['remark'],
            ], null, 'A'.($i + 2));
        }

        $sheet->getStyle('A1:J1')->getFont()->setBold(true);
        foreach (range('A', 'J') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        $sheet->freezePane('A2');

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, 'Validation-Plan.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function pdf(Request $request, ValidationPlanTable $table, PdfService $pdf): HttpResponse
    {
        return $pdf->fromView('pdf.validation-plan', [
            'title' => __('assessment.plan.title'),
            'rows' => $this->exportRows($request, $table),
        ], 'Validation-Plan.pdf', ['landscape' => true]);
    }

    public function store(Request $request, SaveValidationPlan $action): RedirectResponse
    {
        Gate::authorize('create', ValidationPlan::class);

        $data = $request->validate([
            'case_id' => ['required', 'integer', Rule::exists('vd_cases', 'id')->whereNull('deleted_at')],
            'week' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $case = ValidationCase::query()->whereNull('deleted_at')->where('id', (int) $data['case_id'])->firstOrFail();
        $action->request($case, $data['week'], $data['notes'] ?? null, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('assessment.toast.plan_requested')]);

        return back();
    }

    public function confirm(Request $request, int $plan, SaveValidationPlan $action): RedirectResponse
    {
        $model = ValidationPlan::query()->whereNull('deleted_at')->findOrFail($plan);
        Gate::authorize('confirm', $model);

        abort_unless($model->status === 'Requested', 422);

        $data = $request->validate(['ppic_note' => ['nullable', 'string', 'max:1000']]);
        $action->confirm($model, $data['ppic_note'] ?? null, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('assessment.toast.plan_confirmed')]);

        return back();
    }

    /** PIE completes (or corrects) why a carried-over plan slipped. */
    public function reason(Request $request, int $plan): RedirectResponse
    {
        $model = ValidationPlan::query()->whereNull('deleted_at')->findOrFail($plan);
        Gate::authorize('create', ValidationPlan::class);
        abort_unless($model->carried_from_id !== null, 422);

        $data = $request->validate(['carry_reason' => ['required', 'string', 'max:255']]);
        $model->carry_reason = trim($data['carry_reason']);
        $model->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('assessment.toast.plan_reason_saved')]);

        return back();
    }

    public function cancel(Request $request, int $plan, SaveValidationPlan $action): RedirectResponse
    {
        $model = ValidationPlan::query()->whereNull('deleted_at')->findOrFail($plan);
        Gate::authorize('cancel', $model);

        abort_unless($model->status === 'Requested', 422);

        $action->cancel($model, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('assessment.toast.plan_cancelled')]);

        return back();
    }
}
