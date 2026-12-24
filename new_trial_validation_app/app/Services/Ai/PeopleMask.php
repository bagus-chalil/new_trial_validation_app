<?php

namespace App\Services\Ai;

use App\Models\User;

/** Hides e-mail addresses and the names of account holders in free text before it goes to the Vision Service. */
class PeopleMask
{
    public static function apply(string $text): string
    {
        $text = preg_replace('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', '[orang]', $text) ?? $text;

        $names = User::query()->whereNotNull('name')->pluck('name')
            ->map(fn ($n) => trim((string) $n))->filter(fn (string $n) => mb_strlen($n) >= 4)->unique()
            ->sortByDesc(fn (string $n) => mb_strlen($n));
        foreach ($names as $name) {
            if (mb_stripos($text, $name) !== false) {
                $text = preg_replace('/(?<![\p{L}\p{N}])'.preg_quote($name, '/').'(?![\p{L}\p{N}])/iu', '[orang]', $text) ?? $text;
            }
        }

        return $text;
    }
}
