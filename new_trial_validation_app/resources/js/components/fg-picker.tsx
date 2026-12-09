import { Check, Search } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/hooks/use-translation';

export type FgOption = {
    fg_code: string;
    name: string;
    is_verified: boolean;
};

export type FgDetail = FgOption & {
    id: number;
    brand_customer: string | null;
    product_type: string | null;
    /** iERP management type (read only, filled by master:import-ierp-items). */
    ierp_item_type?: string | null;
    /** Master fields still empty for this FG: product_type / bulk / pm. */
    missing: string[];
    bulks: { code: string; name: string; primary?: boolean }[];
    pms: { code: string; name: string }[];
};

/**
 * Typeahead over the central FG master (md_finished_goods, thousands of rows,
 * so it is searched on the server, never loaded in full).
 */
export function FgPicker({
    value,
    selectedLabel,
    onChange,
    searchUrl,
    invalid,
}: {
    value: string;
    selectedLabel?: string | null;
    onChange: (fg: FgOption | null) => void;
    searchUrl: string;
    invalid?: boolean;
}) {
    const { t } = useTranslation();
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<FgOption[]>([]);
    const [open, setOpen] = useState(false);

    useEffect(() => {
        if (!open) {
            return;
        }

        const controller = new AbortController();
        const timer = setTimeout(() => {
            fetch(`${searchUrl}?q=${encodeURIComponent(query)}`, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            })
                .then((r) => (r.ok ? r.json() : []))
                .then((rows: FgOption[]) => setResults(rows))
                .catch(() => undefined);
        }, 250);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [query, open, searchUrl]);

    return (
        <div className="grid min-w-0 grid-cols-[minmax(0,1fr)] gap-2">
            {value !== '' && (
                <div className="flex items-center justify-between gap-2 rounded-md border px-3 py-2 text-sm">
                    <span className="min-w-0 truncate">
                        <span className="font-medium">{value}</span>
                        {selectedLabel ? ` · ${selectedLabel}` : ''}
                    </span>
                    <button
                        type="button"
                        className="text-xs text-primary underline-offset-4 hover:underline"
                        onClick={() => {
                            onChange(null);
                            setOpen(true);
                        }}
                    >
                        {t('assessment.form.fg_change')}
                    </button>
                </div>
            )}

            {value === '' && (
                <div className="relative">
                    <Search className="absolute top-2.5 left-2.5 size-4 text-muted-foreground" />
                    <Input
                        value={query}
                        onChange={(e) => {
                            setQuery(e.target.value);
                            setOpen(true);
                        }}
                        onFocus={() => setOpen(true)}
                        placeholder={t('assessment.form.fg_search')}
                        className="pl-8"
                        aria-invalid={invalid}
                    />
                    {open && results.length > 0 && (
                        <ul className="absolute z-20 mt-1 max-h-60 w-full overflow-y-auto rounded-md border bg-popover p-1 text-sm shadow-md">
                            {results.map((fg) => (
                                <li key={fg.fg_code}>
                                    <button
                                        type="button"
                                        className="flex w-full items-center justify-between gap-2 rounded-sm px-2 py-1.5 text-left hover:bg-accent"
                                        onClick={() => {
                                            onChange(fg);
                                            setOpen(false);
                                            setQuery('');
                                        }}
                                    >
                                        <span className="min-w-0 truncate">
                                            <span className="font-medium">
                                                {fg.fg_code}
                                            </span>{' '}
                                            · {fg.name}
                                        </span>
                                        {fg.is_verified && (
                                            <Check className="size-3.5 shrink-0 text-green-600" />
                                        )}
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            )}
        </div>
    );
}

export function FgVerifiedBadge({ verified }: { verified: boolean | null }) {
    const { t } = useTranslation();

    if (verified === null) {
        return null;
    }

    return (
        <Badge variant="secondary" className="text-xs">
            {verified
                ? t('assessment.form.fg_verified')
                : t('assessment.form.fg_unverified')}
        </Badge>
    );
}
