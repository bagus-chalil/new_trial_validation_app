import { Plus, X } from 'lucide-react';
import { useMemo, useState } from 'react';
import { Combobox } from '@/components/combobox';
import type { MultiSelectOption } from '@/components/multi-select';
import { BomTable } from '@/components/trials/bom-table';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useTranslation } from '@/hooks/use-translation';
import { parseBom } from '@/lib/bom';

export type BomKind = 'bulk' | 'pm';

type BomLine = { key: number; kind: BomKind; code: string };

let nextKey = 1;

const line = (kind: BomKind, code = ''): BomLine => ({
    key: nextKey++,
    kind,
    code,
});

/**
 * Piloting feedback #4 "Summarize BOM": the FG's Bulk and Packaging Material
 * codes in one place, entered one of two ways (the user picks):
 *  - paste: the BOM copied from iERP in one text area, sent as `bom_text`;
 *    the server reads it (App\Support\BomText) and creates missing Bulk / PM
 *    rows with their iERP names. An empty text area leaves the BOM as is.
 *  - rows: one line per code with a Bulk / PM dropdown, sent as
 *    `bulk_codes` (space separated, first = primary) and `pm_codes[]`.
 */
export function BomEditor({
    initialBulks,
    initialPms,
    pmOptions,
    idPrefix,
}: {
    initialBulks: string[];
    initialPms: string[];
    pmOptions: MultiSelectOption[];
    idPrefix: string;
}) {
    const { t } = useTranslation();
    const hasBom = initialBulks.length + initialPms.length > 0;
    const [mode, setMode] = useState<'paste' | 'rows'>(
        hasBom ? 'rows' : 'paste',
    );
    const [pasted, setPasted] = useState('');
    const parsed = useMemo(() => parseBom(pasted), [pasted]);
    const [lines, setLines] = useState<BomLine[]>(() => {
        const start = [
            ...initialBulks.map((code) => line('bulk', code)),
            ...initialPms.map((code) => line('pm', code)),
        ];

        return start.length > 0 ? start : [line('bulk')];
    });

    const update = (key: number, patch: Partial<BomLine>) =>
        setLines((prev) =>
            prev.map((l) => (l.key === key ? { ...l, ...patch } : l)),
        );

    const bulkCodes = lines
        .filter((l) => l.kind === 'bulk')
        .map((l) => l.code.trim())
        .filter(Boolean);
    const pmCodes = Array.from(
        new Set(
            lines
                .filter((l) => l.kind === 'pm')
                .map((l) => l.code)
                .filter(Boolean),
        ),
    );

    const rowHiddenInputs = (
        <>
            <input
                type="hidden"
                name="bulk_codes"
                value={bulkCodes.join(' ')}
            />
            {pmCodes.map((code) => (
                <input
                    key={code}
                    type="hidden"
                    name="pm_codes[]"
                    value={code}
                />
            ))}
            {pmCodes.length === 0 && (
                <input type="hidden" name="pm_codes" value="" />
            )}
        </>
    );

    const modeSwitch = (
        <div className="inline-flex w-fit rounded-md border p-0.5 text-sm">
            {(['paste', 'rows'] as const).map((m) => (
                <button
                    key={m}
                    type="button"
                    onClick={() => setMode(m)}
                    aria-pressed={mode === m}
                    className={
                        'rounded px-3 py-1 transition-colors ' +
                        (mode === m
                            ? 'bg-primary text-primary-foreground'
                            : 'text-muted-foreground hover:bg-muted')
                    }
                >
                    {t(`central_master.form.bom_mode_${m}`)}
                </button>
            ))}
        </div>
    );

    if (mode === 'paste') {
        const trimmed = pasted.trim();

        return (
            <div className="grid gap-2">
                {modeSwitch}
                <Textarea
                    id={`${idPrefix}_bom_code_0`}
                    name={trimmed !== '' ? 'bom_text' : undefined}
                    rows={6}
                    value={pasted}
                    onChange={(e) => setPasted(e.target.value)}
                    placeholder={t('central_master.form.bom_paste_placeholder')}
                    className="font-mono text-xs"
                />
                <p className="text-xs text-muted-foreground">
                    {hasBom
                        ? t('central_master.form.bom_paste_replace_hint')
                        : t('central_master.form.bom_paste_hint')}
                </p>
                {trimmed !== '' &&
                    (parsed.items.length > 0 ? (
                        <BomTable items={parsed.items} notes={parsed.notes} />
                    ) : (
                        <p className="text-xs text-destructive">
                            {t('report.bom.preview_empty')}
                        </p>
                    ))}
                {/* Empty text area: keep the current BOM as it is. */}
                {trimmed === '' && rowHiddenInputs}
            </div>
        );
    }

    return (
        <div className="grid gap-2">
            {modeSwitch}
            <div className="divide-y rounded-md border">
                {lines.map((l, index) => (
                    <div
                        key={l.key}
                        className="grid grid-cols-[7.5rem_minmax(0,1fr)_auto] items-center gap-2 p-2"
                    >
                        <Select
                            value={l.kind}
                            onValueChange={(kind) =>
                                update(l.key, {
                                    kind: kind as BomKind,
                                    code: '',
                                })
                            }
                        >
                            <SelectTrigger
                                id={`${idPrefix}_bom_kind_${index}`}
                                aria-label={t('central_master.form.bom_kind')}
                                className="w-full"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="bulk">
                                    {t('central_master.form.bom_bulk')}
                                </SelectItem>
                                <SelectItem value="pm">
                                    {t('central_master.form.bom_pm')}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        {l.kind === 'bulk' ? (
                            <Input
                                id={`${idPrefix}_bom_code_${index}`}
                                aria-label={t('central_master.form.bom_code')}
                                className="font-mono"
                                placeholder={t(
                                    'central_master.form.bom_bulk_placeholder',
                                )}
                                value={l.code}
                                onChange={(e) =>
                                    update(l.key, { code: e.target.value })
                                }
                            />
                        ) : (
                            <Combobox
                                options={pmOptions}
                                value={l.code}
                                onChange={(code) => update(l.key, { code })}
                                placeholder={t(
                                    'central_master.form.pm_placeholder',
                                )}
                                searchPlaceholder={t(
                                    'central_master.form.pm_search',
                                )}
                                emptyMessage={t('central_master.form.pm_empty')}
                            />
                        )}
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label={t('central_master.form.bom_remove')}
                            onClick={() =>
                                setLines((prev) =>
                                    prev.filter((x) => x.key !== l.key),
                                )
                            }
                        >
                            <X className="size-4" />
                        </Button>
                    </div>
                ))}
                {lines.length === 0 && (
                    <p className="p-3 text-sm text-muted-foreground">
                        {t('central_master.form.bom_empty')}
                    </p>
                )}
            </div>
            <div className="flex flex-wrap gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => setLines((prev) => [...prev, line('bulk')])}
                >
                    <Plus className="size-4" />
                    {t('central_master.form.bom_add_bulk')}
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => setLines((prev) => [...prev, line('pm')])}
                >
                    <Plus className="size-4" />
                    {t('central_master.form.bom_add_pm')}
                </Button>
            </div>
            {rowHiddenInputs}
        </div>
    );
}
