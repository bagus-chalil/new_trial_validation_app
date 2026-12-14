import { useState } from 'react';
import ValidationFase3Controller from '@/actions/App/Http/Controllers/ValidationFase3Controller';
import { FgPicker } from '@/components/fg-picker';
import type { FgOption } from '@/components/fg-picker';
import { useTranslation } from '@/hooks/use-translation';

export type PickedFg = { product_id: number; fg_code: string; name: string };

function xsrfToken(): string {
    const match = /(?:^|;\s*)XSRF-TOKEN=([^;]*)/.exec(document.cookie);

    return match ? decodeURIComponent(match[1]) : '';
}

/**
 * The one place a product is chosen. There is no separate product master any
 * more: this searches the central FG master (all FGs, on the server) and,
 * because stored records still point at the legacy products row, asks the
 * server for that row's id when an FG is actually picked.
 *
 * `fgCode` + `label` describe the current selection (either may be missing for
 * old records); `onChange` receives the products id as a string ('' = cleared)
 * and the picked FG.
 */
export function FgProductPicker({
    productId,
    fgCode,
    label,
    onChange,
    invalid,
    disabled,
    bulkOnly,
}: {
    productId: string;
    fgCode?: string | null;
    label?: string | null;
    onChange: (productId: string, fg: PickedFg | null) => void;
    invalid?: boolean;
    disabled?: boolean;
    /** Mixing only needs a Bulk code: search the Bulk master instead of the FG master. */
    bulkOnly?: boolean;
}) {
    const { t } = useTranslation();
    const [picked, setPicked] = useState<PickedFg | null>(null);
    const [failed, setFailed] = useState(false);

    // A freshly picked FG wins over what the page loaded with.
    const shownCode = picked?.fg_code ?? fgCode ?? '';
    const shownName = picked?.name ?? label ?? '';
    const value =
        productId === '' ? '' : shownCode || shownName || `#${productId}`;

    async function pick(fg: FgOption | null) {
        setFailed(false);

        if (fg === null) {
            setPicked(null);
            onChange('', null);

            return;
        }

        try {
            const response = await fetch(
                ValidationFase3Controller.fgResolve().url,
                {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-XSRF-TOKEN': xsrfToken(),
                    },
                    body: JSON.stringify({
                        fg_code: fg.fg_code,
                        kind: fg.kind ?? 'fg',
                    }),
                },
            );

            if (!response.ok) {
                throw new Error('resolve failed');
            }

            const data = (await response.json()) as PickedFg;
            setPicked(data);
            onChange(String(data.product_id), data);
        } catch {
            setFailed(true);
        }
    }

    if (disabled) {
        return (
            <div className="rounded-md border px-3 py-2 text-sm">
                <span className="font-medium">{shownCode}</span>
                {shownName ? ` · ${shownName}` : ''}
            </div>
        );
    }

    return (
        <div className="grid min-w-0 gap-1">
            <FgPicker
                value={value}
                selectedLabel={shownCode ? shownName : null}
                onChange={(fg) => void pick(fg)}
                searchUrl={
                    ValidationFase3Controller.fgSearch().url +
                    (bulkOnly ? '?bulk_only=1' : '')
                }
                invalid={invalid}
            />
            {failed && (
                <p className="text-xs text-destructive">
                    {t('central_master.pick_failed')}
                </p>
            )}
        </div>
    );
}
