<?php

namespace App\Services\Ai\Bot;

/**
 * Chat spelling to the words the rules know: "apa yg hrs sy kerjakan" becomes "apa yang harus saya kerjakan".
 * One list here instead of every short form repeated in every keyword list of IntentRecognizer. Whole words
 * only, so a product name or a code is never touched.
 */
class EverydayWords
{
    private const WORDS = [
        'yang' => ['yg'],
        'saya' => ['sy', 'gw', 'gue', 'gua', 'aku', 'ku'],
        'pekerjaan' => ['kerjaan', 'krjaan'],
        'pekerjaan saya' => ['kerjaanku', 'pekerjaanku'],
        'harus' => ['hrs', 'kudu', 'mesti', 'musti'],
        'belum' => ['blm', 'blom', 'belom', 'blum'],
        'sudah' => ['udah', 'udh', 'sdh', 'dah'],
        'tidak' => ['ga', 'gak', 'gk', 'nggak', 'ngga', 'enggak', 'tdk'],
        'menunggu' => ['nunggu', 'nungguin', 'tunggu', 'ditunggu'],
        'berapa' => ['brp', 'brapa', 'brpa'],
        'gimana' => ['gmn', 'gmna', 'gimna'],
        'sekarang' => ['skrg', 'skrng', 'skr'],
        'sedang' => ['lagi', 'lg'],
        'untuk' => ['utk', 'buat'],
        'carikan' => ['cariin'],
        'not ok' => ['ng'],
    ];

    /** @param  string  $text  already in lower case */
    public static function normalize(string $text): string
    {
        static $canonical = null;
        if ($canonical === null) {
            $canonical = [];
            foreach (self::WORDS as $word => $spellings) {
                foreach ($spellings as $spelling) {
                    $canonical[$spelling] = $word;
                }
            }
        }

        return preg_replace_callback('/(?<![\p{L}\p{N}-])\p{L}+(?![\p{L}\p{N}-])/u', fn (array $m) => $canonical[$m[0]] ?? $m[0], $text) ?? $text;
    }
}
