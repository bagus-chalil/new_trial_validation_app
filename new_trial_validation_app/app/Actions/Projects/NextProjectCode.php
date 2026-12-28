<?php

namespace App\Actions\Projects;

use App\Models\Project;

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
            ->map(fn ($code) => preg_match('/^PRJ-(\d+)$/', trim((string) $code), $m) ? (int) $m[1] : 0)
            ->max() ?? 0;

        return sprintf('PRJ-%03d', $highest + 1);
    }
}
