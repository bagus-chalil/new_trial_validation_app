<?php

namespace App\Services\Validation;

use App\Models\ActivityLog;
use App\Models\Improvement;
use App\Models\ImRevision;
use App\Models\Trial;
use App\Models\User;
use App\Models\ValidationAssessment;
use App\Models\ValidationCase;
use App\Models\ValidationCaseLink;
use App\Models\ValidationFeedbackLoop;
use App\Models\ValidationFeedbackLoopStep;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Conditional quality feedback loop (Tahap 9, brief page 5): IPC deviation /
 * NCR -> QAC assessment -> PIE improvement -> trial revalidation -> QA IM
 * revision. A person opens a loop from an IPC FAIL / REVIEW outcome (or by
 * hand) and then links or skips each step; nothing moves by itself. A linked
 * document must be one that really belongs to the Case (or to its FG for an
 * IM revision), so a loop cannot point at another Case's records.
 */
class FeedbackLoopWorkflow
{
    /** Step => the kind of document a linked step points at. */
    public const REF_KINDS = [
        'assessment' => 'assessment',
        'improvement' => 'improvement',
        'revalidation' => 'trial',
        'im_revision' => 'im_revision',
    ];

    public static function available(): bool
    {
        return Schema::hasTable('vd_feedback_loops') && Schema::hasTable('vd_feedback_loop_steps');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function forCase(ValidationCase $case, User $user): array
    {
        if (! self::available()) {
            return [];
        }

        $candidates = $this->candidates($case, $user);

        return ValidationFeedbackLoop::query()
            ->whereNull('deleted_at')
            ->where('case_id', $case->id)
            ->with('steps')
            ->orderByDesc('id')
            ->get()
            ->map(function (ValidationFeedbackLoop $loop) use ($candidates) {
                $steps = $loop->steps->keyBy('step');

                return [
                    'id' => $loop->id,
                    'trigger_type' => $loop->trigger_type,
                    'ipc_batch_no' => $loop->ipc_batch_no,
                    'trigger_note' => $loop->trigger_note,
                    'status' => $loop->status,
                    'opened_at' => $loop->created_at?->toDateString(),
                    'closed_at' => $loop->closed_at?->toDateString(),
                    'close_note' => $loop->close_note,
                    'steps' => array_map(function (string $step) use ($steps, $candidates) {
                        $row = $steps->get($step);
                        if ($row === null) {
                            return ['step' => $step, 'state' => 'pending', 'ref_id' => null, 'ref_label' => null, 'note' => null];
                        }

                        $label = $row->ref_id === null ? null : ($candidates[$step][$row->ref_id] ?? '#'.$row->ref_id);

                        return ['step' => $step, 'state' => $row->state, 'ref_id' => $row->ref_id, 'ref_label' => $label, 'note' => $row->note];
                    }, ValidationFeedbackLoop::STEPS),
                    'can_close' => $loop->status === 'Open' && $this->allStepsSet($steps->keys()->all()),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Pick lists per step: id => label, built only from this Case's records.
     *
     * @return array<string, array<int, string>>
     */
    public function candidates(ValidationCase $case, User $user): array
    {
        $out = ['assessment' => [], 'improvement' => [], 'revalidation' => [], 'im_revision' => []];

        if (Schema::hasTable('vd_assessments')) {
            $assessment = ValidationAssessment::query()->whereNull('deleted_at')->where('case_id', $case->id)->first();
            if ($assessment !== null) {
                $out['assessment'][$assessment->id] = trim(($assessment->client ?: $case->case_no).' · '.$assessment->risk_level);
            }
        }

        $improvementIds = ValidationCaseLink::query()->where('case_id', $case->id)->where('kind', 'improvement')->pluck('ref_id');
        foreach (Improvement::query()->whereNull('deleted_at')->whereIn('id', $improvementIds)->get(['id', 'title']) as $improvement) {
            $out['improvement'][$improvement->id] = $improvement->title;
        }

        $trialIds = ValidationCaseLink::query()->where('case_id', $case->id)->where('kind', 'trial')->pluck('ref_id');
        foreach (Trial::query()->whereNull('deleted_at')->whereIn('id', $trialIds)->get(['id', 'trial_code', 'progress_status']) as $trial) {
            $out['revalidation'][$trial->id] = $trial->trial_code.' · '.$trial->progress_status;
        }

        $fg = strtoupper(trim((string) $case->loadMissing('product')->product?->finish_good_code));
        if ($fg !== '' && ! in_array($fg, ['N/A', 'NA', '-'], true) && Schema::hasTable('vd_im_revisions')) {
            $revisions = ImRevision::query()
                ->whereIn('master_id', DB::table('vd_im_masters')->whereRaw('UPPER(TRIM(fg_code)) = ?', [$fg])->select('id'))
                ->orderByDesc('revision_no')
                ->get(['id', 'im_number', 'revision_no', 'status']);
            foreach ($revisions as $revision) {
                // Draft / review revisions are QA-only (ImRevisionPolicy::view).
                if (in_array($revision->status, ['Effective', 'Superseded'], true) || ValidationRoles::isQa($user)) {
                    $out['im_revision'][$revision->id] = $revision->im_number.' rev '.$revision->revision_no.' · '.$revision->status;
                }
            }
        }

        return $out;
    }

    /**
     * Open a loop. An IPC trigger must name a batch of this Case that really
     * carries the matching outcome (FAIL / REVIEW); `manual` has no batch.
     *
     * @param  array{trigger_type: string, ipc_batch_no?: string|null, trigger_note?: string|null}  $data
     */
    public function open(ValidationCase $case, User $user, array $data): ValidationFeedbackLoop
    {
        $type = $data['trigger_type'];
        $batchNo = $data['ipc_batch_no'] ?? null;

        if ($type !== 'manual') {
            $wanted = $type === 'ipc_fail' ? 'FAIL' : 'REVIEW';
            $ipc = app(IpcBatchLookup::class)->forCase($case);

            if (! $this->batchHasOutcome($ipc['batches'], (string) $batchNo, $wanted)) {
                throw ValidationException::withMessages(['ipc_batch_no' => __('journey.loop.errors.batch')]);
            }
        } else {
            $batchNo = null;
        }

        $case->loadMissing('product');
        $loop = ValidationFeedbackLoop::create([
            'case_id' => $case->id,
            'fg_code' => strtoupper(trim((string) $case->product?->finish_good_code)),
            'trigger_type' => $type,
            'ipc_batch_no' => $batchNo,
            'trigger_note' => $data['trigger_note'] ?? null,
            'status' => 'Open',
            'opened_by_user_id' => $user->id,
            'opened_by_name' => $user->name,
        ]);

        $this->log($user, $case, $loop, ['opened' => $type, 'batch' => $batchNo]);

        return $loop;
    }

    /**
     * Link or skip one step (`pending` clears it again while the loop is open).
     *
     * @param  array{state: string, ref_id?: int|null, note?: string|null}  $data
     */
    public function saveStep(ValidationCase $case, ValidationFeedbackLoop $loop, string $step, User $user, array $data): void
    {
        if ($loop->status !== 'Open') {
            throw ValidationException::withMessages(['state' => __('journey.loop.errors.closed')]);
        }

        $state = $data['state'];

        if ($state === 'pending') {
            ValidationFeedbackLoopStep::query()->where('loop_id', $loop->id)->where('step', $step)->delete();
            $this->log($user, $case, $loop, ['step' => $step, 'state' => 'pending']);

            return;
        }

        $refId = $data['ref_id'] ?? null;
        $note = trim((string) ($data['note'] ?? ''));

        if ($state === 'skipped') {
            if ($note === '') {
                throw ValidationException::withMessages(['note' => __('journey.loop.errors.skip_reason')]);
            }
            $refId = null;
        } elseif ($refId !== null && ! array_key_exists($refId, $this->candidates($case, $user)[$step])) {
            throw ValidationException::withMessages(['ref_id' => __('journey.loop.errors.ref')]);
        }

        ValidationFeedbackLoopStep::query()->updateOrCreate(
            ['loop_id' => $loop->id, 'step' => $step],
            [
                'state' => $state,
                'ref_kind' => $refId === null ? null : self::REF_KINDS[$step],
                'ref_id' => $refId,
                'note' => $note === '' ? null : $note,
                'set_by_user_id' => $user->id,
                'set_by_name' => $user->name,
            ],
        );

        $this->log($user, $case, $loop, ['step' => $step, 'state' => $state, 'ref_id' => $refId]);
    }

    public function close(ValidationCase $case, ValidationFeedbackLoop $loop, User $user, ?string $note): void
    {
        $set = ValidationFeedbackLoopStep::query()->where('loop_id', $loop->id)->pluck('step')->all();

        if ($loop->status !== 'Open' || ! $this->allStepsSet($set)) {
            throw ValidationException::withMessages(['status' => __('journey.loop.errors.close')]);
        }

        $loop->status = 'Closed';
        $loop->closed_at = Carbon::now();
        $loop->closed_by_name = $user->name;
        $loop->close_note = $note === null || trim($note) === '' ? null : trim($note);
        $loop->save();

        $this->log($user, $case, $loop, ['closed' => true]);
    }

    /**
     * Open loops per FG code, for the readiness matrix.
     *
     * @return array<string, int>
     */
    public static function openCountsByFg(): array
    {
        if (! self::available()) {
            return [];
        }

        return DB::table('vd_feedback_loops')
            ->whereNull('deleted_at')
            ->where('status', 'Open')
            ->where('fg_code', '!=', '')
            ->selectRaw('fg_code, COUNT(*) as c')
            ->groupBy('fg_code')
            ->pluck('c', 'fg_code')
            ->map(fn ($c) => (int) $c)
            ->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $batches
     */
    private function batchHasOutcome(array $batches, string $batchNo, string $wanted): bool
    {
        foreach ($batches as $batch) {
            if ((string) $batch['no_batch'] === $batchNo && in_array($wanted, array_column($batch['im_outcomes'] ?? [], 'outcome'), true)) {
                return true;
            }
        }

        return false;
    }

    /** @param  array<int, string>  $set */
    private function allStepsSet(array $set): bool
    {
        return array_diff(ValidationFeedbackLoop::STEPS, $set) === [];
    }

    /**
     * @param  array<string, mixed>  $new
     */
    private function log(User $user, ValidationCase $case, ValidationFeedbackLoop $loop, array $new): void
    {
        ActivityLog::create([
            'user_id' => $user->id,
            'user_name' => $user->name,
            'user_role' => $user->role,
            'action' => 'UPDATE',
            'module' => 'FEEDBACK_LOOP',
            'record_id' => (string) $loop->id,
            'record_label' => $case->case_no,
            'old_data' => null,
            'new_data' => json_encode($new),
        ]);
    }
}
