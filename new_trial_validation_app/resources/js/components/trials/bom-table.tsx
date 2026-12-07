import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { useTranslation } from '@/hooks/use-translation';
import type { BomItem } from '@/lib/bom';
import { cn } from '@/lib/utils';

/**
 * Piloting feedback #4: the iERP BOM paste shown as Bulk / PM rows. Rows
 * come from App\Support\BomText (report) or lib/bom.ts (form preview);
 * the raw text stays one click away, since it is what is stored.
 */
export function BomTable({
    items,
    raw,
    notes,
    className,
}: {
    items: BomItem[];
    raw?: string | null;
    notes?: string | null;
    className?: string;
}) {
    const { t } = useTranslation();
    const [showRaw, setShowRaw] = useState(false);
    const bulk = items.filter((item) => item.kind === 'bulk').length;

    return (
        <div className={cn('grid gap-2', className)}>
            <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                <span>
                    {t('report.bom.summary', {
                        bulk,
                        pm: items.length - bulk,
                    })}
                </span>
                {raw && (
                    <button
                        type="button"
                        onClick={() => setShowRaw((v) => !v)}
                        className="underline-offset-4 hover:underline print:hidden"
                    >
                        {t('report.bom.raw')}
                    </button>
                )}
            </div>
            <div className="overflow-x-auto rounded-md border">
                <table className="w-full text-sm">
                    <thead className="bg-muted/50 text-xs text-muted-foreground">
                        <tr>
                            <th className="px-2 py-1.5 text-left font-medium">
                                {t('report.bom.code')}
                            </th>
                            <th className="px-2 py-1.5 text-left font-medium">
                                {t('report.bom.kind')}
                            </th>
                            <th className="px-2 py-1.5 text-left font-medium">
                                {t('report.bom.component')}
                            </th>
                            <th className="px-2 py-1.5 text-left font-medium">
                                {t('report.bom.name')}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {items.map((item, index) => (
                            <tr
                                key={`${item.code}-${index}`}
                                className="border-t"
                            >
                                <td className="px-2 py-1.5 font-mono text-xs whitespace-nowrap">
                                    {item.code}
                                </td>
                                <td className="px-2 py-1.5">
                                    <Badge
                                        variant={
                                            item.kind === 'bulk'
                                                ? 'default'
                                                : 'outline'
                                        }
                                    >
                                        {t(`report.bom.kind_${item.kind}`)}
                                    </Badge>
                                </td>
                                <td className="px-2 py-1.5 whitespace-nowrap">
                                    {item.component ?? '-'}
                                </td>
                                <td className="px-2 py-1.5">
                                    {item.name || '-'}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {notes && (
                <p className="text-xs text-muted-foreground">
                    {t('report.bom.notes')}: {notes}
                </p>
            )}
            {raw && showRaw && (
                <pre className="rounded-md bg-muted/50 p-2 text-xs whitespace-pre-wrap">
                    {raw}
                </pre>
            )}
        </div>
    );
}
