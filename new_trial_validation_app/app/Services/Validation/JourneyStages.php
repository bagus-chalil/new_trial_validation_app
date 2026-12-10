<?php

namespace App\Services\Validation;

/**
 * The six stages of a Product Journey (Product Journey -> PIE Project
 * Management -> Trial Validation -> Instruksi Mutu -> IPC -> Quality
 * Surveillance), derived read-only from what is already recorded on the Case.
 * Status per stage: done | active | action (the next thing to do) | todo.
 */
class JourneyStages
{
    public const KEYS = ['journey', 'pie', 'trial', 'im', 'ipc', 'surveillance'];

    /**
     * @param  array<string, mixed>  $d  keys: assessment, riskAssessment, plans, toolings, projects, attempts, summary, numbers, ipc, feedbackLoops, improvements
     * @return list<array{key: string, status: string, count: int}>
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

        return [
            ['key' => 'journey', 'status' => $journey, 'count' => $assessment !== null || $risk !== null ? 1 : 0, 'waiting_me' => $risk !== null && ($risk['waiting_me'] ?? []) !== []],
            ['key' => 'pie', 'status' => $pie, 'count' => $prep],
            ['key' => 'trial', 'status' => $trial, 'count' => $attempts],
            ['key' => 'im', 'status' => $im, 'count' => count($ims)],
            ['key' => 'ipc', 'status' => $ipc, 'count' => count($batches)],
            ['key' => 'surveillance', 'status' => $surveillance, 'count' => $loops],
        ];
    }
}
