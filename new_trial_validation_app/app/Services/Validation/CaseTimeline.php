<?php

namespace App\Services\Validation;

use App\Models\ImNumber;
use App\Models\ImRevision;
use App\Models\QcoNumber;
use App\Models\Tooling;
use App\Models\User;
use App\Models\ValidationAssessment;
use App\Models\ValidationCase;
use App\Models\ValidationCaseLink;
use App\Models\ValidationPlan;
use Illuminate\Support\Facades\Schema;

/**
 * One chronological list across every module touching a Case (Tahap 9,
 * Product Journey penuh): Assessment, weekly plan, Check Tooling, Trial
 * attempts (with Line Configuration status), Mixing, QCO, IM, and the IPC
 * batches with their Run ID and IM outcome. Read-only; the list is a view over
 * what the other pages already show, so each event links to its own page.
 *
 * An event is `['kind', 'date', 'title', 'detail', 'status', 'href']`; `date`
 * and `href` may be null (an undated event sorts after the dated ones).
 */
final class CaseTimeline
{
    private const ORDER = ['assessment' => 1, 'plan' => 2, 'tooling' => 3, 'trial' => 4, 'mixing' => 5, 'qco' => 6, 'im' => 7, 'ipc' => 8];

    /**
     * @param  array<int, array<string, mixed>>  $attempts  CaseJourney::build()['attempts']
     * @param  array<int, array<string, mixed>>  $mixings  CaseJourney::mixings()
     * @param  array{available: bool, batches: array<int, array<string, mixed>>}  $ipc  IpcBatchLookup::forCase()
     * @return list<array{kind: string, date: string|null, title: string, detail: string|null, status: string|null, href: string|null}>
     */
    public function build(ValidationCase $case, array $attempts, array $mixings, array $ipc, User $user): array
    {
        $events = [
            ...$this->pie($case),
            ...$this->trialEvents($attempts),
            ...$this->mixingEvents($mixings),
            ...$this->numbers($case, $user),
            ...$this->ipcEvents($ipc['batches']),
        ];

        usort($events, function (array $a, array $b) {
            return [$a['date'] === null ? 1 : 0, (string) $a['date'], self::ORDER[$a['kind']] ?? 99]
                <=> [$b['date'] === null ? 1 : 0, (string) $b['date'], self::ORDER[$b['kind']] ?? 99];
        });

        return $events;
    }

    /**
     * @param  array<int, array<string, mixed>>  $attempts
     * @return list<array{kind: string, date: string|null, title: string, detail: string|null, status: string|null, href: string|null}>
     */
    private function trialEvents(array $attempts): array
    {
        $events = [];
        foreach ($attempts as $a) {
            $parts = [];
            if ($a['has_not_ok']) {
                $parts[] = 'NOT OK';
            }
            if ($a['line_config']) {
                $parts[] = 'Line Configuration: '.$a['line_config'];
            }
            $events[] = $this->event('trial', $a['validation_date'] ?? $a['created_at'], '#'.$a['attempt_no'].' '.$a['trial_code'], $parts === [] ? null : implode(' · ', $parts), (string) $a['result'], route('trials.report.show', $a['id'], false));
        }

        return $events;
    }

    /**
     * @param  array<int, array<string, mixed>>  $mixings
     * @return list<array{kind: string, date: string|null, title: string, detail: string|null, status: string|null, href: string|null}>
     */
    private function mixingEvents(array $mixings): array
    {
        $events = [];
        foreach ($mixings as $m) {
            $events[] = $this->event('mixing', $m['mixing_date'], (string) $m['mixing_code'], $m['batch_no'] ? 'Batch '.$m['batch_no'] : null, (string) $m['progress_status'], route('mixings.show', $m['id'], false));
        }

        return $events;
    }

    /**
     * @param  array<int, array<string, mixed>>  $batches
     * @return list<array{kind: string, date: string|null, title: string, detail: string|null, status: string|null, href: string|null}>
     */
    private function ipcEvents(array $batches): array
    {
        $events = [];
        foreach ($batches as $b) {
            $outcomes = array_column($b['im_outcomes'] ?? [], 'outcome');
            $parts = array_filter([
                $b['run_id'] ?? null,
                ! empty($b['fg_batch_no']) ? 'FG batch '.$b['fg_batch_no'] : null,
                ! empty($b['im_snapshot']) ? $b['im_snapshot']['im_number'].' rev '.$b['im_snapshot']['revision_no'] : null,
                $this->worstOutcome($outcomes) !== null ? 'IM: '.$this->worstOutcome($outcomes) : null,
            ]);
            $events[] = $this->event('ipc', $b['created_at'], (string) $b['no_batch'], $parts === [] ? null : implode(' · ', $parts), (string) $b['stage'], null);
        }

        return $events;
    }

