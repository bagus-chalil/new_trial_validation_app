import { useEffect, useRef, useState } from 'react';
import { useTranslation } from '@/hooks/use-translation';

/**
 * Renders a .docx file as HTML inside the page (docx-preview, loaded only
 * when a preview is opened). Old binary .doc files cannot be read this way;
 * the caller only uses it for .docx.
 */
export function DocxPreview({ url }: { readonly url: string }) {
    const { t } = useTranslation();
    const ref = useRef<HTMLDivElement>(null);
    const [state, setState] = useState<'loading' | 'ready' | 'failed'>(
        'loading',
    );

    useEffect(() => {
        let cancelled = false;

        Promise.all([
            fetch(url, { credentials: 'same-origin' }).then((r) =>
                r.ok ? r.arrayBuffer() : Promise.reject(new Error('fetch')),
            ),
            import('docx-preview'),
        ])
            .then(async ([buffer, lib]) => {
                if (cancelled || !ref.current) {
                    return;
                }

                ref.current.innerHTML = '';
                await lib.renderAsync(buffer, ref.current, undefined, {
                    renderAltChunks: false,
                    ignoreFonts: true,
                    inWrapper: false,
                });

                if (!cancelled) {
                    setState('ready');
                }
            })
            .catch(() => !cancelled && setState('failed'));

        return () => {
            cancelled = true;
        };
    }, [url]);

    return (
        <div className="space-y-2">
            {state !== 'ready' && (
                <p className="p-4 text-sm text-muted-foreground">
                    {state === 'loading'
                        ? t('common.file_preview.loading')
                        : t('common.file_preview.failed')}
                </p>
            )}
            <div
                ref={ref}
                className="mx-auto max-w-[900px] bg-white p-6 text-black [&_table]:border-collapse [&_td]:border [&_td]:border-gray-300 [&_td]:p-1"
            />
            {state === 'ready' && (
                <p className="text-center text-xs text-muted-foreground">
                    {t('common.file_preview.docx_note')}
                </p>
            )}
        </div>
    );
}
