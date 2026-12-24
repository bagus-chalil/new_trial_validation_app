<?php

namespace App\Services\Ai\Bot\Data;

use Illuminate\Support\Carbon;

/**
 * Relative period tokens of a data plan ("this_month", "month:2026-11", ...). Plans keep the token, not
 * dates, so a remembered question about "bulan ini" stays right next month.
 */
class DataPeriod
{
    public const TOKENS = [
        'all', 'today', 'yesterday', 'this_week', 'last_week', 'this_month', 'last_month',
        'this_year', 'last_year', 'last_7_days', 'last_30_days', 'last_90_days',
        'last_2_months', 'last_3_months', 'last_6_months',
    ];

    public static function valid(mixed $token): bool
    {
        return is_string($token)
            && (in_array($token, self::TOKENS, true) || preg_match('/^(month:\d{4}-(0[1-9]|1[0-2])|year:\d{4})$/', $token) === 1);
    }

    /** @return array{0: Carbon, 1: Carbon}|null inclusive start and end, null = no limit */
    public static function range(string $token): ?array
    {
        $now = Carbon::now();

        if (preg_match('/^month:(\d{4})-(\d{2})$/', $token, $m) === 1) {
            $start = Carbon::create((int) $m[1], (int) $m[2], 1) ?? $now->copy();

            return [$start->copy()->startOfMonth(), $start->copy()->endOfMonth()];
        }
        if (preg_match('/^year:(\d{4})$/', $token, $m) === 1) {
            $start = Carbon::create((int) $m[1], 1, 1) ?? $now->copy();

            return [$start->copy()->startOfYear(), $start->copy()->endOfYear()];
        }

        return match ($token) {
            'today' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            'yesterday' => [$now->copy()->subDay()->startOfDay(), $now->copy()->subDay()->endOfDay()],
            'this_week' => [$now->copy()->startOfWeek(Carbon::MONDAY), $now->copy()->endOfWeek(Carbon::SUNDAY)],
            'last_week' => [$now->copy()->subWeek()->startOfWeek(Carbon::MONDAY), $now->copy()->subWeek()->endOfWeek(Carbon::SUNDAY)],
            'this_month' => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
            'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
            'this_year' => [$now->copy()->startOfYear(), $now->copy()->endOfYear()],
            'last_year' => [$now->copy()->subYearNoOverflow()->startOfYear(), $now->copy()->subYearNoOverflow()->endOfYear()],
            'last_7_days' => [$now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay()],
            'last_30_days' => [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay()],
            'last_90_days' => [$now->copy()->subDays(89)->startOfDay(), $now->copy()->endOfDay()],
            // Calendar months including the current one, so months can be compared side by side.
            'last_2_months' => [$now->copy()->startOfMonth()->subMonths(1), $now->copy()->endOfMonth()],
            'last_3_months' => [$now->copy()->startOfMonth()->subMonths(2), $now->copy()->endOfMonth()],
            'last_6_months' => [$now->copy()->startOfMonth()->subMonths(5), $now->copy()->endOfMonth()],
            default => null,
        };
    }

    /** @param  string  $month  "2026-11" */
    public static function monthName(string $month, string $format): string
    {
        $date = Carbon::parse($month.'-01');
        $date->locale(app()->getLocale());

        return $date->translatedFormat($format);
    }

    /** "Bulan ini", "November 2026", ... in the UI language. */
    public static function label(string $token): string
    {
        if (str_starts_with($token, 'month:')) {
            return self::monthName(substr($token, 6), 'F Y');
        }
        if (str_starts_with($token, 'year:')) {
            return substr($token, 5);
        }

        return __('data_query.periods.'.$token);
    }
}
