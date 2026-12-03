<?php

namespace App\Http\Controllers;

use App\Models\Trial;
use App\Models\TrialLineConfigurationReport;
use App\Services\Validation\CaseToolingCodes;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tahap 8b: Line Configuration documents by status. The dashboard status
 * boxes link here; each row opens the trial's report where the action
 * (fill, acknowledge, approve) is taken.
 */
class ValidationLineConfigurationController extends Controller
{
    public const STATUSES = ['draft', 'in_review', 'awaiting_approval', 'done', 'revision_required'];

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

    public function index(Request $request): Response
    {
        $status = $request->query('status');
        $status = in_array($status, self::STATUSES, true) ? $status : null;

        $reports = TrialLineConfigurationReport::query()
            ->orderByDesc('id')
            ->get();

        $trials = Trial::query()->whereNull('deleted_at')
            ->whereIn('id', $reports->pluck('trial_id'))
            ->get(['id', 'trial_code', 'product_name', 'finish_good_code', 'progress_status'])
            ->keyBy('id');

        $counts = array_fill_keys(self::STATUSES, 0);
        $rows = [];
        foreach ($reports as $r) {
            $trial = $trials->get($r->trial_id);
            if ($trial === null) {
                continue;
            }
            $s = self::statusOf($r);
            $counts[$s]++;
            if ($status !== null && $s !== $status) {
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
            ];
        }

        return Inertia::render('validation/line-configuration/index', [
            'rows' => $rows,
            'counts' => $counts,
            'status' => $status,
        ]);
    }
}
