<?php

namespace App\Actions\Validation;

use App\Models\Trial;
use App\Models\User;
use App\Models\ValidationAttemptReason;

/** Records why an attempt was repeated, plus 5W when it failed (Excel IN sheet). */
class SaveAttemptReason
{
    public const CATEGORIES = ['pm_improvement', 'internal_improvement', 'machine_unsuccessful', 'other'];

    public const FIVE_W = ['what', 'why', 'who', 'when', 'where'];

    /**
     * @param  array{category: string, detail?: string|null, five_w?: array<string, string|null>|null}  $data
     */
    public function __invoke(Trial $trial, array $data, User $by): ValidationAttemptReason
    {
        $fiveW = null;
        if (! empty($data['five_w'])) {
            $fiveW = [];
            foreach (self::FIVE_W as $key) {
                $fiveW[$key] = trim((string) ($data['five_w'][$key] ?? ''));
            }
        }

        $row = ValidationAttemptReason::query()->firstOrNew(['trial_id' => $trial->id]);
        $row->category = $data['category'];
        $row->detail = trim((string) ($data['detail'] ?? ''));
        $row->five_w = $fiveW;
        $row->saved_by_user_id = $by->id;
        $row->saved_by_name = $by->name;
        $row->save();

        return $row;
    }
}
