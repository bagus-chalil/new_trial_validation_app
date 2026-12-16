<?php

namespace App\Services\Work;

use App\Http\Controllers\ValidationLineConfigurationController as LineConfig;
use App\Models\Improvement;
use App\Models\ImRevision;
use App\Models\ImSignoff;
use App\Models\Mixing;
use App\Models\Project;
use App\Models\Tooling;
use App\Models\Trial;
use App\Models\TrialDeleteRequest;
use App\Models\TrialLineConfigurationReport;
use App\Models\TrialReview;
use App\Models\User;
use App\Models\ValidationCaseLink;
use App\Models\ValidationPlan;
use App\Services\Projects\ToolingWorkflow;
use App\Services\Validation\RiskAssessmentAgenda;
use App\Support\MixingQueue;
use App\Support\ToolingOptions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

/**
 * One place that answers "what must this user do, and what is the user waiting
 * for?" across Trial, Mixing, Risk Assessment and Check Tooling. It only reads
 * and re-uses the rules that already guard the real actions (Policies, the
 * Mixing queue, Risk Assessment rules, the Tooling workflow), so the list can
 * never offer something the user could not actually do.
 *
 * Item shape (both lists):
 *  - key         unique, stable id of the item
 *  - doc         trial | mixing | risk | tooling | improvement | line | im | plan | delete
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
            ->merge(self::toolings($user))
            ->merge(self::projects($user))
            ->merge(self::improvements($user))
            ->merge(self::lineConfigs($user))
            ->merge(self::imRevisions($user))
            ->merge(self::plansToConfirm($user))
            ->merge(self::deleteRequestsToDecide($user));

        $waiting = collect()
            ->merge(self::ownTrials($user, ['In Review', 'Ready for Approval'], 'waiting'))
            ->merge(self::ownMixings($user, ['In Review', 'Ready for Approval'], 'waiting'))
            ->merge(self::ownPlans($user))
            ->merge(self::ownDeleteRequests($user));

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
     * @return array<string, int>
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
                    'project' => $todo->where('doc', 'project')->count(),
                    'improvement' => $todo->where('doc', 'improvement')->count(),
                    'line' => $todo->where('doc', 'line')->count(),
                    'im' => $todo->where('doc', 'im')->count(),
                    'plan' => $todo->where('doc', 'plan')->count(),
                    'delete' => $todo->where('doc', 'delete')->count(),
                ];
            });
        } catch (\Throwable) {
            return array_fill_keys(['todo', 'review', 'approve', 'revise', 'mixing', 'risk', 'tooling', 'project', 'improvement', 'line', 'im', 'plan', 'delete'], 0);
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
            ->where(function ($q) use ($user) {
                $q->where('approver_user_id', $user->id);
                if (\App\Models\LineConfigurationLane::isTrialApprover($user)) {
                    $q->orWhereNull('approver_user_id');
                }
            })
            ->orderBy('updated_at')
            ->get()
            ->filter(fn (Trial $t) => ! \App\Support\SelfApprovalGuard::isPreparerByEmail($user, $t->created_by))
            ->values()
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
        // Admin passes every card's rule, but filling cards is not an admin duty:
        // listing all of them would only bury the inbox.
        if ($user->isAdmin()) {
            return collect();
        }

        $items = collect();

        foreach (RiskAssessmentAgenda::waitingFor($user) as $row) {
            foreach ($row['waiting_me'] as $card) {
                $items->push(self::item(
                    key: 'risk-'.$row['case_id'].'-'.$card,
                    doc: 'risk',
                    action: $card === 'confirm' ? 'confirm' : 'fill',
                    label: (string) $row['journey_no'],
                    product: (string) $row['product_name'],
                    detail: $card === 'confirm' ? '' : (string) __('risk.depts.'.$card.'.name'),
                    url: route('journey.show', ['case' => $row['case_id'], 'tab' => 'qco']),
                    caseId: $row['case_id'],
                    since: null,
                ));
            }
        }

        return $items;
    }

    /**
     * Open projects the user is PIC of (the old Project Tracking "My Work").
     * Matched by the PIC account only; imported projects whose PIC never
     * matched an account stay out, they have no owner here.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private static function projects(User $user): Collection
    {
        return Project::query()
            ->whereNull('deleted_at')
            ->where('pic_user_id', $user->id)
            ->where('status', '!=', 'Completed')
            ->with(['stages' => fn ($q) => $q->whereNull('deleted_at')])
            ->orderBy('updated_at')
            ->get()
            ->map(function (Project $p) {
                $stage = $p->stages->first(fn ($s) => $s->status !== 'Completed');

                return self::item(
                    key: 'project-'.$p->id,
                    doc: 'project',
                    action: 'progress',
                    label: (string) $p->code,
                    product: (string) $p->name,
                    detail: implode(' · ', array_filter([
                        $p->status,
                        $p->progress.'%',
                        $stage?->name,
                    ])),
                    url: route('projects.show', $p->id),
                    caseId: null,
                    since: $p->updated_at,
                );
            });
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
     * Improvements PIE has not decided yet. Same rule as the review action.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private static function improvements(User $user): Collection
    {
        $gate = Gate::forUser($user);
        if (! $gate->allows('viewAny', Improvement::class)) {
            return collect();
        }

        return Improvement::query()
            ->whereNull('deleted_at')
            ->whereIn('status', ['Baru', 'Review PI'])
            ->orderBy('updated_at')
            ->get()
            ->filter(fn (Improvement $i) => $gate->allows('review', $i))
            ->map(fn (Improvement $i) => self::item(
                key: 'improvement-'.$i->id,
                doc: 'improvement',
                action: 'review',
                label: 'IMP-'.$i->id,
                product: (string) $i->title,
                detail: '',
                url: route('projects.improvements.show', $i->id),
                caseId: null,
                since: $i->updated_at ?? $i->submitted_at,
            ))
            ->values();
    }

    /**
     * Line Configuration reports waiting on the user, using the same status
     * and "who is awaited" rules as the Line Configuration list.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private static function lineConfigs(User $user): Collection
    {
        $reports = TrialLineConfigurationReport::query()
            ->where(fn ($q) => $q->where('is_locked', 0)->orWhereNull('is_locked'))
            ->orderBy('updated_at')
            ->get();
        if ($reports->isEmpty()) {
            return collect();
        }

        $trials = Trial::query()->whereNull('deleted_at')->whereIn('id', $reports->pluck('trial_id'))->get()->keyBy('id');

        $items = collect();
        foreach ($reports as $r) {
            $trial = $trials->get($r->trial_id);
            if ($trial === null) {
                continue;
            }
            $status = LineConfig::statusOf($r);
            $waitingOn = LineConfig::waitingOn($r, $status);
            if (! LineConfig::isWaitingOnUser($user, $r, $waitingOn, $trial)) {
                continue;
            }

            $items->push(self::item(
                key: 'line-'.$r->id,
                doc: 'line',
                action: match ($waitingOn) {
                    'checked_prod' => 'acknowledge',
                    'approved_pie' => 'approve',
                    default => $status === 'revision_required' ? 'revise' : 'continue',
                },
                label: (string) $trial->trial_code,
                product: (string) $trial->product_name,
                detail: '',
                url: route('trials.report.show', $trial->id).'#line-configuration',
                caseId: null,
                since: $r->updated_at,
            ));
        }

        return $items;
    }

    /**
     * IM revisions: QA review and "knowledge by" slots, the final approval and
     * revisions the user prepared that came back. Each uses the ImRevisionPolicy
     * ability that guards the real action.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private static function imRevisions(User $user): Collection
    {
        $gate = Gate::forUser($user);
        $items = collect();

        $revisions = ImRevision::query()
            ->whereIn('status', ['In Review', 'Ready for Approval', 'Need Revision'])
            ->with(['signoffs'])
            ->orderBy('updated_at')
            ->get();

        foreach ($revisions as $rev) {
            $action = null;
            if ($rev->status === 'Need Revision') {
                $action = (int) $rev->prepared_by_user_id === $user->id ? 'revise' : null;
            } elseif ($rev->status === 'Ready for Approval') {
                $action = $gate->allows('approve', $rev) ? 'approve' : null;
            }

            if ($action === null && $rev->status !== 'Need Revision' && $rev->status !== 'Ready for Approval') {
                foreach ($rev->signoffs as $s) {
                    /** @var ImSignoff $s */
                    if ($gate->allows('review', $s)) {
                        $action = 'review';
                        break;
                    }
                }
            }
            if ($action === null && in_array($rev->status, ['In Review', 'Ready for Approval'], true)) {
                foreach ($rev->signoffs as $s) {
                    if ($gate->allows('acknowledge', $s)) {
                        $action = 'acknowledge';
                        break;
                    }
                }
            }
            if ($action === null) {
                continue;
            }

            $items->push(self::item(
                key: 'im-'.$rev->id.'-'.$action,
                doc: 'im',
                action: $action,
                label: (string) $rev->im_number,
                product: (string) $rev->description,
                detail: '',
                url: route('validation.im-revisions.show', $rev->id),
                caseId: null,
                since: $rev->updated_at,
            ));
        }

        return $items;
    }

    /** @return Collection<int, array<string, mixed>> */
    private static function plansToConfirm(User $user): Collection
    {
        $gate = Gate::forUser($user);

        return ValidationPlan::query()
            ->whereNull('deleted_at')
            ->where('status', 'Requested')
            ->orderBy('updated_at')
            ->get()
            ->filter(fn (ValidationPlan $p) => $gate->allows('confirm', $p))
            ->map(fn (ValidationPlan $p) => self::item(
                key: 'plan-'.$p->id,
                doc: 'plan',
                action: 'confirm',
                label: $p->week_start->format('Y-m-d'),
                product: (string) $p->product_name,
                detail: (string) $p->requested_by_name,
                url: route('validation.plans.index'),
                caseId: $p->case_id,
                since: $p->updated_at ?? $p->created_at,
            ))
            ->values();
    }

    /** @return Collection<int, array<string, mixed>> */
    private static function ownPlans(User $user): Collection
    {
        return ValidationPlan::query()
            ->whereNull('deleted_at')
            ->where('status', 'Requested')
            ->where('requested_by_user_id', $user->id)
            ->orderBy('updated_at')
            ->get()
            ->map(fn (ValidationPlan $p) => self::item(
                key: 'plan-waiting-'.$p->id,
                doc: 'plan',
                action: 'waiting',
                label: $p->week_start->format('Y-m-d'),
                product: (string) $p->product_name,
                detail: 'PPIC',
                url: route('validation.plans.index'),
                caseId: $p->case_id,
                since: $p->updated_at ?? $p->created_at,
            ));
    }

    /** @return Collection<int, array<string, mixed>> */
    private static function deleteRequestsToDecide(User $user): Collection
    {
        if (! $user->isAdmin() || ! Schema::hasTable('vd_trial_delete_requests')) {
            return collect();
        }

        return self::deleteRequests(TrialDeleteRequest::query(), 'decide', '');
    }

    /** @return Collection<int, array<string, mixed>> */
    private static function ownDeleteRequests(User $user): Collection
    {
        if (! Schema::hasTable('vd_trial_delete_requests')) {
            return collect();
        }

        return self::deleteRequests(TrialDeleteRequest::query()->where('requested_by_user_id', $user->id), 'waiting', 'Admin');
    }

    /**
     * @param  Builder<TrialDeleteRequest>  $query
     * @return Collection<int, array<string, mixed>>
     */
    private static function deleteRequests($query, string $action, string $detail): Collection
    {
        $requests = $query->where('status', TrialDeleteRequest::PENDING)->orderBy('updated_at')->get();
        $trials = Trial::query()->whereNull('deleted_at')->whereIn('id', $requests->pluck('trial_id'))->get()->keyBy('id');

        return $requests
            ->filter(fn (TrialDeleteRequest $r) => $trials->has($r->trial_id))
            ->map(function (TrialDeleteRequest $r) use ($trials, $action, $detail) {
                $t = $trials->get($r->trial_id);

                return self::item(
                    key: 'delete-'.$action.'-'.$r->id,
                    doc: 'delete',
                    action: $action,
                    label: (string) $t?->trial_code,
                    product: (string) $t?->product_name,
                    detail: $detail !== '' ? $detail : (string) $r->requested_by_name,
                    url: route('trials.report.show', $r->trial_id),
                    caseId: null,
                    since: $r->updated_at ?? $r->created_at,
                );
            })
            ->values();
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
