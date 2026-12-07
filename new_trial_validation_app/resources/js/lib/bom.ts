/**
 * Client copy of App\Support\BomText (keep both in step): reads the BOM text
 * pasted from iERP. Bulk = 10 digits with 3 as the 10th digit; Packaging
 * Material = 10 digits with 7 as the 10th plus a 2-character suffix. Codes
 * are found anywhere in the text (users often paste one long line with the
 * code glued to the name); "#..." after a PM is its component.
 */
export type BomItem = {
    code: string;
    kind: 'bulk' | 'pm';
    name: string;
    component: string | null;
};

export type ParsedBom = {
    items: BomItem[];
    notes: string;
};

const CODE = /(?<![0-9A-Za-z])(\d{9}3(?![0-9])|\d{9}7[0-9A-Z]{2})/u;
const TRIM = /^[\s"'\-•,;]+|[\s"'\-•,;]+$/gu;

const clean = (value: string) => value.replace(TRIM, '');

export function parseBom(text: string | null | undefined): ParsedBom {
    const source = (text ?? '').replaceAll(String.fromCharCode(160), ' ');
    // A capturing group makes split() keep the codes: [before, code, rest, code, rest, ...].
    const parts = source.split(new RegExp(CODE.source, 'gu'));

    if (parts.length < 2) {
        return { items: [], notes: source.trim() };
    }

    const items: BomItem[] = [];

    for (let i = 1; i < parts.length; i += 2) {
        const code = parts[i];
        let rest = clean(parts[i + 1] ?? '');
        let component: string | null = null;
        const hash = rest.indexOf('#');

        if (hash !== -1) {
            component = clean(rest.slice(hash + 1)) || null;
            rest = clean(rest.slice(0, hash));
        }

        items.push({
            code,
            kind: code.length === 10 ? 'bulk' : 'pm',
            name: rest.replace(/\s+/g, ' '),
            component,
        });
    }

    return { items, notes: clean(parts[0]) };
}

export function bomBulkCodes(text: string | null | undefined): string[] {
    return Array.from(
        new Set(
            parseBom(text)
                .items.filter((item) => item.kind === 'bulk')
                .map((item) => item.code),
        ),
    );
}
