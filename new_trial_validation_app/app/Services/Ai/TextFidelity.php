<?php

namespace App\Services\Ai;

/**
 * Checks that an AI rewording kept the facts of its source. The model is told to copy numbers and codes
 * exactly; this makes sure of it, so a slip is thrown away instead of shown.
 */
class TextFidelity
{
    /** Every number in the rewording already appears in the source (nothing invented or recalculated). */
    public static function addsNoNumbers(string $source, string $result): bool
    {
        return array_diff(self::numbers($result), self::numbers($source)) === [];
    }

    /** Same numbers on both sides: nothing invented and nothing lost. */
    public static function sameNumbers(string $source, string $result): bool
    {
        return self::addsNoNumbers($source, $result) && self::addsNoNumbers($result, $source);
    }

    /** A guess stays a guess: "kayanya torsi kurang" may not become "torsi kurang", which reads as a finding. */
    public static function keepsDoubt(string $source, string $result): bool
    {
        $doubt = fn (string $t) => preg_match('/(?<!\p{L})(kayak?nya|kyknya|sepertinya|mungkin|mgkn|barangkali|diduga|dugaan|kemungkinan|agaknya|tampaknya|kelihatannya|keliatannya|maybe|perhaps|probably|possibly|seems?|might|likely|suspected)(?!\p{L})|아마|것 같/iu', $t) === 1;

        return ! $doubt($source) || $doubt($result);
    }

    /** A rewording may not silently drop or add the "not" of a sentence. */
    public static function sameVerdict(string $source, string $result): bool
    {
        $notOk = fn (string $t) => preg_match_all('/\bnot\s*ok\b/iu', $t);
        // Informal spellings count too, since turning "gak bisa" into "tidak bisa" is exactly the job.
        $negated = fn (string $t) => preg_match('/(?<!\p{L})(tidak|tdk|tak|gak|ga|nggak|ngga|enggak|belum|blm|tanpa|bukan|jangan|jgn|not|no|never|without|cannot|isn\'t|don\'t|doesn\'t|didn\'t|can\'t|won\'t)(?!\p{L})|않|없|못|안 /iu', $t) === 1;

        return $notOk($source) === $notOk($result) && $negated($source) === $negated($result);
    }

    /**
     * Digit groups; "1.250" and "1,250" are the same number. The 2 of "lecet2" is not a number but
     * Indonesian shorthand for a repeated word ("lecet-lecet").
     *
     * @return list<string>
     */
    private static function numbers(string $text): array
    {
        $text = preg_replace('/(?<=[a-z]{3})2(?![\p{L}\p{N}]|[.,]\d)/u', '', $text) ?? $text;
        preg_match_all('/\d+(?:[.,]\d+)*/', $text, $m);

        return array_values(array_unique(array_map(fn (string $n) => ltrim(str_replace(['.', ','], '', $n), '0') ?: '0', $m[0])));
    }
}
