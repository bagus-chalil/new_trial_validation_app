<?php

namespace App\Services\Machines;

use App\Models\Equipment;
use App\Models\MachineLine;
use Illuminate\Support\Collection;

/**
 * The formulas of the "Cosmax Line Specification Database 2026" workbook
 * (Line_Master R/S/T, Equipment_List AJ, Dashboard sheet) computed on the web,
 * so nothing depends on Excel any more. Read-only; never writes.
 */
class LineDashboard
{
    /** Line_Master!S: Complete when products, capacity and at least one equipment are filled. */
    public static function dataCheck(MachineLine $line, int $equipmentCount): string
    {
        $products = trim((string) $line->products);

        return $products !== '' && $line->rated_capacity !== null && $equipmentCount > 0
            ? 'Complete'
            : 'Incomplete';
    }

    /** Line_Master!T: units with an empty Qty count as one, others add their Qty. */
    public static function totalUnits(int $noQtyCount, int $qtySum): int
    {
        return $noQtyCount + $qtySum;
    }

    /** Equipment_List!AJ: the per-condition unit counts must add up to the Qty. */
    public static function conditionCheck(Equipment $e): string
    {
        if ($e->qty === null) {
            return 'Qty empty';
        }

        $sum = (int) $e->units_good + (int) $e->units_attention + (int) $e->units_maintenance
            + (int) $e->units_out_of_service + (int) $e->units_to_verify;

        if ($sum === 0) {
            return 'Condition not filled';
        }

        return $sum === (int) $e->qty ? 'OK' : "Mismatch: {$sum} of {$e->qty} units";
    }

    /**
     * Dashboard sheet: KPI row, category cards, link coverage, Lines by Category
     * and Lines by Type.
     *
     * @return array<string, mixed>
     */
    public function build(): array
    {
        /** @var Collection<int, MachineLine> $lines */
        $lines = MachineLine::query()->withCount('equipment')->get();
        $lines->each(fn (MachineLine $l) => $l->setAttribute('is_complete', self::dataCheck($l, (int) $l->equipment_count) === 'Complete'));

        $total = $lines->count();
        $statusCount = fn (string $s): int => $lines->where('status', $s)->count();
        $categoryCards = [];
        $named = 0;
        foreach (['Skincare', 'Make Up', 'Mixing', 'Bignose', 'Packing Equipment'] as $category) {
            $n = $lines->where('category', $category)->count();
            $named += $n;
            $categoryCards[] = ['category' => $category, 'total' => $n];
        }
        $categoryCards[] = ['category' => 'Other Categories', 'total' => $total - $named];

        $byCategory = collect(MachineLine::CATEGORIES)
            ->map(fn (string $c) => $this->row($c, $lines->where('category', $c), true))
            ->values();

        $types = $lines->whereNotNull('line_type')->where('line_type', '!=', '')
            ->groupBy('line_type')
            ->map(function (Collection $group, string $type) {
                $row = $this->row($type, $group, false);
                $row['category'] = $group->first()->category;

                return $row;
            })
            ->sortBy([['category', 'asc'], ['label', 'asc']])
            ->values();

        $inCategories = (int) $byCategory->sum('total');
        $inTypes = (int) $types->sum('total');

        return [
            'kpi' => [
                'total' => $total,
                'active' => $statusCount('Active'),
                'idle_maintenance' => $statusCount('Idle') + $statusCount('Under Maintenance'),
                'to_verify' => $statusCount('To be verified'),
                'equipment' => (int) $lines->sum('equipment_count'),
                'complete' => $lines->where('is_complete', true)->count(),
            ],
            'categoryCards' => $categoryCards,
            'links' => [
                'layout' => $lines->filter(fn ($l) => trim((string) $l->layout_link) !== '')->count(),
                'tooling' => $lines->filter(fn ($l) => trim((string) $l->tooling_link) !== '')->count(),
                'total' => $total,
            ],
            'byCategory' => $byCategory,
            'byCategoryTotal' => $this->sum($byCategory->all()),
            'categoryMissing' => $total - $inCategories,
            'byType' => $types,
            'byTypeTotal' => $this->sum($types->all()),
            'typeMissing' => $total - $inTypes,
        ];
    }

    /**
     * @param  Collection<int, MachineLine>  $group
     * @return array<string, mixed>
     */
    private function row(string $label, Collection $group, bool $withEquipment): array
    {
        $status = fn (string $s): int => $group->where('status', $s)->count();

        return [
            'label' => $label,
            'equipment' => $withEquipment ? (int) $group->sum('equipment_count') : null,
            'total' => $group->count(),
            'active' => $status('Active'),
            'idle' => $status('Idle'),
            'maintenance' => $status('Under Maintenance'),
            'installation' => $status('Under Installation'),
            'to_verify' => $status('To be verified'),
            'complete' => $group->where('is_complete', true)->count(),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, int>
     */
    private function sum(array $rows): array
    {
        $keys = ['equipment', 'total', 'active', 'idle', 'maintenance', 'installation', 'to_verify', 'complete'];

        return collect($keys)->mapWithKeys(fn (string $k) => [$k => (int) collect($rows)->sum($k)])->all();
    }
}
