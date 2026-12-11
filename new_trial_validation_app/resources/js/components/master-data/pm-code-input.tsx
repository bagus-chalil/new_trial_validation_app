import { useEffect, useRef, useState } from 'react';
import MasterDataController from '@/actions/App/Http/Controllers/MasterDataController';
import { Input } from '@/components/ui/input';

type PmSuggestion = { code: string; name: string };

/**
 * One Packaging Material code. The PM master holds the whole iERP list (tens
 * of thousands of codes), so suggestions come from the server as the user
 * types; a code can also be typed or pasted straight in.
 */
export function PmCodeInput({
    id,
    value,
    onChange,
    placeholder,
    ariaLabel,
}: {
    id?: string;
    value: string;
    onChange: (code: string) => void;
    placeholder?: string;
    ariaLabel?: string;
}) {
    const [open, setOpen] = useState(false);
    const [results, setResults] = useState<PmSuggestion[]>([]);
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
                `${MasterDataController.pmSearch().url}?q=${encodeURIComponent(value)}`,
                {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                },
            )
                .then((r) => (r.ok ? r.json() : []))
                .then((rows: PmSuggestion[]) => setResults(rows))
                .catch(() => undefined);
        }, 250);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [value, open]);

    return (
        <div className="relative min-w-0" ref={boxRef}>
            <Input
                id={id}
                aria-label={ariaLabel}
                className="font-mono"
                placeholder={placeholder}
                value={value}
                autoComplete="off"
                onChange={(e) => {
                    onChange(e.target.value);
                    setOpen(true);
                }}
                onFocus={() => setOpen(true)}
                onKeyDown={(e) => {
                    if (e.key === 'Escape' || e.key === 'Tab') {
                        setOpen(false);
                    }
                }}
            />
            {open && results.length > 0 && (
                <ul className="absolute z-30 mt-1 max-h-60 w-full overflow-y-auto rounded-md border bg-popover p-1 text-sm shadow-md">
                    {results.map((pm) => (
                        <li key={pm.code}>
                            <button
                                type="button"
                                className="w-full truncate rounded-sm px-2 py-1.5 text-left hover:bg-accent"
                                onClick={() => {
                                    onChange(pm.code);
                                    setOpen(false);
                                }}
                            >
                                <span className="font-mono font-medium">
                                    {pm.code}
                                </span>{' '}
                                · {pm.name}
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
