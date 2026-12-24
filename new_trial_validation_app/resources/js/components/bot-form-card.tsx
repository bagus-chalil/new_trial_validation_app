import { Link } from '@inertiajs/react';
import { CircleCheck, ClipboardPen, TriangleAlert } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';

export type BotFormAction = 'answer' | 'skip' | 'edit' | 'save' | 'cancel';

/** One step of a form that is filled in by chat, as the server sends it. */
export type BotFormView = {
    step:
        | 'ask'
        | 'confirm'
        | 'question'
        | 'done'
        | 'cancelled'
        | 'denied'
        | 'expired';
    text: string;
    title?: string;
    token?: string;
    form?: string;
    rows?: { field: string; label: string; value: string }[];
    error?: string | null;
    warning?: string | null;
    hint?: string;
    field?: string;
    optional?: boolean;
    options?: { value: string; label: string }[];
    long?: boolean;
    position?: number;
    total?: number;
    href?: string;
    link?: string;
};

export const isFormOpen = (view: BotFormView) =>
    view.step === 'ask' || view.step === 'confirm';

/** Only the newest step can be used; earlier ones stay readable above it. */
export function BotFormCard({
    view,
    active,
    busy,
    onAction,
}: {
    readonly view: BotFormView;
    readonly active: boolean;
    readonly busy: boolean;
    readonly onAction: (
        action: BotFormAction,
        shown: string,
        value?: string,
    ) => void;
}) {
    const { t } = useTranslation();

    if (!isFormOpen(view)) {
        return (
            <div className="space-y-2 rounded-lg bg-muted px-3 py-2">
                <p className="flex items-start gap-2">
                    {view.step === 'done' && (
                        <CircleCheck className="mt-0.5 size-4 shrink-0 text-emerald-600 dark:text-emerald-400" />
                    )}
                    <span className="min-w-0 break-words">{view.text}</span>
                </p>
                {view.href && (
                    <Link
                        href={view.href}
                        className="inline-block text-xs font-medium text-brand hover:underline"
                    >
                        {view.link} →
                    </Link>
                )}
            </div>
        );
    }

    if (!active) {
        // An earlier summary says nothing the newer one does not.
        if (view.step === 'confirm') {
            return null;
        }

        return (
            <p className="rounded-lg bg-muted px-3 py-2 text-muted-foreground">
                {view.text}
            </p>
        );
    }

    const confirming = view.step === 'confirm';

    return (
        <div className="space-y-2.5 rounded-lg border border-brand/40 p-3">
            <p className="flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
                <ClipboardPen className="size-3.5 shrink-0" />
                <span className="flex-1">{view.title}</span>
                {!confirming && (
                    <span className="shrink-0">
                        {t('ai.widget.form.progress', {
                            n: view.position ?? 1,
                            total: view.total ?? 1,
                        })}
                    </span>
                )}
            </p>

            {(view.rows?.length ?? 0) > 0 && (
                <dl className="divide-y rounded-md bg-muted/50 px-2 text-xs">
                    {view.rows?.map((row) => (
                        <div
                            key={row.field}
                            className="flex items-start gap-2 py-1.5"
                        >
                            <dt className="w-24 shrink-0 text-muted-foreground">
                                {row.label}
                            </dt>
                            <dd className="min-w-0 flex-1 font-medium break-words whitespace-pre-line">
                                {row.value}
                            </dd>
                            {confirming && (
                                <button
                                    type="button"
                                    disabled={busy}
                                    aria-label={`${t('ai.widget.form.edit')} ${row.label}`}
                                    onClick={() =>
                                        onAction(
                                            'edit',
                                            `${t('ai.widget.form.edit')} ${row.label}`,
                                            row.field,
                                        )
                                    }
                                    className="shrink-0 font-medium text-brand hover:underline disabled:opacity-50"
                                >
                                    {t('ai.widget.form.edit')}
                                </button>
                            )}
                        </div>
                    ))}
                </dl>
            )}

            <div>
                <p className={confirming ? '' : 'font-medium'}>{view.text}</p>
                {view.hint && (
                    <p className="mt-0.5 text-xs text-muted-foreground">
                        {view.hint}
                    </p>
                )}
            </div>

            {view.warning && (
                <p className="flex items-start gap-1.5 rounded-md bg-amber-500/15 px-2 py-1.5 text-xs">
                    <TriangleAlert className="mt-0.5 size-3.5 shrink-0 text-amber-600 dark:text-amber-400" />
                    <span className="min-w-0 break-words">{view.warning}</span>
                </p>
            )}
            {view.error && (
                <p
                    role="alert"
                    className="text-xs text-destructive dark:text-red-400"
                >
                    {view.error}
                </p>
            )}

            {(view.options?.length ?? 0) > 0 && (
                <div className="flex flex-col gap-1">
                    {view.options?.map((option) => (
                        <button
                            key={option.value}
                            type="button"
                            disabled={busy}
                            onClick={() =>
                                onAction('answer', option.label, option.value)
                            }
                            className="rounded-md border px-2 py-1.5 text-left text-xs hover:bg-muted disabled:opacity-50"
                        >
                            {option.label}
                        </button>
                    ))}
                </div>
            )}

            <div className="flex flex-wrap items-center gap-2">
                {confirming && (
                    <Button
                        type="button"
                        size="sm"
                        disabled={busy}
                        onClick={() =>
                            onAction('save', t('ai.widget.form.save'))
                        }
                    >
                        {t('ai.widget.form.save')}
                    </Button>
                )}
                {!confirming && view.optional && (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        disabled={busy}
                        onClick={() =>
                            onAction('skip', t('ai.widget.form.skip'))
                        }
                    >
                        {t('ai.widget.form.skip')}
                    </Button>
                )}
                <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    disabled={busy}
                    onClick={() =>
                        onAction('cancel', t('ai.widget.form.cancel'))
                    }
                >
                    {t('ai.widget.form.cancel')}
                </Button>
            </div>
        </div>
    );
}
