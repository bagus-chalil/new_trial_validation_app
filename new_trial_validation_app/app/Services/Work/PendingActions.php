<?php

namespace App\Services\Work;

use App\Models\Mixing;
use App\Models\Tooling;
use App\Models\Trial;
use App\Models\TrialReview;
use App\Models\User;
use App\Models\ValidationCaseLink;
use App\Services\Projects\ToolingWorkflow;
use App\Services\Validation\RiskAssessmentAgenda;
use App\Support\MixingQueue;
use App\Support\ToolingOptions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * One place that answers "what must this user do, and what is the user waiting
 * for?" across Trial, Mixing, Risk Assessment and Check Tooling. It only reads
 * and re-uses the rules that already guard the real actions (Policies, the
 * Mixing queue, Risk Assessment rules, the Tooling workflow), so the list can
 * never offer something the user could not actually do.
 *
 * Item shape (both lists):
 *  - key         unique, stable id of the item
 *  - doc         trial | mixing | risk | tooling
 *  - action      review | approve | revise | continue | fill | confirm | sign_* ...
 *                (waiting items use `waiting`)
 *  - label       document number shown to the user
 *  - product     product name (may be empty)
 *  - detail      extra context (department, card, tooling step, who is awaited)
 *  - url         page where the action is done
 *  - journey_url the Product Journey of the document, when it has one
 *  - since       ISO timestamp the item has been waiting since
 *  - days        whole days since then
 */
final class PendingActions
{
    /**
     * @return array{todo: array<int, array<string, mixed>>, waiting: array<int, array<string, mixed>>}
     */
    public static function for(User $user): array
    {
        $todo = collect()
            ->merge(self::trialReviews($user))
            ->merge(self::trialApprovals($user))
            ->merge(self::ownTrials($user, 'Need Revision', 'revise'))
            ->merge(self::ownTrials($user, 'Draft', 'continue'))
            ->merge(self::mixingQueue($user))
            ->merge(self::ownMixings($user, ['Need Revision'], 'revise'))
            ->merge(self::ownMixings($user, ['Draft'], 'continue'))
            ->merge(self::riskCards($user))
            ->merge(self::toolings($user));

        $waiting = collect()
            ->merge(self::ownTrials($user, ['In Review', 'Ready for Approval'], 'waiting'))
            ->merge(self::ownMixings($user, ['In Review', 'Ready for Approval'], 'waiting'));

        $todo = self::withTrialJourneys($todo);
        $waiting = self::withTrialJourneys($waiting);

        return [
            // Longest waiting first, so nothing gets buried.
            'todo' => $todo->sortBy(fn (array $i) => $i['since'] ?? '9999')->values()->all(),
            'waiting' => $waiting->sortBy(fn (array $i) => $i['since'] ?? '9999')->values()->all(),
        ];
    }

    /**
     * Small per-user numbers for the sidebar badges, kept for a minute so that
     * every page view does not rebuild the whole list. A failure never breaks a
     * page: the badges just disappear.
     *
     * @return array{todo: int, review: int, approve: int, revise: int, mixing: int, risk: int, tooling: int}
     */
    public static function counts(User $user): array
    {
        try {
            return Cache::remember('pending-actions-counts:'.$user->id, 60, function () use ($user) {
                $todo = collect(self::for($user)['todo']);
                $trial = fn (string $action) => $todo->where('doc', 'trial')->where('action', $action)->count();

                return [
                    'todo' => $todo->count(),
                    'review' => $trial('review'),
                    'approve' => $trial('approve'),
                    'revise' => $trial('revise'),
                    'mixing' => $todo->where('doc', 'mixing')->count(),
                    'risk' => $todo->where('doc', 'risk')->count(),
                    'tooling' => $todo->where('doc', 'tooling')->count(),
                ];
            });
        } catch (\Throwable) {
            return ['todo' => 0, 'review' => 0, 'approve' => 0, 'revise' => 0, 'mixing' => 0, 'risk' => 0, 'tooling' => 0];
        }
    }

