import { usePage } from '@inertiajs/react';
import { LoaderCircle, Sparkles, Undo2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ComponentProps } from 'react';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { useTranslation } from '@/hooks/use-translation';
import { postJson } from '@/lib/post-json';

const MIN_CHARS = 10;
const MAX_CHARS = 2000;

type State =
    | { status: 'idle' }
    | { status: 'working' }
    | { status: 'message'; text: string }
    | { status: 'suggestion'; original: string; text: string }
    | { status: 'applied'; original: string };

/** Set the value the way typing does, so controlled and uncontrolled fields both notice. */
function setNativeValue(element: HTMLTextAreaElement, value: string) {
    Object.getOwnPropertyDescriptor(
        HTMLTextAreaElement.prototype,
        'value',
    )?.set?.call(element, value);
    element.dispatchEvent(new Event('input', { bubbles: true }));
}

/**
 * Drop-in Textarea with "Rapikan dengan AI" under it. The suggestion is shown next to the user's own text and
 * only replaces it when they press "Pakai"; it can be undone. Without the AI service it is a plain Textarea.
 */
export function AssistedTextarea({
    assistField,
    onInput,
    ...props
}: ComponentProps<'textarea'> & {
    /** Plain field name that gives the AI context; defaults to the input's own name. */
    readonly assistField?: string;
}) {
    const { t } = useTranslation();
    const { aiFormAssist } = usePage<{ aiFormAssist?: boolean }>().props;
    const ref = useRef<HTMLTextAreaElement>(null);
    const [length, setLength] = useState(
        String(props.value ?? props.defaultValue ?? '').trim().length,
    );
    const [state, setState] = useState<State>({ status: 'idle' });
    const mounted = useRef(true);

    useEffect(() => {
        mounted.current = true;

        return () => {
            mounted.current = false;
        };
    }, []);

    if (!aiFormAssist || props.disabled || props.readOnly) {
        return <Textarea onInput={onInput} {...props} />;
    }

    const current =
        props.value === undefined ? length : String(props.value).trim().length;

    async function polish() {
        const original = ref.current?.value.trim() ?? '';
        setState({ status: 'working' });

        let next: State;

        try {
            const result = await postJson<{
                ok: boolean;
                text?: string;
                error?: string;
            }>('/ai/polish-text', {
                text: original,
                field: assistField ?? props.name ?? '',
            });

            if (!result.ok || !result.text) {
                next = {
                    status: 'message',
                    text: result.error ?? t('assist.failed'),
                };
            } else if (result.text.trim() === original) {
                next = { status: 'message', text: t('assist.same') };
            } else {
                next = { status: 'suggestion', original, text: result.text };
            }
        } catch (error) {
            next = {
                status: 'message',
                text: t(
                    error instanceof Error && error.message === '429'
                        ? 'assist.busy'
                        : 'assist.failed',
                ),
            };
        }

        if (mounted.current) {
            setState(next);
        }
    }

    function replaceWith(text: string, next: State) {
        if (ref.current) {
            setNativeValue(ref.current, text);
            ref.current.focus();
        }

        setState(next);
    }

    return (
        <div className="grid w-full min-w-0 gap-1.5">
            <Textarea
                {...props}
                ref={ref}
                onInput={(e) => {
                    setLength(e.currentTarget.value.trim().length);
                    // Typing on makes an open suggestion stale.
                    setState((s) =>
                        s.status === 'working' ? s : { status: 'idle' },
                    );
                    onInput?.(e);
                }}
            />

            {state.status === 'idle' &&
                current >= MIN_CHARS &&
                current <= MAX_CHARS && (
                    <button
                        type="button"
                        title={t('assist.hint')}
                        onClick={() => void polish()}
                        className="inline-flex w-fit items-center gap-1.5 rounded-full border border-brand/40 px-3 py-1 text-xs font-medium text-brand hover:bg-brand/10"
                    >
                        <Sparkles className="size-3.5" />
                        {t('assist.button')}
                    </button>
                )}

            <div aria-live="polite" className="empty:hidden">
                {state.status === 'working' && (
                    <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
                        <LoaderCircle className="size-3.5 animate-spin" />
                        {t('assist.working')}
                    </p>
                )}
                {state.status === 'message' && (
                    <p className="text-xs text-muted-foreground">
                        {state.text}
                    </p>
                )}
                {state.status === 'applied' && (
                    <p className="flex flex-wrap items-center gap-2 text-xs text-emerald-700 dark:text-emerald-400">
                        {t('assist.applied')}
                        <button
                            type="button"
                            onClick={() =>
                                replaceWith(state.original, { status: 'idle' })
                            }
                            className="inline-flex items-center gap-1 font-medium underline"
                        >
                            <Undo2 className="size-3" />
                            {t('assist.undo')}
                        </button>
                    </p>
                )}
                {state.status === 'suggestion' && (
                    <div className="grid gap-3 rounded-lg border border-brand/30 bg-brand/5 p-3 text-sm">
                        <p className="flex items-center gap-1.5 font-medium">
                            <Sparkles className="size-4 text-brand" />
                            {t('assist.title')}
                        </p>
                        <div className="grid gap-1">
                            <p className="text-xs text-muted-foreground">
                                {t('assist.original')}
                            </p>
                            <p className="break-words whitespace-pre-line text-muted-foreground">
                                {state.original}
                            </p>
                        </div>
                        <div className="grid gap-1">
                            <p className="text-xs text-muted-foreground">
                                {t('assist.suggestion')}
                            </p>
                            <p className="font-medium break-words whitespace-pre-line">
                                {state.text}
                            </p>
                        </div>
                        <p className="text-xs text-muted-foreground">
                            {t('assist.check_note')}
                        </p>
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                size="sm"
                                onClick={() =>
                                    replaceWith(state.text, {
                                        status: 'applied',
                                        original: state.original,
                                    })
                                }
                            >
                                {t('assist.use')}
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => setState({ status: 'idle' })}
                            >
                                {t('assist.dismiss')}
                            </Button>
                        </div>
                    </div>
                )}
            </div>
        </div>
    );
}
