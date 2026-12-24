<?php

namespace App\Services\Ai\Bot\Data;

use App\Services\Ai\Bot\IntentRecognizer;

/**
 * Spots questions that ask for more than the fixed rules can express ("trial Tube bulan ini", "per
 * customer", "tren"). Without this the rules would answer a simpler question than the one asked. Pure
 * keyword matching: it only decides whether the data planner gets the first try, and the rule answer stays
 * the fallback.
 */
class DataQuestionDetector
{
    /** Rule intents loose enough to swallow a data question. The others are precise and always win. */
    private const LOOSE = [
        IntentRecognizer::INTENT_TRIALS_BY_STATUS, IntentRecognizer::INTENT_LATEST_TRIALS, IntentRecognizer::INTENT_SEARCH_TRIALS,
        IntentRecognizer::INTENT_MY_TRIALS, IntentRecognizer::INTENT_SUMMARY, IntentRecognizer::INTENT_NOT_OK_HOTSPOTS,
    ];

    private const TIME = '/(?<![\p{L}\p{N}])(hari ini|kemarin|minggu|pekan|bulan|tahun|januari|februari|maret|april|juni|juli|agustus|september|oktober|november|desember|20[2-3]\d|today|yesterday|week|month|year)(?![\p{L}\p{N}])|오늘|어제|이번|지난|월별|올해|작년/iu';

    private const SHAPE = '/(?<![\p{L}\p{N}])(per|tiap|setiap|masing-masing|tren|trend|grafik|bandingkan|perbandingan|dibanding|rata-rata|rata2|average|persentase|persen|percentage|ranking|terbanyak|paling banyak|most|compare|breakdown)(?![\p{L}\p{N}])|별로|추이|평균|비교/iu';

    private const SUBJECT = '/(?<![\p{L}\p{N}])(customer|customers|klien|client|clients|mesin|machine|machines|risiko|resiko|risk|kategori|category|assessment|assessments|improvement|improvements|tooling|toolings|project|projects|proyek|line)(?![\p{L}\p{N}])|고객|설비|위험/iu';

    /** Things that live in tables the counting datasets do not cover. */
    private const TABLE = '/(?<![\p{L}\p{N}])(fg|finish(?:ed)? goods?|pm|packaging material|bahan baku|raw material|wip|bom|supplier|suppliers|vendor|vendors|brand|brands|merek|spec|spek|spesifikasi|specification|im|instruksi mutu|qco|po|purchase order|quotation|penawaran|milestone|validation plan|journey|catatan|komentar|remark)(?![\p{L}\p{N}])|공급사|공급업체|브랜드|원료|포장재|규격/iu';

    private const FOLLOW_UP = '/^\s*(kalau|kalo|klo|terus|lalu|trus|bagaimana dengan|gimana dengan|gimana kalau|bagaimana kalau|yang|yg|dan|and|what about|how about|then|only|hanya|khusus|그럼|그러면)(?![\p{L}\p{N}])/iu';

    public static function prefersData(string $question, string $ruleIntent): bool
    {
        if (! in_array($ruleIntent, self::LOOSE, true)) {
            return false;
        }

        $time = preg_match(self::TIME, $question) === 1;
        $subject = preg_match(self::SUBJECT, $question) === 1;
        // "Parameter paling sering NOT OK" is a precise rule answer; only time or another subject makes it a data question.
        if ($ruleIntent === IntentRecognizer::INTENT_NOT_OK_HOTSPOTS) {
            return $time || $subject;
        }

        return $time || $subject || preg_match(self::SHAPE, $question) === 1;
    }

    /**
     * "Cari supplier box X", "trial apa yang alasannya bocor": a loose rule would search trial names only, or
     * just count all trials, so the AI gets to choose first.
     *
     * @param  array<string, mixed>  $params  what the rule did understand
     */
    public static function prefersTable(string $question, string $ruleIntent, array $params): bool
    {
        if (! in_array($ruleIntent, self::LOOSE, true)) {
            return false;
        }

        // A clear counting question goes straight to the data planner, without this extra AI call.
        return preg_match(self::TABLE, $question) === 1
            || (self::ignoresWords($question, $ruleIntent, $params) && ! self::prefersData($question, $ruleIntent));
    }

    /**
     * "All trials" as the answer to a question that says more than that: the extra words were not understood.
     *
     * @param  array<string, mixed>  $params
     */
    public static function ignoresWords(string $question, string $intent, array $params): bool
    {
        return $intent === IntentRecognizer::INTENT_TRIALS_BY_STATUS && array_filter($params) === [] && TableScanner::keywords($question) !== [];
    }

    /** "Kalau bulan lalu?" only makes sense together with the data question before it. */
    public static function isFollowUp(string $question): bool
    {
        return mb_strlen($question) <= 80 && preg_match(self::FOLLOW_UP, $question) === 1;
    }
}
