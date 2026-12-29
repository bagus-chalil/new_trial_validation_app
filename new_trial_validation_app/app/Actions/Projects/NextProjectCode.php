<?php

namespace App\Actions\Projects;

use App\Models\Project;
use Illuminate\Support\Collection;

/**
 * Next automatic project code, PRJ-001 onwards. Same rule as the old tracker's
 * nextCode(): highest code still in use + 1. A deleted project's code is
 * cancelled with it and not counted; gaps in the middle are never filled.
 *
 * Call inside the transaction that saves the project: the locking read makes a
 * second save wait, so two people never get the same code.
 */
class NextProjectCode
{
    public function __invoke(): string
    {
        $highest = Project::query()
            ->whereNull('deleted_at')
            ->lockForUpdate()
            ->pluck('code')
            ->map(fn ($code) => self::number($code))
            ->max() ?? 0;

        return sprintf('PRJ-%03d', $highest + 1);
    }

    /**
     * Why the newest code is higher than the number of projects: the numbers
     * below it that no project uses any more. Null without automatic codes.
     *
     * @param  Collection<int, string|null>  $codes  codes of all projects that are not deleted
     * @return array{last: string, unused: int}|null
     */
    public static function usage(Collection $codes): ?array
    {
        $numbers = $codes->map(fn ($code) => self::number($code))->filter()->unique();
        $highest = (int) $numbers->max();

        return $highest === 0 ? null : [
            'last' => sprintf('PRJ-%03d', $highest),
            'unused' => $highest - $numbers->count(),
        ];
    }

    private static function number(?string $code): int
    {
        return preg_match('/^PRJ-(\d+)$/', trim((string) $code), $m) ? (int) $m[1] : 0;
    }
}
