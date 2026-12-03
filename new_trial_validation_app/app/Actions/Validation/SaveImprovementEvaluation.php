<?php

namespace App\Actions\Validation;

use App\Models\Improvement;
use App\Models\User;
use App\Models\ValidationImprovementEvaluation;
use Illuminate\Support\Facades\DB;

/**
 * Improvement judged before vs after, on quality and productivity (sheet
 * "Improvement": Before Condition, Improvement, After Condition, Trial Date).
 * Not part of the Validation Assessment. An aspect with every field blank is removed.
 */
class SaveImprovementEvaluation
{
    public const ASPECTS = ['quality', 'productivity'];

    /**
     * @param  array<string, array<string, mixed>>  $aspects  keyed by aspect
     * @return list<ValidationImprovementEvaluation>
     */
    public function __invoke(Improvement $improvement, array $aspects, User $by): array
    {
        return DB::transaction(function () use ($improvement, $aspects, $by) {
            $saved = [];

            foreach (self::ASPECTS as $aspect) {
                $in = $aspects[$aspect] ?? null;
                $fields = [
                    'before_condition' => trim((string) ($in['before_condition'] ?? '')),
                    'improvement' => trim((string) ($in['improvement'] ?? '')),
                    'after_condition' => trim((string) ($in['after_condition'] ?? '')),
                ];
                $date = $in['trial_date'] ?? null;

                if (implode('', $fields) === '' && empty($date)) {
                    ValidationImprovementEvaluation::query()->where('improvement_id', $improvement->id)->where('aspect', $aspect)->delete();

                    continue;
                }

                $row = ValidationImprovementEvaluation::query()->firstOrNew(['improvement_id' => $improvement->id, 'aspect' => $aspect]);
                $row->fill($fields);
                $row->trial_date = empty($date) ? null : $date;
                $row->trial_id = isset($in['trial_id']) && $in['trial_id'] !== '' ? (int) $in['trial_id'] : null;
                $row->saved_by_user_id = $by->id;
                $row->save();
                $saved[] = $row;
            }

            return $saved;
        });
    }
}
