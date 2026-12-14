import { Plus } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import MasterDataController from '@/actions/App/Http/Controllers/MasterDataController';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/hooks/use-translation';

type BulkSuggestion = { code: string; name: string };

function xsrfToken(): string {
    const match = /(?:^|;\s*)XSRF-TOKEN=([^;]*)/.exec(document.cookie);

    return match ? decodeURIComponent(match[1]) : '';
}

/**
 * One Bulk code, picked from the Bulk master only (one door). Typing only
 * filters the list; the value is set by picking. A missing Bulk is added right
 * here with "Add new Bulk", which saves into the same Bulk master and picks it.
 */
export function BulkCodeInput({
    id,
    value,
    onChange,
    ariaLabel,
}: {
    id?: string;
    value: string;
    onChange: (code: string) => void;
    ariaLabel?: string;
}) {
    const { t } = useTranslation();
    const [query, setQuery] = useState('');
    const [open, setOpen] = useState(false);
    const [results, setResults] = useState<BulkSuggestion[]>([]);
    const [shownName, setShownName] = useState('');
    const [adding, setAdding] = useState(false);
    const [newCode, setNewCode] = useState('');
    const [newName, setNewName] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);
    const boxRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (!open) {
            return;
        }

        function onPointerDown(e: MouseEvent) {
            if (boxRef.current && !boxRef.current.contains(e.target as Node)) {
                setOpen(false);
            }
        }

        document.addEventListener('mousedown', onPointerDown);

        return () => document.removeEventListener('mousedown', onPointerDown);
    }, [open]);

    useEffect(() => {
        if (!open) {
            return;
        }

        const controller = new AbortController();
        const timer = setTimeout(() => {
            fetch(
                `${MasterDataController.bulkSearch().url}?q=${encodeURIComponent(query)}`,
                {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                },
            )
                .then((r) => (r.ok ? r.json() : []))
                .then((rows: BulkSuggestion[]) => setResults(rows))
                .catch(() => undefined);
        }, 250);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [query, open]);

    function pick(code: string, name: string) {
        setShownName(name);
        onChange(code);
        setOpen(false);
        setAdding(false);
        setQuery('');
    }

    async function saveNew() {
        setSaving(true);
        setError(null);

        try {
            const response = await fetch(MasterDataController.quickBulk().url, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': xsrfToken(),
                },
                body: JSON.stringify({
                    bulk_code: newCode,
                    name: newName,
                }),
            });
            const data = await response.json();

            if (!response.ok) {
                const first = data?.errors
                    ? (Object.values(data.errors)[0] as string[])[0]
                    : null;
                setError(first ?? t('central_master.form.bulk_new_failed'));

                return;
            }

            pick(data.code as string, data.name as string);
        } catch {
            setError(t('central_master.form.bulk_new_failed'));
        } finally {
            setSaving(false);
        }
    }

    if (value !== '') {
        return (
            <div className="flex min-w-0 items-center justify-between gap-2 rounded-md border px-3 py-2 text-sm">
                <span className="min-w-0 truncate">
                    <span className="font-mono font-medium">{value}</span>
                    {shownName ? ` · ${shownName}` : ''}
                </span>
                <button
                    type="button"
                    className="text-xs text-primary underline-offset-4 hover:underline"
                    onClick={() => {
                        setShownName('');
                        onChange('');
                        setOpen(true);
                    }}
                >
                    {t('central_master.form.bulk_change')}
                </button>
            </div>
        );
    }

    return (
        <div className="relative min-w-0" ref={boxRef}>
            <Input
                id={id}
                aria-label={ariaLabel}
                placeholder={t('central_master.form.bulk_search')}
                value={query}
                autoComplete="off"
                onChange={(e) => {
                    setQuery(e.target.value);
                    setOpen(true);
                }}
                onFocus={() => setOpen(true)}
                onKeyDown={(e) => {
                    if (e.key === 'Escape' || e.key === 'Tab') {
                        setOpen(false);
                    }
                }}
            />
            {open && (
                <div className="absolute z-30 mt-1 w-full rounded-md border bg-popover p-1 text-sm shadow-md">
                    <ul className="max-h-52 overflow-y-auto">
                        {results.map((b) => (
                            <li key={b.code}>
                                <button
                                    type="button"
                                    className="w-full truncate rounded-sm px-2 py-1.5 text-left hover:bg-accent"
                                    onClick={() => pick(b.code, b.name)}
                                >
                                    <span className="font-mono font-medium">
                                        {b.code}
                                    </span>{' '}
                                    · {b.name}
                                </button>
                            </li>
                        ))}
                        {results.length === 0 && (
                            <li className="px-2 py-1.5 text-muted-foreground">
                                {t('central_master.form.bulk_none')}
                            </li>
                        )}
                    </ul>
                    <div className="border-t p-1">
                        {adding ? (
                            <div className="grid gap-2 p-1">
                                <Input
                                    className="font-mono"
                                    placeholder={t(
                                        'central_master.form.bulk_new_code',
                                    )}
                                    value={newCode}
                                    onChange={(e) => setNewCode(e.target.value)}
                                />
                                <Input
                                    placeholder={t(
                                        'central_master.form.bulk_new_name',
                                    )}
                                    value={newName}
                                    onChange={(e) => setNewName(e.target.value)}
                                />
                                {error && (
                                    <p className="text-xs text-destructive">
                                        {error}
                                    </p>
                                )}
                                <Button
                                    type="button"
                                    size="sm"
                                    disabled={saving || newCode.trim() === ''}
                                    onClick={() => void saveNew()}
                                >
                                    {t('central_master.form.bulk_new_save')}
                                </Button>
                            </div>
                        ) : (
                            <button
                                type="button"
                                className="flex w-full items-center gap-1 rounded-sm px-2 py-1.5 text-left text-primary hover:bg-accent"
                                onClick={() => {
                                    setNewCode(
                                        /^[A-Za-z0-9._-]+$/.test(query.trim())
                                            ? query.trim()
                                            : '',
                                    );
                                    setNewName('');
                                    setError(null);
                                    setAdding(true);
                                }}
                            >
                                <Plus className="size-4" />
                                {t('central_master.form.bulk_new')}
                            </button>
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}
