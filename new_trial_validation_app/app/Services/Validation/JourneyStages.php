<?php

namespace App\Services\Validation;

/**
 * The five stages of a Product Journey (QCO [form + Formula & NPD Confirmation
 * + Risk Assessment] -> Trial Validation -> Instruksi Mutu -> IPC -> Quality
 * Surveillance), derived read-only from what is already recorded on the Case.
 * The Journey Overview tab in front of them is frontend only.
 * Status per stage: done | active | action (the next thing to do) | todo.
 */
class JourneyStages
{
    public const KEYS = ['qco', 'trial', 'im', 'ipc', 'surveillance'];

    /**
     * @param  array<string, mixed>  $d  keys: qcoForm, assessment, riskAssessment, plans, toolings, projects, attempts, summary, numbers, ipc, feedbackLoops, improvements
     * @return list<array<string, mixed>>
     */
    public function build(array $d): array
    {
        $assessment = $d['assessment'] ?? null;
        $prep = count($d['plans'] ?? []) + count($d['toolings'] ?? []) + count($d['projects'] ?? []);
        $attempts = (int) ($d['summary']['total'] ?? count($d['attempts'] ?? []));
        $lastResult = $d['summary']['last_result'] ?? null;
        $ims = $d['numbers']['im'] ?? [];
        $batches = $d['ipc']['batches'] ?? [];
        $loops = count($d['feedbackLoops'] ?? []) + count($d['improvements'] ?? []);

        // Phase 2: with a Risk Assessment the stage is done only once it is final;
        // older Cases without one keep the Assessment-based rule.
        $risk = ($d['riskAssessment']['exists'] ?? false) ? $d['riskAssessment'] : null;
        $journey = match (true) {
            $risk !== null => ($risk['status'] ?? 'open') === 'final' ? 'done' : 'active',
            $assessment !== null => 'done',
            default => 'action',
        };

        $pie = match (true) {
            $attempts > 0 => 'done',
            $prep > 0 => 'active',
            $journey === 'done' => 'action',
            default => 'todo',
        };

        $trial = match (true) {
            $attempts > 0 && in_array($lastResult, ['pass', 'pass_client'], true) => 'done',
            $attempts > 0 => 'active',
            $pie === 'done' || $pie === 'active' => 'action',
            default => 'todo',
        };

        $hasEffective = false;
        foreach ($ims as $imRow) {
            if (($imRow['status'] ?? null) === 'Effective') {
                $hasEffective = true;
            }
        }
        $im = match (true) {
            $hasEffective => 'done',
            $ims !== [] => 'active',
            $trial === 'done' => 'action',
            default => 'todo',
        };

        $ipc = $batches !== [] ? 'active' : ($im === 'done' ? 'action' : 'todo');
        $surveillance = $loops > 0 ? 'active' : 'todo';

        // Formula & NPD Confirmation = the validation-stage rows of the QCO form
        // (done flag + report link per row). Older Journeys without a form skip it.
        $confirmation = 'todo';
        $confirmationCount = 0;
        $form = $d['qcoForm'] ?? null;
        if ($form !== null) {
            $rows = array_values(array_filter($form['validation_stage'] ?? [], fn ($r) => ! empty($r['checked'])));
            $doneRows = count(array_filter($rows, fn ($r) => ! empty($r['done'])));
            $confirmationCount = $doneRows;
            $confirmation = match (true) {
                $rows !== [] && $doneRows === count($rows) => 'done',
                $doneRows > 0 => 'active',
                default => 'action',
            };
        }

        // QCO stage: the form, its Formula & NPD Confirmation rows and the Risk
        // Assessment in one step. It only counts as done once the confirmation
        // rows (when the Journey has a form) are done too.
        $qco = $journey !== 'done' ? $journey : $pie;
        if ($qco === 'done' && $form !== null && $confirmation !== 'done') {
            $qco = 'active';
        }

        $details = $this->details($d, $trial, $im, $ims, $batches);

        return [
            ['key' => 'qco', 'status' => $qco, 'count' => $prep + $confirmationCount + ($assessment !== null || $risk !== null ? 1 : 0), 'waiting_me' => $risk !== null && ($risk['waiting_me'] ?? []) !== []],
            ['key' => 'trial', 'status' => $trial, 'count' => $attempts],
            ['key' => 'im', 'status' => $im, 'count' => count($ims), 'detail' => $details['im']],
            ['key' => 'ipc', 'status' => $ipc, 'count' => count($batches), 'detail' => $details['ipc']],
            ['key' => 'surveillance', 'status' => $surveillance, 'count' => $loops, 'detail' => $details['surveillance']],
        ];
    }

    /**
     * One-line summary for stages 4-6: what is there (IM number and state, IPC
     * runs and their latest outcome, open loops) or why the stage cannot start.
     * Read-only; `code` is translated in the UI, `anchor`/`number` drive the link.
     *
     * @param  array<string, mixed>  $d
     * @param  list<array<string, mixed>>  $ims
     * @param  list<array<string, mixed>>  $batches
     * @return array{im: array<string, mixed>, ipc: array<string, mixed>, surveillance: array<string, mixed>}
     */
    private function details(array $d, string $trial, string $im, array $ims, array $batches): array
    {
        $effective = null;
        foreach ($ims as $row) {
            if (($row['status'] ?? null) === 'Effective') {
                $effective = $row;
                break;
            }
        }
        $shown = $effective ?? ($ims[0] ?? null);
        $imDetail = match (true) {
            $effective !== null => ['code' => 'effective', 'number' => $effective['number'] ?? null],
            $shown !== null => ['code' => 'draft', 'number' => $shown['number'] ?? null],
            $trial === 'done' => ['code' => 'ready'],
            default => ['code' => 'waiting_trial'],
        };

        // Latest batch (the lookup lists newest first): worst IM outcome on it.
        $outcome = null;
        if ($batches !== []) {
            $ranks = ['FAIL' => 3, 'REVIEW' => 2, 'PASS' => 1];
            foreach ($batches[0]['im_outcomes'] ?? [] as $o) {
                $value = strtoupper((string) ($o['outcome'] ?? ''));
                if (isset($ranks[$value]) && ($outcome === null || $ranks[$value] > $ranks[$outcome])) {
                    $outcome = $value;
                }
            }
        }
        $ipcDetail = match (true) {
            $batches !== [] => ['code' => 'runs', 'count' => count($batches), 'outcome' => $outcome, 'batch' => $batches[0]['no_batch'] ?? null],
            $im === 'done' => ['code' => 'none'],
            default => ['code' => 'waiting_im'],
        };

        $open = 0;
        foreach ($d['feedbackLoops'] ?? [] as $loop) {
            if (($loop['status'] ?? null) === 'Open') {
                $open++;
            }
        }
        $improvements = count($d['improvements'] ?? []);
        $surveillance = match (true) {
            $open > 0 || $improvements > 0 => ['code' => 'loops', 'open' => $open, 'improvements' => $improvements],
            $batches !== [] => ['code' => 'clear'],
            default => ['code' => 'waiting_ipc'],
        };

        return ['im' => $imDetail, 'ipc' => $ipcDetail, 'surveillance' => $surveillance];
    }
}
