<?php

namespace App\Http\Controllers;

use App\Models\LineConfigurationLane;
use App\Models\Trial;
use App\Models\TrialLineConfigurationReport;
use App\Models\User;
use App\Services\Validation\CaseToolingCodes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tahap 8b: Line Configuration documents by status. The dashboard status
 * boxes link here; each row opens the trial's report where the action
 * (fill, acknowledge, approve) is taken.
 *
 * Piloting feedback 2026-12 (item 14): every row says who it waits on, and
 * a "Waiting on me" tab lists only what the signed-in user has to act on.
 */
class ValidationLineConfigurationController extends Controller
{
    public const STATUSES = ['draft', 'in_review', 'awaiting_approval', 'done', 'revision_required'];

    /** Tab that lists only the documents waiting on the signed-in user. */
    public const WAITING_ON_ME = 'waiting_on_me';

    public static function statusOf(TrialLineConfigurationReport $r): string
    {
        return match (true) {
            $r->submitted_at === null => 'draft',
            (bool) $r->return_prod => 'revision_required',
            $r->checked_prod && $r->approved_pie => 'done',
            (bool) $r->checked_prod => 'awaiting_approval',
            default => 'in_review',
        };
    }

    /**
     * Who the document waits on: 'maker' (fill / revise and submit),
     * 'checked_prod' (PROD acknowledge), 'approved_pie' (PIE Leader approve)
     * or null when nothing is pending. A locked row is an older, superseded
     * version, so it waits on nobody.
     */
    public static function waitingOn(TrialLineConfigurationReport $r, string $status): ?string
    {
        if ($r->is_locked) {
            return null;
        }

        return match ($status) {
            'draft', 'revision_required' => 'maker',
            'in_review' => 'checked_prod',
            'awaiting_approval' => 'approved_pie',
            default => null,
        };
    }

    public static function isWaitingOnUser(User $user, TrialLineConfigurationReport $r, ?string $waitingOn, Trial $trial): bool
    {
        return match ($waitingOn) {
            'checked_prod' => Gate::forUser($user)->allows('checkProd', $r),
            'approved_pie' => Gate::forUser($user)->allows('approvePie', $r),
            'maker' => ($r->updated_by_user_id !== null && (int) $r->updated_by_user_id === $user->id)
                || strtolower(trim((string) $trial->created_by)) === strtolower(trim($user->email)),
            default => false,
        };
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        $status = $request->query('status');
        $status = in_array($status, [...self::STATUSES, self::WAITING_ON_ME], true) ? $status : null;

        // Only the current version of each report: a returned version is locked
        // and replaced by a new one, so counting it would keep it "Revision Required".
        $reports = TrialLineConfigurationReport::query()
            ->where(fn ($q) => $q->where('is_locked', 0)->orWhereNull('is_locked'))
            ->orderByDesc('id')
            ->get();

        $trials = Trial::query()->whereNull('deleted_at')
            ->whereIn('id', $reports->pluck('trial_id'))
            ->get(['id', 'trial_code', 'product_name', 'finish_good_code', 'progress_status', 'created_by'])
            ->keyBy('id');

        $counts = array_fill_keys([...self::STATUSES, self::WAITING_ON_ME], 0);
        $rows = [];
        foreach ($reports as $r) {
            $trial = $trials->get($r->trial_id);
            if ($trial === null) {
                continue;
            }
            $s = self::statusOf($r);
            $waitingOn = self::waitingOn($r, $s);
            $mine = self::isWaitingOnUser($user, $r, $waitingOn, $trial);
            $counts[$s]++;
            if ($mine) {
                $counts[self::WAITING_ON_ME]++;
            }
            $hidden = $status === self::WAITING_ON_ME ? ! $mine : ($status !== null && $s !== $status);
            if ($hidden) {
                continue;
            }
            $rows[] = [
                'trial_id' => $trial->id,
                'trial_code' => $trial->trial_code,
                'product_name' => $trial->product_name,
                'fg_code' => $trial->finish_good_code,
                'trial_status' => $trial->progress_status,
                'status' => $s,
                'version' => $r->version,
                'report_date' => $r->report_date?->toDateString(),
                'tooling_codes' => CaseToolingCodes::forTrial($trial->id),
                'waiting_on' => $waitingOn,
                'waiting_on_me' => $mine,
            ];
        }

        return Inertia::render('validation/line-configuration/index', [
            'rows' => $rows,
            'counts' => $counts,
            'status' => $status,
            'lanes' => LineConfigurationLane::labels(),
        ]);
    }
}
