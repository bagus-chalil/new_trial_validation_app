<?php

namespace App\Http\Controllers;

use App\Actions\Batches\AssignBatchRunReferences;
use App\Actions\Vision\AttachScannedLabelBulk;
use App\Http\Requests\StoreIpcBatchRequest;
use App\Models\ImEvent;
use App\Models\ImOutcome;
use App\Models\IpcBatch;
use App\Models\MasterProduct;
use App\Models\MasterProductBulkCode;
use App\Services\CentralMaster\ImDirectory;
use App\Services\ImRules\ImSnapshotService;
use App\Services\Insights\NotOkPatternAnalyzer;
use App\Support\BatchFilter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class IpcBatchController extends Controller
{
    public function index(Request $request): Response
    {
        $q = trim($request->string('q')->toString());
        $stage = $request->string('stage')->toString() ?: null;
        $perPage = 20;
        $user = $request->user();
        $filter = BatchFilter::fromRequest($request);
        // Role visibility + the filter bar, as one closure so the indexed search helpers
        // (searchIds/searchCount) apply both to each of their branches.
        $scope = fn ($query) => $filter->apply($user->isStaff() ? $query : $query->visibleTo($user));

        $query = IpcBatch::query()->with([
            'masterProduct:id,fg_code,product_name',
            'masterLine:id,name,code',
            'creator:id,name',
            'startupCheck:id,ipc_batch_id,completed_at',
            'fillingCheck:id,ipc_batch_id,completed_at',
        ]);

        if ($q === '') {
            $batches = $query
                ->when($stage, fn ($query) => $query->where('current_stage', $stage))
                ->when($scope, fn ($query) => $scope($query))
                ->archived(false)
                ->latest('id')
                ->paginate($perPage)
                ->withQueryString();
        } else {
            // Searched: page ids and total come from IpcBatch's index-driven search helpers
            // (see IpcBatch::searchBranches for why a plain OR query can't be used at 1M rows).
            $page = LengthAwarePaginator::resolveCurrentPage();
            $ids = IpcBatch::searchIds($q, $stage, $perPage, ($page - 1) * $perPage, archived: false, scope: $scope);
            $items = $query->whereIn('id', $ids)->latest('id')->get();

            $batches = (new LengthAwarePaginator($items, IpcBatch::searchCount($q, $stage, archived: false, scope: $scope), $perPage, $page, [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
            ]))->withQueryString();
        }

        // Per-stage totals over the WHOLE filtered result (not just the 20 cards on this page),
        // ignoring the stage picker itself so every tile always shows its real number. They add up
        // to the "N batch" in the header when no stage is chosen.
        if ($q === '') {
            $stageCounts = $scope(IpcBatch::query()->archived(false))
                ->selectRaw('current_stage, count(*) as total')
                ->groupBy('current_stage')
                ->pluck('total', 'current_stage');
        } else {
            $stageCounts = collect(IpcBatch::STAGES)->mapWithKeys(fn (string $s) => [
                $s => IpcBatch::searchCount($q, $s, archived: false, scope: $scope),
            ]);
        }
        $stageCounts = collect(IpcBatch::STAGES)->mapWithKeys(fn (string $s) => [$s => (int) ($stageCounts[$s] ?? 0)]);

        return Inertia::render('batches/index', [
            'stageCounts' => $stageCounts,
            'batches' => $batches,
            'filters' => [...$request->only(['q', 'stage']), ...$filter->toArray()],
            'filterOptions' => BatchFilter::options(),
            'stages' => IpcBatch::STAGES,
        ]);
    }

    public function show(IpcBatch $batch, NotOkPatternAnalyzer $patterns): Response
    {
        $batch->load(['masterProduct', 'masterLine', 'creator', 'startupCheck', 'fillingCheck', 'packingCheck', 'finishedCheck', 'fgBatch']);

        // 'print' is a retired stage; a leftover row is treated as Completed.
        $stageIndex = array_search(
            $batch->current_stage === IpcBatch::STAGE_PRINT ? IpcBatch::STAGE_COMPLETED : $batch->current_stage,
            IpcBatch::STAGES,
            true,
        );

        $builtStages = [
            IpcBatch::STAGE_STARTUP => route('startup-check.edit', $batch),
            IpcBatch::STAGE_FILLING => route('filling-check.edit', $batch),
            IpcBatch::STAGE_PACKING => route('packing-check.edit', $batch),
            IpcBatch::STAGE_FINISHED => route('finished-check.edit', $batch),
            IpcBatch::STAGE_APPROVAL => route('approval.edit', $batch),
            // Selesai has no page of its own; its stepper row opens the report print hub.
            IpcBatch::STAGE_COMPLETED => route('print.edit', $batch),
        ];

        $labels = [
            IpcBatch::STAGE_STARTUP => 'Startup Check',
            IpcBatch::STAGE_FILLING => 'Filling Check',
            IpcBatch::STAGE_PACKING => 'Packing Check',
            IpcBatch::STAGE_FINISHED => 'Finished Good',
            IpcBatch::STAGE_APPROVAL => 'Approval',
            IpcBatch::STAGE_COMPLETED => 'Selesai',
        ];

        // Filling / Packing / Finished run as repeated TH Progress rounds: each opens once the
        // previous one has a save, not only once it's finalized, so several can be "active" at
        // once. Their status comes from their own row, not from current_stage (which still only
        // advances on Selesaikan).
        $roundStages = [
            IpcBatch::STAGE_FILLING => [$batch->fillingCheck, (bool) $batch->startupCheck?->completed_at],
            IpcBatch::STAGE_PACKING => [$batch->packingCheck, (bool) $batch->fillingCheck],
            IpcBatch::STAGE_FINISHED => [$batch->finishedCheck, (bool) $batch->packingCheck],
        ];

        $stages = collect($labels)->only($batch->activeStages())->map(function ($label, $key) use ($stageIndex, $builtStages, $roundStages) {
            $thisIndex = array_search($key, IpcBatch::STAGES, true);
            [$check, $unlocked] = $roundStages[$key] ?? [null, null];
            // current_stage having reached this stage also counts (older rows / seeded batches).
            $unlocked = $unlocked === null ? null : ($unlocked || $thisIndex <= $stageIndex);

            $status = match (true) {
                $unlocked !== null && (bool) $check?->completed_at => 'done',
                $unlocked !== null => $unlocked ? 'active' : 'locked',
                $thisIndex < $stageIndex => 'done',
                // Reaching 'completed' means every prior stage is genuinely finished.
                $thisIndex === $stageIndex && $key === IpcBatch::STAGE_COMPLETED => 'done',
                $thisIndex === $stageIndex => 'active',
                default => 'locked',
            };

            return [
                'key' => $key,
                'label' => $label,
                'status' => $status,
                'href' => $status !== 'locked' ? ($builtStages[$key] ?? null) : null,
                'available' => array_key_exists($key, $builtStages),
                'progress' => $check ? $check->save_count.'/'.IpcBatch::MAX_TH_PROGRESS : null,
            ];
        })->values();

        return Inertia::render('batches/show', [
            'batch' => $batch,
            // Advisory only (Tahap 7b): is the typed Nomor IM the effective one in the QA IM master?
            'imCheck' => ImDirectory::panelFor($batch),
            'imRules' => $this->imRules($batch),
            'stages' => $stages,
            // NOT OK items of this batch and how often they came back on the same product / line.
            'notOkPatterns' => $patterns->forBatch($batch),
            // "Rekomendasi AI" card (Startup photos); same gate as its JSON endpoints.
            'showAiCard' => (bool) config('vision.startup_ai.enabled') && Gate::allows('update', $batch),
        ]);
    }

    /**
     * Pinned IM snapshot, rule outcomes and the pending QA decision for the Detail Batch card.
     *
     * @return array<string, mixed>
     */
    private function imRules(IpcBatch $batch): array
    {
        $state = app(ImSnapshotService::class)->state($batch);

        return [
            'snapshot' => $state['snapshot'] ? $state['snapshot']->only(['im_number', 'revision_no', 'effective_from', 'captured_at']) : null,
            'current' => $state['current'],
            'change_pending' => $state['change_pending'],
            'can_decide' => Gate::allows('approve-ipc-l1'),
            'outcomes' => ImOutcome::query()->where('ipc_batch_id', $batch->id)->with('confirmer:id,name')->orderBy('id')->get()->map(fn (ImOutcome $o) => [
                'rule_key' => $o->rule_key, 'label' => $o->label, 'outcome' => $o->outcome, 'expected' => $o->expected, 'actual' => $o->actual,
                'detail' => $o->detail, 'confirmed' => $o->isConfirmed(), 'confirmed_decision' => $o->isConfirmed() ? $o->confirmed_decision : null,
                'confirmed_reason' => $o->isConfirmed() ? $o->confirmed_reason : null, 'confirmed_by' => $o->isConfirmed() ? $o->confirmer?->name : null,
            ])->values(),
            'events' => ImEvent::query()->where('ipc_batch_id', $batch->id)->with('user:id,name')->latest('id')->limit(10)->get()->map(fn (ImEvent $e) => [
                'event' => $e->event, 'user' => $e->user?->name, 'reason' => $e->reason, 'at' => $e->created_at?->toIso8601String(),
            ])->values(),
        ];
    }

    public function create(Request $request): Response
    {
        // No product list here on purpose — the FG Code picker searches `lookup.products`
        // on demand, since shipping the whole master (8000+ rows) froze tablets.
        // `?product=` re-selects a product when returning from adding its bulk code in Master Produk.
        $initialProduct = $request->integer('product')
            ? MasterProduct::query()
                ->where('is_active', true)
                ->with(['bulkCodes' => fn ($query) => $query->where('is_active', true)->orderBy('bulk_code')->select(['id', 'master_product_id', 'bulk_code'])])
                ->find($request->integer('product'), ['id', 'fg_code', 'product_name', 'shelf_life_months'])
            : null;

        return Inertia::render('batches/create', [
            'initialProduct' => $initialProduct,
            'flowTypes' => collect(IpcBatch::FLOW_TYPES)->map(fn (string $flowType) => [
                'value' => $flowType,
                'label' => IpcBatch::FLOW_LABELS[$flowType],
                'description' => IpcBatch::FLOW_DESCRIPTIONS[$flowType],
            ])->values(),
        ]);
    }

    public function store(StoreIpcBatchRequest $request, AttachScannedLabelBulk $attachLabel): RedirectResponse
    {
        // Sorted by code so the joined display snapshot is stable regardless of tick order.
        $bulkCodes = MasterProductBulkCode::query()
            ->whereIn('id', $request->validated('master_product_bulk_code_ids'))
            ->orderBy('bulk_code')
            ->get(['id', 'bulk_code']);

        $batch = DB::transaction(function () use ($request, $bulkCodes) {
            $batch = IpcBatch::create([
                'master_product_id' => $request->validated('master_product_id'),
                'master_product_bulk_code_id' => $bulkCodes->first()->id,
                'no_batch' => $request->validated('no_batch'),
                'shelf_life_months' => $request->validated('shelf_life_months'),
                'bulk_code' => $bulkCodes->pluck('bulk_code')->implode(', '),
                'created_by' => $request->user()->id,
                'current_stage' => IpcBatch::STAGE_STARTUP,
                'flow_type' => $request->validated('flow_type'),
            ]);
            $batch->load('masterProduct:id,fg_code');
            app(AssignBatchRunReferences::class)->handle($batch);

            $batch->bulkCodes()->createMany($bulkCodes->map(fn (MasterProductBulkCode $bulkCode) => [
                'master_product_bulk_code_id' => $bulkCode->id,
                'bulk_code' => $bulkCode->bulk_code,
            ])->all());

            // First fill wins: an empty Master Produk shelf-life is filled from this batch, an
            // existing one is never overwritten from here.
            MasterProduct::query()
                ->whereKey($batch->master_product_id)
                ->whereNull('shelf_life_months')
                ->update(['shelf_life_months' => $batch->shelf_life_months]);

            return $batch;
        });

        // Label Bulk photographed on this form becomes the Startup Check's Label Bulk photo + AI read.
        $attached = $attachLabel->handle($batch, $request->user(), $request->validated('label_scan_id'), [
            'no_batch' => $batch->no_batch,
            'master_product_id' => $batch->master_product_id,
            'bulk_codes' => $bulkCodes->pluck('bulk_code')->all(),
        ]);

        return redirect()->route('startup-check.edit', $batch)->with('success', $attached
            ? 'Batch dibuat. Foto Label Bulk sudah tersimpan, lanjutkan ke Startup Check.'
            : 'Batch dibuat. Lanjutkan ke Startup Check.');
    }

    /** Soft delete — the batch lands in the Recycle Bin (Tempat Sampah) and can be restored there. */
    public function destroy(Request $request, IpcBatch $batch): RedirectResponse
    {
        $batch->deleted_by = $request->user()->id;
        $batch->save();
        $batch->delete();

        // Deleting from the batch's own page would bounce back to a now-404 page.
        $previous = url()->previous();
        $target = str_starts_with($previous, route('batches.show', $batch)) ? route('batches.index') : $previous;

        return redirect()->to($target)->with('success', "Batch {$batch->no_batch} dipindahkan ke Tempat Sampah.");
    }
}
