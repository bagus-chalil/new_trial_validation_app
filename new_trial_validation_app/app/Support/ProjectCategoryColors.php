<?php

namespace App\Support;

use App\Models\MasterOption;
use App\Models\Project;
use App\Models\ProjectSetting;

/**
 * One colour per project category, shared by the portfolio list, the project
 * page and the Gantt chart (the old tracker let users pick a colour per
 * category). Admin-picked colours live in `pm_settings` (key
 * `category_colors`, name => #hex); a category without one gets a default
 * from a fixed palette by its position in the sorted category list, so the
 * colours stay stable between pages.
 */
class ProjectCategoryColors
{
    public const KEY = 'category_colors';

    /** Default palette (the Gantt's original category colours). */
    public const PALETTE = ['#3b82f6', '#a855f7', '#f59e0b', '#ec4899', '#14b8a6', '#f97316'];

    /**
     * Every known category (master list + names used by projects), sorted.
     *
     * @return list<string>
     */
    public static function categories(): array
    {
        $fromMaster = MasterOption::query()->where('type', 'project_category')->where('is_active', 1)
            ->whereNull('deleted_at')->pluck('name')->all();
        $fromData = Project::query()->whereNull('deleted_at')->distinct()->pluck('category')->all();

        $names = array_values(array_unique(array_filter(
            array_map(fn ($n) => trim((string) $n), array_merge($fromMaster, $fromData)),
            fn (string $n) => $n !== '',
        )));
        sort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return $names;
    }

    /**
     * @return array<string, string> category name => #hex
     */
    public static function all(): array
    {
        $stored = self::stored();
        $colors = [];
        foreach (self::categories() as $i => $name) {
            $colors[$name] = $stored[$name] ?? self::PALETTE[$i % count(self::PALETTE)];
        }

        return $colors;
    }

    /**
     * Admin-picked colours only.
     *
     * @return array<string, string>
     */
    public static function stored(): array
    {
        $out = [];
        foreach (ProjectSetting::read(self::KEY) as $name => $hex) {
            if (self::isHex($hex)) {
                $out[$name] = strtolower((string) $hex);
            }
        }

        return $out;
    }

    /**
     * Saves the picked colours, dropping anything that is not a #hex value.
     *
     * @param  array<mixed, mixed>  $colors
     */
    public static function save(array $colors): void
    {
        $clean = [];
        foreach ($colors as $name => $hex) {
            $name = trim((string) $name);
            if ($name !== '' && self::isHex($hex)) {
                $clean[$name] = strtolower((string) $hex);
            }
        }

        ProjectSetting::write(self::KEY, $clean);
    }

    public static function isHex(mixed $value): bool
    {
        return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1;
    }
}
