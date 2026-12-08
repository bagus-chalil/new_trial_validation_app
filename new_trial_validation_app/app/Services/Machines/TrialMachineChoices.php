<?php

namespace App\Services\Machines;

use App\Models\Equipment;
use App\Models\MachineOptionMap;
use Illuminate\Support\Facades\Schema;

/**
 * Machines a Trial can use, read from the Machine Master (mc_equipment) and
 * never typed by hand. Mixers (line category Mixing) are excluded: their
 * validation is its own Mixing flow. Equipment names repeat across lines, so
 * the stored value is "{name} ({line code})", unique and readable in the
 * legacy app, which keeps reading the plain text from trials_header.
 */
class TrialMachineChoices
{
    public const EXCLUDED_CATEGORY = 'Mixing';

    /** @return array<int, string> */
    public static function values(): array
    {
        if (! Schema::hasTable('mc_equipment') || ! Schema::hasTable('mc_lines')) {
            return [];
        }

        return Equipment::query()
            ->where('is_active', 1)
            ->whereHas('line', fn ($l) => $l->where('is_active', 1)->where('category', '!=', self::EXCLUDED_CATEGORY))
            ->with('line:id,line_code')
            ->orderBy('name')
            ->get(['id', 'name', 'line_id'])
            ->map(fn (Equipment $e) => self::value($e->name, (string) $e->line?->line_code))
            ->unique()->sort()->values()->all();
    }

    /**
     * Turn names from older sources (a project's machine option, a tooling's
     * machine text) into Machine Master values. Already-valid values pass,
     * an equipment name that exists once is completed with its line code,
     * a mapped option (mc_option_maps) uses its equipment; the rest is dropped
     * so the person picks it from the master.
     *
     * @param  list<string>  $names
     * @return array<int, string>
     */
    public static function resolve(array $names): array
    {
        $valid = self::values();
        $byName = [];
        foreach ($valid as $v) {
            $byName[mb_strtolower(trim((string) preg_replace('/\s*\([^()]*\)\s*$/', '', $v)))][] = $v;
        }

        $out = [];
        foreach ($names as $name) {
            $name = trim((string) $name);
            if ($name === '') {
                continue;
            }
            if (in_array($name, $valid, true)) {
                $out[] = $name;

                continue;
            }
            $hit = $byName[mb_strtolower($name)] ?? [];
            if (count($hit) === 1) {
                $out[] = $hit[0];

                continue;
            }
            $map = MachineOptionMap::query()->where('option_name', $name)->whereNotNull('equipment_id')->first();
            $e = $map ? Equipment::query()->with('line:id,line_code')->find($map->equipment_id) : null;
            if ($e && $e->line) {
                $v = self::value($e->name, (string) $e->line->line_code);
                if (in_array($v, $valid, true)) {
                    $out[] = $v;
                }
            }
        }

        return array_values(array_unique($out));
    }

    public static function value(string $equipmentName, string $lineCode): string
    {
        return trim($equipmentName).' ('.$lineCode.')';
    }
}
