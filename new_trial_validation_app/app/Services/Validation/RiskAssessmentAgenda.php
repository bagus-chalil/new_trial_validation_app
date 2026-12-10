<?php

namespace App\Services\Validation;

use App\Actions\Validation\RiskAssessmentWorkflow;
use App\Models\RiskAssessment;
use App\Models\User;
use App\Models\ValidationCase;

/**
 * Read-only agenda of the open Risk Assessments: which Journeys need a meeting,
 * which can be confirmed directly, which wait for CT or for departments, and
 * what a given user still has to fill ("Menunggu saya").
 */
final class RiskAssessmentAgenda
{
    /**
     * @return array{meeting: list<array<string, mixed>>, direct: list<array<string, mixed>>, waiting_ct: list<array<string, mixed>>, incomplete: list<array<string, mixed>>}
     */
    public static function build(User $user): array
    {
        $out = ['meeting' => [], 'direct' => [], 'waiting_ct' => [], 'incomplete' => []];

        $ras = RiskAssessment::query()->where('status', 'open')->with('depts')->orderBy('id')->get();
        if ($ras->isEmpty()) {
            return $out;
        }

        $cases = ValidationCase::query()->whereNull('deleted_at')->whereIn('id', $ras->pluck('case_id'))->get()->keyBy('id');

        foreach ($ras as $ra) {
            $case = $cases->get($ra->case_id);
            if ($case === null) {
                continue;
            }

            $depts = $ra->depts;
            $state = RiskAssessmentRules::agendaState($ra, $depts);
            if (! isset($out[$state])) {
                continue;
            }

            $by = $depts->keyBy('dept');
            $cards = [];
            foreach (RiskAssessmentRules::DEPTS as $key) {
                $d = $by->get($key);
                $cards[] = [
                    'dept' => $key,
                    'closed' => $d?->isClosed() ?? false,
                    'risk' => $d?->risk,
                    'trial_recommendation' => $d?->trial_recommendation,
                    'ct_conclusion' => $key === 'rni_ct' ? ($d?->details['ct_conclusion'] ?? null) : null,
                ];
            }

            $out[$state][] = [
                'case_id' => $case->id,
                'journey_no' => $case->displayNo(),
                'product_name' => $case->product_name,
                'status' => $state,
                'reasons' => RiskAssessmentRules::meetingReasons($depts),
                'suggested_risk' => RiskAssessmentRules::highest($depts->pluck('risk')),
                'scope_draft' => RiskAssessmentWorkflow::scopeDraft($case),
                'cards' => $cards,
                'waiting_me' => RiskAssessmentRules::waitingFor($user, $ra, $depts),
            ];
        }

        return $out;
    }

    /**
     * Journeys with something for this user to do, for My Work.
     *
     * @return list<array<string, mixed>>
     */
    public static function waitingFor(User $user): array
    {
        $rows = [];
        foreach (self::build($user) as $list) {
            foreach ($list as $item) {
                if ($item['waiting_me'] !== []) {
                    $rows[] = [
                        'case_id' => $item['case_id'],
                        'journey_no' => $item['journey_no'],
                        'product_name' => $item['product_name'],
                        'waiting_me' => $item['waiting_me'],
                    ];
                }
            }
        }

        return $rows;
    }
}
