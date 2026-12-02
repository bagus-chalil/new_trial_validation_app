<?php

namespace App\Models;

use App\Support\SearchTerm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IpcBatch extends Model
{
    use SoftDeletes;

    public const STAGE_STARTUP = 'startup';

    public const STAGE_FILLING = 'filling';

    public const STAGE_PACKING = 'packing';

    public const STAGE_FINISHED = 'finished';

    public const STAGE_APPROVAL = 'approval';

    /**
     * Retired 2026-11-16: Print is no longer a workflow stage — once every required approval is
     * Approved the batch goes straight to Completed, and printing is just an action (logged in
     * ipc_print_logs) available on approved/completed batches. The constant stays only so old
     * code/rows that still mention 'print' keep resolving; it is not part of STAGES/activeStages().
     */
    public const STAGE_PRINT = 'print';

    public const STAGE_COMPLETED = 'completed';

    public const STAGES = [
        self::STAGE_STARTUP,
        self::STAGE_FILLING,
        self::STAGE_PACKING,
        self::STAGE_FINISHED,
        self::STAGE_APPROVAL,
        self::STAGE_COMPLETED,
    ];

    /**
     * Chosen once at batch creation (IpcBatchController::create/store), never changed after.
     * FLOW_FULL is the original/default behavior — every stage, unchanged. FLOW_FILLING skips
     * Packing Check + Finished Good entirely (Startup → Filling → Approval). FLOW_PACKING_FG
     * skips Filling Check entirely (Startup → Packing → Finished → Approval). See
     * activeStages() for the authoritative per-flow stage list.
     */
    public const PACKAGING_TUBE = 'tube';

    public const PACKAGING_NON_TUBE = 'non_tube';

    public const PACKAGING_TYPES = [self::PACKAGING_TUBE, self::PACKAGING_NON_TUBE];

    public const FLOW_FULL = 'full';

    public const FLOW_FILLING = 'filling';

    public const FLOW_PACKING_FG = 'packing_fg';

    public const FLOW_TYPES = [
        self::FLOW_FILLING,
        self::FLOW_PACKING_FG,
        self::FLOW_FULL,
    ];

    public const FLOW_LABELS = [
        self::FLOW_FULL => 'Filling + Packing + Finished Good',
        self::FLOW_FILLING => 'Filling Saja',
        self::FLOW_PACKING_FG => 'Packing + Finished Good',
    ];

    /** Short names the floor uses, for badges and filter chips. */
    public const FLOW_SHORT_LABELS = [
        self::FLOW_FULL => 'Fillpack',
        self::FLOW_FILLING => 'Filling Saja',
        self::FLOW_PACKING_FG => 'Packing + FG',
    ];

    public const FLOW_DESCRIPTIONS = [
        self::FLOW_FULL => 'Startup Check → Filling Check → Packing Check → Finished Good → Approval → Print',
        self::FLOW_FILLING => 'Startup Check → Filling Check → Approval → Print (tanpa Packing Check & Finished Good)',
        self::FLOW_PACKING_FG => 'Startup Check → Packing Check → Finished Good → Approval → Print (tanpa Filling Check)',
    ];

    /**
     * Filling / Packing / Finished Check each allow at most this many TH Progress rounds
     * (save_count), the last of which must be "Selesaikan" — QC repeats the whole
     * filling → packing → FG loop once per shift, so a batch never needs more (user, 2026-10-01).
     */
    public const MAX_TH_PROGRESS = 10;

    protected $fillable = [
        'master_product_id',
        'master_product_bulk_code_id',
        'no_batch',
        'mixing_date',
        'exp_date',
        'shelf_life_months',
        'primary_packaging_type',
        'bulk_code',
        'master_line_id',
        'created_by',
        'current_stage',
        'flow_type',
        'fg_batch_id',
        'run_id',
    ];

    protected $casts = [
        'mixing_date' => 'date:Y-m-d',
        'exp_date' => 'date:Y-m-d',
        'shelf_life_months' => 'integer',
        'archived_at' => 'datetime',
    ];

    public function fgBatch()
    {
        return $this->belongsTo(FgBatch::class, 'fg_batch_id');
    }

    public function masterProduct()
    {
        return $this->belongsTo(MasterProduct::class);
    }

    public function bulkCode()
    {
        return $this->belongsTo(MasterProductBulkCode::class, 'master_product_bulk_code_id');
    }

    /** Every bulk code this batch was filled from (`bulkCode()` is only the first one). */
    public function bulkCodes()
    {
        return $this->hasMany(IpcBatchBulkCode::class);
    }

    /**
     * Nullable: the line is picked on Startup Check, not at batch creation. withTrashed so a
     * batch keeps showing its line after that line is deleted from Master Line.
     */
    public function masterLine()
    {
        return $this->belongsTo(MasterLine::class)->withTrashed();
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function deletedByUser()
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function archivedByUser()
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    /** Only finished batches can be archived — in-progress ones are deleted instead. */
    public function isArchivable(): bool
    {
        return $this->current_stage === self::STAGE_COMPLETED && $this->archived_at === null;
    }

    /**
     * The ordered subset of STAGES this batch actually goes through, per its flow_type. Single
     * source of truth for "does this flow have stage X" and "what comes after stage X" — every
     * other flow-conditional check in this app (controllers' 404 gates, the stepper, Approval
     * readiness) is derived from this.
     *
     * @return list<string>
     */
    public function activeStages(): array
    {
        return match ($this->flow_type) {
            self::FLOW_FILLING => [
                self::STAGE_STARTUP,
                self::STAGE_FILLING,
                self::STAGE_APPROVAL,
                self::STAGE_COMPLETED,
            ],
            self::FLOW_PACKING_FG => [
                self::STAGE_STARTUP,
                self::STAGE_PACKING,
                self::STAGE_FINISHED,
                self::STAGE_APPROVAL,
                self::STAGE_COMPLETED,
            ],
            default => self::STAGES,
        };
    }

    /** The check stages (those with their own `completed_at`) in workflow order. */
    public const CHECK_STAGES = [
        self::STAGE_STARTUP,
        self::STAGE_FILLING,
        self::STAGE_PACKING,
        self::STAGE_FINISHED,
    ];

    /** Fresh query (not the loaded relation), so a just-updated completed_at is always seen. */
    public function stageIsCompleted(string $stage): bool
    {
        $relation = match ($stage) {
            self::STAGE_STARTUP => $this->startupCheck(),
            self::STAGE_FILLING => $this->fillingCheck(),
            self::STAGE_PACKING => $this->packingCheck(),
            self::STAGE_FINISHED => $this->finishedCheck(),
            default => null,
        };

        return $relation !== null && $relation->whereNotNull('completed_at')->exists();
    }

    /**
     * Moves the batch on after `$stage` was finalized. Same as `nextStageAfter()` in the normal
     * flow, but skips stages that are already completed — after an approver requested a revision
     * of one stage only, finalizing it must land on Approval, not on a later stage that was never
     * reopened. Reaching Approval again also closes the open revision request (the revised stages
     * are back in the approval queue as undecided).
     */
    public function advanceFrom(string $stage): void
    {
        $next = $this->nextStageAfter($stage);

        while (in_array($next, self::CHECK_STAGES, true) && $this->stageIsCompleted($next)) {
            $following = $this->nextStageAfter($next);
            if ($following === $next) {
                break;
            }
            $next = $following;
        }

        $this->update(['current_stage' => $next]);

        if ($next === self::STAGE_APPROVAL) {
            $this->approvals()
                ->where('decision', IpcApproval::DECISION_REVISION)
                ->update(['decision' => null, 'remarks' => null]);
        }
    }

    /** An approver sent this batch back for correction and QC has not finished the fix yet. */
    public function hasOpenRevision(): bool
    {
        return $this->approvals()->where('decision', IpcApproval::DECISION_REVISION)->exists();
    }

    /**
     * Check stages currently reopened for the revision (not completed). Empty when no revision
     * is open.
     *
     * @return list<string>
     */
    public function openRevisionStages(): array
    {
        if (! $this->hasOpenRevision()) {
            return [];
        }

        return array_values(array_filter(
            array_intersect(self::CHECK_STAGES, $this->activeStages()),
            fn (string $stage) => ! $this->stageIsCompleted($stage),
        ));
    }

    public function roundCorrections()
    {
        return $this->hasMany(IpcRoundCorrection::class, 'ipc_batch_id');
    }

    /** Corrections an approver asked for on `$stage` that QC has not done yet. */
    public function openRoundCorrections(string $stage)
    {
        return $this->roundCorrections()
            ->where('stage', $stage)
            ->where('status', IpcRoundCorrection::STATUS_OPEN)
            ->whereNotNull('revision_no');
    }

    /**
     * Finalizing a stage must wait until every TH Progress round the approver flagged is
     * corrected — otherwise the revised report would go back to approval with the flagged
     * round still wrong.
     */
    public function assertNoOpenRoundCorrections(string $stage): void
    {
        $open = $this->openRoundCorrections($stage)->orderBy('revision_no')->pluck('revision_no');

        if ($open->isNotEmpty()) {
            throw ValidationException::withMessages([
                'progress' => 'Koreksi TH Progress #'.$open->implode(', #').' yang diminta approver belum selesai. Selesaikan koreksinya dulu.',
            ]);
        }
    }

    public function hasFillingStage(): bool
    {
        return in_array(self::STAGE_FILLING, $this->activeStages(), true);
    }

    public function hasPackingStage(): bool
    {
        return in_array(self::STAGE_PACKING, $this->activeStages(), true);
    }

    public function hasFinishedStage(): bool
    {
        return in_array(self::STAGE_FINISHED, $this->activeStages(), true);
    }

    /** The stage this batch moves to once `$stage` is finalized, per its own activeStages(). */
    public function nextStageAfter(string $stage): string
    {
        $stages = $this->activeStages();
        $index = array_search($stage, $stages, true);

        return $stages[$index + 1] ?? $stage;
    }

    /**
     * Whether this batch's last required check stage before Approval is done — the Filling flow
     * stops at Filling Check (no Packing/Finished Good exist to wait for); every other flow still
     * waits on Finished Check, same as before this feature existed.
     */
    public function isReadyForApproval(): bool
    {
        return $this->flow_type === self::FLOW_FILLING
            ? (bool) $this->fillingCheck?->completed_at
            : (bool) $this->finishedCheck?->completed_at;
    }

    /** @param  bool|null  $archived  true = archived only, false = active only, null = both */
    public function scopeArchived(Builder $query, ?bool $archived = true): Builder
    {
        return match ($archived) {
            true => $query->whereNotNull('archived_at'),
            false => $query->whereNull('archived_at'),
            null => $query,
        };
    }

    public function ipcLogs()
    {
        return $this->hasMany(IpcLog::class, 'ipc_batch_id');
    }

    public function startupCheck()
    {
        return $this->hasOne(StartupCheck::class);
    }

    public function startupInspection()
    {
        return $this->hasOne(StartupInspection::class);
    }

    public function fillingCheck()
    {
        return $this->hasOne(FillingCheck::class);
    }

    public function packingCheck()
    {
        return $this->hasOne(PackingCheck::class);
    }

    public function finishedCheck()
    {
        return $this->hasOne(FinishedCheck::class);
    }

    /** Stages from which an Approver may open a batch: Approval onwards (see IpcBatchPolicy::view). */
    public const APPROVER_VISIBLE_STAGES = [
        self::STAGE_APPROVAL,
        self::STAGE_PRINT,
        self::STAGE_COMPLETED,
    ];

    /**
     * Row-level visibility per role: Admin/Staff see every batch; an Approver only batches that
     * reached Approval/Print/Completed. Mirrors IpcBatchPolicy::view.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isStaff()) {
            return $query;
        }

        if (! $user->isApprover()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn('current_stage', self::APPROVER_VISIBLE_STAGES);
    }

    public function approvals()
    {
        return $this->hasMany(IpcApproval::class);
    }

    public function printLogs()
    {
        return $this->hasMany(IpcPrintLog::class);
    }

    public function attachments()
    {
        return $this->hasMany(IpcAttachment::class);
    }

    /** Newest N batch-number matches kept per search; see noBatchIdsMatching(). */
    private const NO_BATCH_MATCH_CAP = 500;

    /**
     * Batch search: batch number contains the term (any position, e.g. "BLB" finds "26Y252/BLB")
     * OR product name / FG code contains it. Kept cheap at ~1M batches: a single
     * `WHERE no_batch LIKE .. OR master_product_id IN (..)` defeats every index — a search with
     * no hits scanned the whole table (2.6s measured) — so each side runs as its own query and
     * only ids are merged. The batch-number side first reads ids from the no_batch index alone
     * (see noBatchIdsMatching), then the stage/archive/scope filters run on those few ids.
     *
     * @return array{0: Builder, 1: Builder} [by no_batch, by product name], unordered
     */
    public static function searchBranches(string $q, ?string $stage = null, ?bool $archived = null, ?\Closure $scope = null): array
    {
        $base = fn () => static::query()
            ->when($stage, fn ($query) => $query->where('current_stage', $stage))
            ->when($scope, fn ($query) => $scope($query))
            ->archived($archived);

        return [
            $base()->whereIn('id', static::noBatchIdsMatching($q)),
            $base()->whereIn('master_product_id', static::productIdsMatching($q)),
        ];
    }

    /**
     * Ids of the newest batches whose number contains every word of `$q`. The query touches only
     * `no_batch` and the primary key, so MySQL answers it from the `no_batch` index (an index-only
     * scan, no table rows read) — a contains match can't seek, but it is a scan of short strings,
     * not of whole rows. Soft-deleted rows are filtered by the caller's query, and the cap keeps
     * the id list (and the IN clause built from it) small for very broad terms.
     *
     * @return list<int>
     */
    private static function noBatchIdsMatching(string $q): array
    {
        if (SearchTerm::tokens($q) === []) {
            return [];
        }

        // forceIndex: with ORDER BY id DESC the optimizer otherwise prefers the clustered primary
        // key and reads whole rows until it finds enough matches — a full table read when few
        // batches match. With the no_batch index (which carries the id) it is index-only
        // ("Using index" in EXPLAIN). Name = Laravel's default for ipc_batches.no_batch.
        $query = DB::table('ipc_batches')->forceIndex('ipc_batches_no_batch_index')->select('id');
        SearchTerm::apply($query, $q, ['no_batch']);

        return $query->orderByDesc('id')->limit(self::NO_BATCH_MATCH_CAP)->pluck('id')->all();
    }

    /**
     * Free-text search for the small queue lists (Approval Queue): batch number,
     * product name or FG code contains the term.
     */
    public function scopeMatchingSearch(Builder $query, string $q): Builder
    {
        return $query->where(fn (Builder $w) => $w
            ->whereIn('id', static::noBatchIdsMatching($q))
            ->orWhereIn('master_product_id', static::productIdsMatching($q)));
    }

    private static function productIdsMatching(string $q): Builder
    {
        $products = MasterProduct::withTrashed()->select('id');
        SearchTerm::apply($products, $q, ['product_name', 'fg_code']);

        return $products;
    }

    /** Ids of the newest matching batches, newest first: `$take` rows after skipping `$skip`. */
    public static function searchIds(string $q, ?string $stage, int $take, int $skip = 0, ?bool $archived = null, ?\Closure $scope = null): array
    {
        [$byNo, $byProduct] = static::searchBranches($q, $stage, $archived, $scope);
        $n = $skip + $take;

        return $byNo->select('id')->orderByDesc('id')->limit($n)
            // toBase() so the soft-delete scope is applied to this branch too — union() on its
            // own takes the raw query and silently drops Eloquent global scopes.
            ->union($byProduct->select('id')->orderByDesc('id')->limit($n)->toBase())
            ->orderByDesc('id')
            ->offset($skip)
            ->limit($take)
            ->pluck('id')
            ->all();
    }

    /** Exact match count as |A| + |B| - |A∩B| — three index-only counts, no big dedupe. */
    public static function searchCount(string $q, ?string $stage, ?bool $archived = null, ?\Closure $scope = null): int
    {
        [$byNo, $byProduct] = static::searchBranches($q, $stage, $archived, $scope);

        return (clone $byNo)->count()
            + $byProduct->count()
            - $byNo->whereIn('master_product_id', static::productIdsMatching($q))->count();
    }

    /**
     * SQL twin of the Approval Queue's rule (Finished Check done + IpcApproval::pendingStagesFor()
     * non-empty), so the queue/dashboard can filter, count and paginate in the database instead
     * of loading every finished batch into PHP.
     *
     * Candidate narrowing (keeps it index-driven at ~1M batches): a batch only reaches
     * print/completed once every APPROVAL_REQUIRED_STAGES entry is Approved (SaveApproval), so a print/completed
     * batch can be pending again only if one of its approvals was later re-decided to
     * something other than Approved. Everything else is still in active work.
     */
    public function scopePendingApproval(Builder $query): Builder
    {
        // "Approved" now means both levels (QC Verifikator + Team Leader/Supervisor).
        $approvedFor = fn (string $stage) => fn ($q) => $q->where('stage', $stage)->fullyApproved();
        $completed = fn ($q) => $q->whereNotNull('completed_at');

        return $query
            // Sent back to QC for correction: not the approver's turn until QC finalizes again.
            ->whereDoesntHave('approvals', fn ($q) => $q->where('decision', IpcApproval::DECISION_REVISION))
            ->where(function ($query) {
                $query->whereNotIn('current_stage', [self::STAGE_PRINT, self::STAGE_COMPLETED])
                    ->orWhereIn('id', IpcApproval::query()
                        ->select('ipc_batch_id')
                        ->whereIn('stage', [...IpcApproval::APPROVAL_REQUIRED_STAGES, IpcApproval::STAGE_STARTUP])
                        ->where(fn ($q) => $q->where('decision', '!=', IpcApproval::DECISION_APPROVED)->orWhereNull('decision')
                            ->orWhere('l2_decision', '!=', IpcApproval::DECISION_APPROVED)->orWhereNull('l2_decision')));
            })
            // The flow's last required check stage must be done before a batch is even a
            // candidate — every flow but Filling waits on Finished Check; Filling (no Packing/
            // Finished Good) waits on Filling Check itself instead, mirroring
            // IpcBatch::isReadyForApproval().
            ->where(fn ($query) => $query
                ->where('flow_type', self::FLOW_FILLING)->whereHas('fillingCheck', $completed)
                ->orWhere(fn ($q) => $q->where('flow_type', '!=', self::FLOW_FILLING)->whereHas('finishedCheck', $completed)))
            ->where(function ($query) use ($approvedFor, $completed) {
                $query
                    // Startup approval: Packing + FG and Lengkap, where Startup is its own form.
                    ->where(fn ($q) => $q->whereIn('flow_type', [self::FLOW_PACKING_FG, self::FLOW_FULL])
                        ->whereHas('startupCheck', $completed)
                        ->whereDoesntHave('approvals', $approvedFor(IpcApproval::STAGE_STARTUP)))
                    // Filling approval: flows that have a Filling stage (Full, Filling).
                    ->orWhere(fn ($q) => $q->whereIn('flow_type', [self::FLOW_FULL, self::FLOW_FILLING])
                        ->whereHas('fillingCheck', $completed)
                        ->whereDoesntHave('approvals', $approvedFor(IpcApproval::STAGE_FILLING)))
                    // Packing approval: flows that have a Packing stage (Full, Packing + FG).
                    ->orWhere(fn ($q) => $q->whereIn('flow_type', [self::FLOW_FULL, self::FLOW_PACKING_FG])
                        ->whereHas('packingCheck', $completed)
                        ->whereDoesntHave('approvals', $approvedFor(IpcApproval::STAGE_PACKING)))
                    // Finished approval only applies to flows that actually have a Finished Good stage.
                    ->orWhere(fn ($q) => $q->where('flow_type', '!=', self::FLOW_FILLING)
                        ->whereDoesntHave('approvals', $approvedFor(IpcApproval::STAGE_FINISHED)));
            });
    }
}
