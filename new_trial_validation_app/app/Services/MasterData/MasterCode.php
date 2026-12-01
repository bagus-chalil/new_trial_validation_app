<?php

namespace App\Services\MasterData;

/** One place that decides what a valid master code looks like. */
final class MasterCode
{
    /** Allowed after normalising: letters, digits and . _ / - (no spaces). */
    public const PATTERN = '/^[A-Z0-9][A-Z0-9._\/-]*$/';

    public static function normalize(?string $code): string
    {
        return mb_strtoupper(trim((string) $code));
    }

    public static function isValid(string $normalized): bool
    {
        return $normalized !== '' && mb_strlen($normalized) <= 60 && preg_match(self::PATTERN, $normalized) === 1;
    }

    /**
     * Dummy codes IPC uses for tests (e.g. FG-0001) never enter the master.
     */
    public static function isDummyFg(string $normalized): bool
    {
        return preg_match('/^FG-0+\d*$/', $normalized) === 1;
    }
}
