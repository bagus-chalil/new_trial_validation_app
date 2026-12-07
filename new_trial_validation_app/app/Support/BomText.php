<?php

namespace App\Support;

/**
 * Reads the BOM text users paste from iERP into trials_header.bom
 * (piloting feedback #4). The stored text is never changed; this only
 * gives the Report Summary, PDF and Excel a readable table.
 *
 * iERP item codes (checked against the IM sheets and every pasted BOM in
 * the local copy of prod, 2026-12-07):
 *  - Bulk: 10 digits, the 10th digit is 3 (6312080013, 6582010023).
 *  - Packaging Material: 10 digits with 7 as the 10th, then a 2-character
 *    suffix (631208001711, 6312080017Q1, 6124260157M0).
 *  - FG (9 digits) and WIP (FG + 3 digits) never match either rule.
 * A pasted line reads "<code><name> #<PM component>", often all on one
 * line and with the code glued to the name, so codes are found anywhere
 * in the text rather than per line. Text that is not part of a coded item
 * (e.g. "Same with existing") is kept as notes.
 *
 * Keep resources/js/lib/bom.ts in step with this class.
 */
final class BomText
{
    private const CODE = '/(?<![0-9A-Za-z])(\d{9}3(?![0-9])|\d{9}7[0-9A-Z]{2})/u';

    /** Bullets, quotes and separators around a pasted item (Unicode-safe, unlike trim()). */
    private const EDGES = '/^[\s"\x27\-•,;]+|[\s"\x27\-•,;]+$/u';

    /**
     * @return array{items: list<array{code: string, kind: 'bulk'|'pm', name: string, component: string|null}>, notes: string}
     */
    public static function parse(?string $text): array
    {
        $text = str_replace("\u{00A0}", ' ', (string) $text);
        $parts = preg_split(self::CODE, $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false || count($parts) < 2) {
            return ['items' => [], 'notes' => trim($text)];
        }

        $items = [];
        for ($i = 1; $i < count($parts); $i += 2) {
            $code = $parts[$i];
            $rest = self::clean($parts[$i + 1] ?? '');
            $component = null;

            $hash = mb_strpos($rest, '#');
            if ($hash !== false) {
                $component = self::clean(mb_substr($rest, $hash + 1));
                $rest = self::clean(mb_substr($rest, 0, $hash));
            }

            $items[] = [
                'code' => $code,
                'kind' => strlen($code) === 10 ? 'bulk' : 'pm',
                'name' => preg_replace('/\s+/u', ' ', $rest) ?? $rest,
                'component' => $component !== '' ? $component : null,
            ];
        }

        return ['items' => $items, 'notes' => self::clean($parts[0])];
    }

    private static function clean(string $value): string
    {
        return preg_replace(self::EDGES, '', $value) ?? trim($value);
    }

    /**
     * Bulk codes found in the text, in order, without duplicates.
     *
     * @return list<string>
     */
    public static function bulkCodes(?string $text): array
    {
        $codes = array_map(
            fn (array $item) => $item['code'],
            array_filter(self::parse($text)['items'], fn (array $item) => $item['kind'] === 'bulk'),
        );

        return array_values(array_unique($codes));
    }
}
