<?php

namespace App\Services\Machines;

use App\Models\Equipment;
use App\Models\MachineLine;
use Illuminate\Support\Facades\Schema;

/**
 * Pick-lists for the Line Configuration report, read live from the Machine
 * Master: Production Standard "Line" and Line Configuration "Equipment".
 * Equipment names repeat across lines, so both values carry the line code
 * ("{name} ({line code})"), the same shape Trial machines use. Mixing lines
 * are left out, as for Trial machines. The form also offers a manual entry
 * for anything the master does not list, so nothing here is enforced.
 */
class LineConfigurationMasterOptions
{
    /** @return array{lines: list<string>, equipment: list<string>} */
    public static function get(): array
    {
        if (! Schema::hasTable('mc_lines') || ! Schema::hasTable('mc_equipment')) {
            return ['lines' => [], 'equipment' => []];
        }

        $lines = MachineLine::query()
            ->where('is_active', 1)
            ->where('category', '!=', TrialMachineChoices::EXCLUDED_CATEGORY)
            ->orderBy('name')
            ->get(['name', 'line_code'])
            ->map(fn (MachineLine $l) => TrialMachineChoices::value((string) $l->name, (string) $l->line_code))
            ->unique()->values()->all();

        return ['lines' => $lines, 'equipment' => TrialMachineChoices::values()];
    }
}
