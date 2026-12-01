<?php

namespace App\Services\Validation;

use App\Models\Trial;
use App\Models\TrialResult;
use App\Models\ValidationCase;
use App\Models\ValidationCaseLink;
use App\Models\ValidationClientDecision;

/**
 * "Pass with Client Approval / Re-trial (improve next batch)": Approved trials
 * with an internal NOT OK that the client accepted with an STD, approval or
 * statement letter. Derived on the fly; the Dashboard counts them as Pass.
 */
final class ImproveNextBatchList
{
    /**
     * @param  array{q?: string, from?: string, to?: string, product_type?: string}  $filters
     * @return list<array<string, mixed>>
     */
    public function rows(array $filters = []): array
    {
        $productType = $filters['product_type'] ?? '';
        $q = $filters['q'] ?? '';
        $from = $filters['from'] ?? '';
        $to = $filters['to'] ?? '';

        $decisions = ValidationClientDecision::query()->where('decision', TrialOutcome::CLIENT_OK)->pluck('trial_id')->all();
        if ($decisions === []) {
            return [];
        }

        $notOk = TrialResult::query()->whereIn('trial_id', $decisions)->where('decision', 'NOT OK')->distinct()->pluck('trial_id')->flip();

        $trials = Trial::query()
            ->whereNull('deleted_at')
            ->whereIn('id', $decisions)
            ->where('progress_status', 'Approved')
            ->when($productType !== '', fn ($w) => $w->where('product_type', $productType))
            ->when($q !== '', function ($w) use ($q) {
                $like = '%'.addcslashes($q, '%_\\').'%';
                $w->where(fn ($w) => $w->where('trial_code', 'like', $like)->orWhere('product_name', 'like', $like)->orWhere('finish_good_code', 'like', $like));
            })
            ->when($from !== '', fn ($w) => $w->whereDate('approved_at', '>=', $from))
            ->when($to !== '', fn ($w) => $w->whereDate('approved_at', '<=', $to))
            ->orderByDesc('approved_at')
            ->get()
            ->filter(fn (Trial $t) => $notOk->has($t->id));

        $links = ValidationCaseLink::query()->where('kind', 'trial')->whereIn('ref_id', $trials->pluck('id'))->pluck('case_id', 'ref_id');
        $cases = ValidationCase::query()->whereIn('id', $links->values())->pluck('case_no', 'id');
        $decisionRows = ValidationClientDecision::query()->whereIn('trial_id', $trials->pluck('id'))->get()->keyBy('trial_id');

        $out = [];
        foreach ($trials as $t) {
            $out[] = [
                'trial_id' => $t->id,
                'trial_code' => $t->trial_code,
                'product_name' => $t->product_name,
                'finish_good_code' => $t->finish_good_code,
                'product_type' => $t->product_type,
                'approved_at' => $t->approved_at?->toDateString(),
                'case_id' => $links[$t->id] ?? null,
                'case_no' => isset($links[$t->id]) ? ($cases[$links[$t->id]] ?? null) : null,
                'client_note' => $decisionRows->get($t->id)?->note,
                'result' => TrialOutcome::PASS_CLIENT,
            ];
        }

        return $out;
    }
}
