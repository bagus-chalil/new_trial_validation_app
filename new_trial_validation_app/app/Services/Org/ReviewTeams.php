<?php

namespace App\Services\Org;

use App\Models\MasterOption;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The review team of an account (`users.review_unit` / `review_team_id`): whose
 * department review it may fill in on a trial. Normally that is simply the team
 * the person works for, so the form offers "follow the organisation"; a fixed
 * team or none at all stays possible.
 */
class ReviewTeams
{
    public const AUTO = 'auto';

    public const NONE = 'none';

    /** The review team that follows from someone's place in the company; a Viewer reviews nothing. */
    public static function defaultFor(User $user): ?string
    {
        $team = $user->isViewer() ? null : $user->homeTeam();

        return $team !== null && in_array($team, User::reviewerDepartmentCodes(), true) ? $team : null;
    }

    /** What the form shows as chosen: AUTO, NONE or the id of a fixed team. */
    public static function choiceOf(User $user): string
    {
        $current = $user->reviewDepartmentsForUser()[0] ?? null;

        return match (true) {
            $current === self::defaultFor($user) => self::AUTO,
            $current === null => self::NONE,
            default => (string) self::idOf($current),
        };
    }

    /** Sets the review team from a form choice (not saved yet). */
    public static function apply(User $user, string $choice): void
    {
        $code = match ($choice) {
            self::AUTO => self::defaultFor($user),
            self::NONE => null,
            default => User::normalizeDepartment(self::query()->whereKey((int) $choice)->value('name')) ?: null,
        };

        $user->review_unit = $code;
        $user->review_team_id = $code === null ? null : self::idOf($code);
    }

    private static function idOf(string $code): ?int
    {
        return self::query()->get(['id', 'name'])
            ->first(fn (MasterOption $o) => User::normalizeDepartment($o->name) === $code)?->id;
    }

    /** @return Builder<MasterOption> */
    private static function query(): Builder
    {
        return MasterOption::query()->where('type', 'reviewer_department')->where('is_active', 1);
    }
}
