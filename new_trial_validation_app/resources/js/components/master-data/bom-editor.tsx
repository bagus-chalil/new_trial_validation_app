import { Plus, X } from 'lucide-react';
import { useState } from 'react';
import { Combobox } from '@/components/combobox';
import type { MultiSelectOption } from '@/components/multi-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useTranslation } from '@/hooks/use-translation';

export type BomKind = 'bulk' | 'pm';

type BomLine = { key: number; kind: BomKind; code: string };

let nextKey = 1;

const line = (kind: BomKind, code = ''): BomLine => ({
    key: nextKey++,
    kind,
    code,
});

/**
 * Piloting feedback #4 "Summarize BOM": one list for the FG's Bulk and
 * Packaging Material codes instead of two separate fields. It still submits
 * the same `bulk_codes` (space separated, first = primary) and `pm_codes[]`
 * the FG store endpoint already takes, so the relations (md_fg_bulks,
 * md_fg_packaging_materials) and the backend are unchanged.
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

    return (
        <div className="grid gap-2">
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
        </div>
    );
}