    /**
     * Trials reach their Journey through vd_case_links (kind trial); one query
     * for the whole list.
     *
     * @param  Collection<int, array<string, mixed>>  $items
     * @return Collection<int, array<string, mixed>>
     */
    private static function withTrialJourneys(Collection $items): Collection
    {
        $ids = $items->where('doc', 'trial')->pluck('ref_id')->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return $items;
        }

        $cases = ValidationCaseLink::query()->where('kind', 'trial')->whereIn('ref_id', $ids)->pluck('case_id', 'ref_id');

        $out = collect();
        foreach ($items as $item) {
            $caseId = $item['doc'] === 'trial' ? $cases->get($item['ref_id']) : null;
            if ($caseId) {
                $item['journey_url'] = route('journey.show', (int) $caseId);
            }
            $out->push($item);
        }

        return $out;
    }

    /** @return Collection<int, array<string, mixed>> */
    private static function trialReviews(User $user): Collection
    {
        if (! $user->isReviewer()) {
            return collect();
        }

        $rows = TrialReview::query()
            ->join('trials_header as h', 'h.id', '=', 'trials_review.trial_id')
            ->where('h.progress_status', 'In Review')
            ->whereNull('h.deleted_at')
            ->whereRaw('trials_review.review_round = h.revision_no + 1')
            ->where('trials_review.status', 'Pending')
            ->visibleToReviewer($user)
            ->orderBy('h.updated_at')
            ->get(['trials_review.id', 'trials_review.department', 'h.id as trial_id', 'h.trial_code', 'h.product_name', 'h.updated_at']);

        return $rows
            ->map(fn ($r) => self::item(
                key: 'trial-review-'.$r->id,
                doc: 'trial',
                action: 'review',
                label: (string) $r->getAttribute('trial_code'),
                product: (string) $r->getAttribute('product_name'),
                detail: (string) $r->department,
                url: route('trials.report.show', (int) $r->getAttribute('trial_id')),
                caseId: null,
                refId: (int) $r->getAttribute('trial_id'),
                since: $r->getAttribute('updated_at'),
            ));
    }

    /** @return Collection<int, array<string, mixed>> */
    private static function trialApprovals(User $user): Collection
    {
        if (! $user->canApproveTrials()) {
            return collect();
        }

        return Trial::query()
            ->whereNull('deleted_at')
            ->where('progress_status', 'Ready for Approval')
            ->where('approver_user_id', $user->id)
            ->orderBy('updated_at')
            ->get()
            ->map(fn (Trial $t) => self::trialItem($t, 'approve', 'trial-approve-'.$t->id));
    }

    /**
     * The user's own trials in the given status(es).
     *
     * @param  string|list<string>  $status
     * @return Collection<int, array<string, mixed>>
     */
    private static function ownTrials(User $user, string|array $status, string $action): Collection
    {
        return Trial::query()
            ->whereNull('deleted_at')
            ->whereRaw('LOWER(TRIM(created_by)) = ?', [strtolower(trim($user->email))])
            ->whereIn('progress_status', (array) $status)
            ->orderBy('updated_at')
            ->get()
            ->map(fn (Trial $t) => self::trialItem($t, $action, 'trial-'.$action.'-'.$t->id));
    }

    /** @return array<string, mixed> */
    private static function trialItem(Trial $t, string $action, string $key): array
    {
        $own = in_array($action, ['revise', 'continue'], true);

        return self::item(
            key: $key,
            doc: 'trial',
            action: $action,
            label: (string) $t->trial_code,
            product: (string) $t->product_name,
            detail: $action === 'waiting' ? (string) $t->pending_with : '',
            // The owner fixes a Draft / Need Revision trial in the wizard; every
            // other action (and the waiting list) opens the trial report.
            url: $own ? route('trials.edit', $t->id) : route('trials.report.show', $t->id),
            caseId: null,
            refId: $t->id,
            since: $t->updated_at,
        );
    }

    /** @return Collection<int, array<string, mixed>> */
    private static function mixingQueue(User $user): Collection
    {
        $reviews = collect(MixingQueue::forReview($user))->map(fn ($r) => $r + ['__action' => 'review']);
        $approvals = collect(MixingQueue::forApproval($user))->map(fn ($r) => $r + ['__action' => 'approve']);
        $rows = $reviews->merge($approvals);

        if ($rows->isEmpty()) {
            return collect();
        }

        $mixings = Mixing::query()->whereIn('id', $rows->pluck('id'))->get()->keyBy('id');

        return $rows->map(function (array $row) use ($mixings) {
            $m = $mixings->get($row['id']);

            return self::item(
                key: 'mixing-'.$row['__action'].'-'.$row['id'],
                doc: 'mixing',
                action: $row['__action'],
                label: (string) $row['mixing_code'],
                product: (string) $row['product_name'],
                detail: '',
                url: route('mixings.show', $row['id']),
                caseId: $m?->case_id,
                since: $m?->updated_at,
            );
        });
    }

    /**
     * @param  list<string>  $status
     * @return Collection<int, array<string, mixed>>
     */
    private static function ownMixings(User $user, array $status, string $action): Collection
    {
        return Mixing::query()
            ->whereNull('deleted_at')
            ->whereRaw('LOWER(TRIM(created_by)) = ?', [strtolower(trim($user->email))])
            ->whereIn('progress_status', $status)
            ->orderBy('updated_at')
            ->get()
            ->map(fn (Mixing $m) => self::item(
                key: 'mixing-'.$action.'-'.$m->id,
                doc: 'mixing',
                action: $action,
                label: (string) $m->mixing_code,
                product: (string) $m->product_name,
                detail: $action === 'waiting' ? (string) $m->pending_with : '',
                url: in_array($action, ['revise', 'continue'], true) ? route('mixings.edit', $m->id) : route('mixings.show', $m->id),
                caseId: $m->case_id,
                since: $m->updated_at,
            ));
    }

    /** @return Collection<int, array<string, mixed>> */
    private static function riskCards(User $user): Collection
    {
        $items = collect();

        foreach (RiskAssessmentAgenda::waitingFor($user) as $row) {
            foreach ($row['waiting_me'] as $card) {
                $items->push(self::item(
                    key: 'risk-'.$row['case_id'].'-'.$card,
                    doc: 'risk',
                    action: $card === 'confirm' ? 'confirm' : 'fill',
                    label: (string) $row['journey_no'],
                    product: (string) $row['product_name'],
                    detail: $card === 'confirm' ? '' : (string) $card,
                    url: route('journey.show', ['case' => $row['case_id'], 'tab' => 'qco']),
                    caseId: $row['case_id'],
                    since: null,
                ));
            }
        }

        return $items;
    }

    /** @return Collection<int, array<string, mixed>> */
    private static function toolings(User $user): Collection
    {
        return Tooling::query()
            ->visibleTo($user)
            ->whereNull('deleted_at')
            ->whereNotIn('status', ToolingOptions::FINAL_STATUSES)
            ->with('approvals')
            ->orderBy('updated_at')
            ->get()
            ->map(fn (Tooling $t) => [$t, ToolingWorkflow::pendingActionFor($t, $user)])
            ->filter(fn (array $pair) => $pair[1] !== null)
            ->map(fn (array $pair) => self::item(
                key: 'tooling-'.$pair[0]->id,
                doc: 'tooling',
                action: $pair[1],
                label: (string) $pair[0]->npd_no,
                product: (string) $pair[0]->product_name,
                detail: '',
                url: route('projects.toolings.show', $pair[0]->id),
                caseId: null,
                since: $pair[0]->updated_at,
            ));
    }

    /**
     * @return array<string, mixed>
     */
    private static function item(
        string $key,
        string $doc,
        string $action,
        string $label,
        string $product,
        string $detail,
        string $url,
        mixed $caseId,
        mixed $since,
        ?int $refId = null,
    ): array {
        $since = $since === null || $since === '' ? null : Carbon::parse($since);

        return [
            'key' => $key,
            'ref_id' => $refId,
            'doc' => $doc,
            'action' => $action,
            'label' => $label,
            'product' => $product,
            'detail' => $detail,
            'url' => $url,
            'journey_url' => $caseId ? route('journey.show', (int) $caseId) : null,
            'since' => $since?->toIso8601String(),
            'days' => $since === null ? null : (int) $since->diffInDays(now(), true),
        ];
    }
}