    /** @param  array<int, mixed>  $outcomes */
    private function worstOutcome(array $outcomes): ?string
    {
        if (in_array('FAIL', $outcomes, true)) {
            return 'FAIL';
        }

        if (in_array('REVIEW', $outcomes, true)) {
            return 'REVIEW';
        }

        return $outcomes === [] ? null : 'PASS';
    }

    /**
     * @return list<array{kind: string, date: string|null, title: string, detail: string|null, status: string|null, href: string|null}>
     */
    private function pie(ValidationCase $case): array
    {
        $events = [];

        if (Schema::hasTable('vd_assessments')) {
            $assessment = ValidationAssessment::query()->whereNull('deleted_at')->where('case_id', $case->id)->first();
            if ($assessment !== null) {
                $events[] = $this->event('assessment', ($assessment->receive_date ?? $assessment->created_at)?->toDateString(), $assessment->client ?: $case->case_no, null, (string) $assessment->risk_level, route('validation.assessments.index', [], false));
            }
        }

        if (Schema::hasTable('vd_validation_plans')) {
            foreach (ValidationPlan::query()->whereNull('deleted_at')->where('case_id', $case->id)->get() as $plan) {
                $events[] = $this->event('plan', $plan->week_start->toDateString(), $case->case_no, null, $plan->status, route('validation.plans.index', [], false));
            }
        }

        $toolingIds = ValidationCaseLink::query()->where('case_id', $case->id)->where('kind', 'tooling')->pluck('ref_id');
        foreach (Tooling::query()->whereNull('deleted_at')->whereIn('id', $toolingIds)->get() as $tooling) {
            $events[] = $this->event('tooling', $tooling->created_at?->toDateString(), $tooling->npd_no ?: 'Check Tooling', null, $tooling->status, route('projects.toolings.show', $tooling->id, false));
        }

        return $events;
    }

    /**
     * @return list<array{kind: string, date: string|null, title: string, detail: string|null, status: string|null, href: string|null}>
     */
    private function numbers(ValidationCase $case, User $user): array
    {
        if (! Schema::hasTable('vd_qco_numbers') || ! Schema::hasTable('vd_im_numbers')) {
            return [];
        }

        $links = ValidationCaseLink::query()->where('case_id', $case->id)->whereIn('kind', ['qco', 'im'])->get();
        $events = [];

        foreach (QcoNumber::query()->whereIn('number', $links->where('kind', 'qco')->pluck('ref_key'))->get() as $qco) {
            $events[] = $this->event('qco', $qco->created_at?->toDateString(), $qco->number, null, $qco->status, route('validation.qco.index', [], false));
        }

        $imNumbers = $links->where('kind', 'im')->pluck('ref_key');
        $revisions = Schema::hasTable('vd_im_revisions')
            ? ImRevision::query()->whereIn('im_number', $imNumbers)->get()->keyBy('im_number')
            : collect();

        foreach (ImNumber::query()->whereIn('number', $imNumbers)->get() as $im) {
            $rev = $revisions->get($im->number);
            // Draft / review revisions are QA-only (ImRevisionPolicy::view).
            if ($rev !== null && ! in_array($rev->status, ['Effective', 'Superseded'], true) && ! ValidationRoles::isQa($user)) {
                $rev = null;
            }
            $events[] = $rev === null
                ? $this->event('im', $im->created_at?->toDateString(), $im->number, null, $im->status, route('validation.im.index', [], false))
                : $this->event('im', ($rev->effective_at ?? $rev->issue_date ?? $im->created_at)?->toDateString(), $im->number, 'rev '.$rev->revision_no, $rev->status, route('validation.im-revisions.show', $rev->id, false));
        }

        return $events;
    }

    /**
     * @return array{kind: string, date: string|null, title: string, detail: string|null, status: string|null, href: string|null}
     */
    private function event(string $kind, ?string $date, string $title, ?string $detail, ?string $status, ?string $href): array
    {
        return ['kind' => $kind, 'date' => $date, 'title' => $title, 'detail' => $detail, 'status' => $status, 'href' => $href];
    }
}
