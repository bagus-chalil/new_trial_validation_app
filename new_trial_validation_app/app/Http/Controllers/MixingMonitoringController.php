<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Mixing;
use App\Models\User;
use App\Services\Validation\ValidationRoles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Piloting feedback #16: "1st Batch Mixing Activity". A table of every 1st
 * batch mixing with the RNI follow-up (result, batch record change and its
 * progress), two weekly charts and a yearly batch record monitoring table.
 * Only the follow-up columns are written here; the validation itself stays
 * in MixingController / MixingStepController.
 */
class MixingMonitoringController extends Controller
{
    public function index(Request $request): Response
    {
        $ready = Schema::hasColumn('vd_mixings', 'first_batch_result');
        $year = (int) $request->query('year', Carbon::now()->year);
        $user = $request->user();

        $rows = collect();
        $years = [Carbon::now()->year];

        if ($ready) {
            $base = Mixing::query()
                ->whereNull('deleted_at')
                ->where('mixing_type', 'first_batch')
                ->where('progress_status', '!=', 'Draft');

            $years = (clone $base)->whereNotNull('mixing_date')->get(['mixing_date'])
                ->toBase()
                ->map(fn (Mixing $m) => $m->mixing_date->year)
                ->push(Carbon::now()->year)->unique()->sortDesc()->values()->all();

            $rows = (clone $base)
                ->whereYear('mixing_date', $year)
                ->orderBy('mixing_date')->orderBy('id')
                ->get();
        }

        return Inertia::render('mixing/monitoring', [
            'ready' => $ready,
            'year' => $year,
            'years' => $years,
            'canUpdate' => $this->canFollowUp($user),
            'results' => Mixing::FIRST_BATCH_RESULTS,
            'brChanges' => Mixing::BR_CHANGES,
            'brActions' => Mixing::BR_ACTIONS,
            'rows' => $rows->map(fn (Mixing $m) => [
                'id' => $m->id,
                'mixing_code' => $m->mixing_code,
                'product_name' => $m->product_name,
                'batch_no' => $m->batch_no,
                'mixing_date' => $m->mixing_date?->toDateString(),
                'week' => $m->mixing_date ? (int) $m->mixing_date->format('W') : null,
                'progress_status' => $m->progress_status,
                'first_batch_result' => $m->first_batch_result,
                'br_change' => $m->br_change,
                'br_action_status' => $m->br_action_status,
                'br_action_done_date' => $m->br_action_done_date?->toDateString(),
                'updated_by' => $m->first_batch_updated_by,
            ])->values(),
            'weekly' => $this->weekly($rows),
            'yearly' => $this->yearly($ready),
        ]);
    }

    /** PIE and RNI both record the 1st batch follow-up. */
    private function canFollowUp(User $user): bool
    {
        return ! $user->isViewer() && (ValidationRoles::isRni($user) || ValidationRoles::isPie($user));
    }

    public function update(Request $request, int $mixing): RedirectResponse
    {
        abort_unless($this->canFollowUp($request->user()), 403);

        $record = Mixing::query()->whereNull('deleted_at')->findOrFail($mixing);
        abort_if($record->progress_status === 'Draft', 403);

        $data = $request->validate([
            'first_batch_result' => ['nullable', Rule::in(Mixing::FIRST_BATCH_RESULTS)],
            'br_change' => ['nullable', Rule::in(Mixing::BR_CHANGES)],
            'br_action_status' => ['nullable', Rule::in(Mixing::BR_ACTIONS)],
            'br_action_done_date' => ['nullable', 'date'],
        ]);

        // "No change" has no action to follow up; a "Done" action needs its date.
        if (($data['br_change'] ?? null) !== 'Change') {
            $data['br_action_status'] = null;
            $data['br_action_done_date'] = null;
        } elseif (($data['br_action_status'] ?? null) === 'Done') {
            $data['br_action_done_date'] ??= Carbon::now()->toDateString();
        } else {
            $data['br_action_done_date'] = null;
        }

        $record->forceFill($data + [
            'first_batch_updated_by' => $request->user()->name,
            'first_batch_updated_at' => Carbon::now(),
        ])->save();

        ActivityLog::query()->create([
            'user_id' => $request->user()->id,
            'user_name' => $request->user()->name,
            'user_role' => $request->user()->role,
            'module' => 'MIXING',
            'action' => 'FIRST_BATCH_FOLLOWUP',
            'record_id' => (string) $record->id,
            'record_label' => $record->mixing_code,
            'new_data' => json_encode($data),
        ]);

        return back();
    }

    /**
     * @param  Collection<int, Mixing>  $rows
     * @return array<int, array<string, int|string>>
     */
    private function weekly($rows): array
    {
        return $rows->filter(fn (Mixing $m) => $m->mixing_date !== null)
            ->groupBy(fn (Mixing $m) => (int) $m->mixing_date->format('W'))
            ->sortKeys()
            ->map(fn ($g, $week) => ['week' => 'W'.$week, ...$this->counts($g)])
            ->values()->all();
    }

    /** @return array<int, array<string, int|string>> */
    private function yearly(bool $ready): array
    {
        if (! $ready) {
            return [];
        }

        return Mixing::query()->whereNull('deleted_at')
            ->where('mixing_type', 'first_batch')->where('progress_status', '!=', 'Draft')
            ->whereNotNull('mixing_date')->get()
            ->groupBy(fn (Mixing $m) => $m->mixing_date->year)
            ->sortKeysDesc()
            ->map(fn ($g, $y) => ['year' => $y, ...$this->counts($g)])
            ->values()->all();
    }

    /**
     * @param  Collection<int, Mixing>  $g
     * @return array<string, int>
     */
    private function counts($g): array
    {
        $change = $g->where('br_change', 'Change');
        $done = $change->where('br_action_status', 'Done')->count();
        $changeTotal = $change->count();

        return [
            'executed' => $g->count(),
            'pass' => $g->where('first_batch_result', 'Pass')->count(),
            'fail' => $g->where('first_batch_result', 'Fail')->count(),
            'remix' => $g->where('first_batch_result', 'Re-mix')->count(),
            'no_change' => $g->where('br_change', 'No change')->count(),
            'change' => $changeTotal,
            'done' => $done,
            'in_progress' => $changeTotal - $done,
            'percent_done' => $changeTotal > 0 ? (int) round($done / $changeTotal * 100) : 0,
        ];
    }
}
