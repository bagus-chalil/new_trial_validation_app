import { Link } from '@inertiajs/react';
import {
    Bot,
    ChevronRight,
    LoaderCircle,
    RotateCcw,
    Send,
    Sparkles,
    ThumbsDown,
    ThumbsUp,
    X,
} from 'lucide-react';
import { Fragment, useEffect, useRef, useState } from 'react';
import TrialReportController from '@/actions/App/Http/Controllers/TrialReportController';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/hooks/use-translation';
import { postJson } from '@/lib/post-json';
import { cn } from '@/lib/utils';

type BotReply = {
    id: number;
    intent: string;
    interpreted_by_ai?: boolean;
    text: string;
    table?: BotTable | null;
    trials: { id: number; trial_code: string }[];
    suggestions: string[];
    follow_ups?: FollowUp[];
    context?: BotContext;
    can_explain?: boolean;
    auto_explain?: boolean;
};

type BotTable = {
    title: string;
    kind: 'bars' | 'list';
    rows: {
        label: string;
        text: string;
        share: number | null;
        ask: string | null;
        trial_id: number | null;
        /** Table search: the table the row comes from (when there are several) and all its columns. */
        source?: string | null;
        details?: { label: string; value: string }[];
    }[];
    more: number;
};

type FollowUp =
    | { type: 'ask'; label: string; question: string }
    | { type: 'link'; label: string; href: string };

/** Light conversation memory: the last trial / FG shown, sent back so "itu" / "that one" can be resolved. */
type BotContext = {
    trial_code?: string;
    fg_code?: string;
    data_question?: string;
};

type Explain =
    | { status: 'idle' }
    | { status: 'loading'; auto?: boolean }
    | { status: 'done'; text: string }
    | { status: 'error'; message: string };

type Rating = 1 | -1 | null;

type Message =
    | { role: 'user'; text: string }
    | { role: 'bot'; reply: BotReply; rated: Rating; explain: Explain }
    | { role: 'error'; text: string };

const EXAMPLE_KEYS = [
    'my_queue',
    'table_search',
    'data_types',
    'data_customers',
    'data_machines',
    'stuck_trials',
    'not_ok_hotspots',
];

const ROW_CLASS =
    'relative block w-full overflow-hidden rounded-md px-2 py-1.5 text-left text-xs';

/** Rows of a data answer: bars for numbers, plain lines for lists. A row opens its details when it can. */
function DataTable({
    table,
    busy,
    onPick,
}: {
    readonly table: BotTable;
    readonly busy: boolean;
    readonly onPick: (text: string) => void;
}) {
    const { t } = useTranslation();

    return (
        <div className="space-y-1.5 rounded-lg border p-2">
            <div>
                <p className="text-[11px] text-muted-foreground">
                    {t('ai.widget.understood_as')}
                </p>
                <p className="text-xs font-medium">{table.title}</p>
            </div>
            <ul className="space-y-1">
                {table.rows.map((row, i) => {
                    const body = (
                        <>
                            {row.share !== null && (
                                <span
                                    aria-hidden
                                    className="absolute inset-y-0 left-0 rounded-md bg-brand/15"
                                    style={{ width: `${row.share}%` }}
                                />
                            )}
                            <span className="relative flex items-center gap-2">
                                <span className="min-w-0 flex-1 break-words">
                                    {row.source && (
                                        <span className="block text-[11px] text-muted-foreground">
                                            {row.source}
                                        </span>
                                    )}
                                    {row.label}
                                </span>
                                <span className="shrink-0 font-semibold">
                                    {row.text}
                                </span>
                                {(row.ask !== null ||
                                    (row.trial_id !== null &&
                                        !row.details)) && (
                                    <ChevronRight className="size-3 shrink-0 text-muted-foreground" />
                                )}
                            </span>
                        </>
                    );

                    return (
                        <li key={i}>
                            {row.details ? (
                                <details className="group rounded-md bg-muted/50">
                                    <summary
                                        title={t('ai.widget.row_details')}
                                        className={cn(
                                            ROW_CLASS,
                                            'flex cursor-pointer list-none items-center gap-2 hover:bg-muted [&::-webkit-details-marker]:hidden',
                                        )}
                                    >
                                        <span className="min-w-0 flex-1">
                                            {body}
                                        </span>
                                        <ChevronRight className="size-3 shrink-0 text-muted-foreground transition-transform group-open:rotate-90" />
                                    </summary>
                                    <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 px-2 pt-1 pb-2 text-xs">
                                        {row.details.map((d) => (
                                            <Fragment key={d.label}>
                                                <dt className="text-muted-foreground">
                                                    {d.label}
                                                </dt>
                                                <dd className="min-w-0 break-words">
                                                    {d.value}
                                                </dd>
                                            </Fragment>
                                        ))}
                                    </dl>
                                    {row.trial_id !== null && (
                                        <Link
                                            href={
                                                TrialReportController.show(
                                                    row.trial_id,
                                                ).url
                                            }
                                            className="block px-2 pb-2 text-xs font-medium text-brand hover:underline"
                                        >
                                            {t('ai.widget.open_trial')} →
                                        </Link>
                                    )}
                                </details>
                            ) : row.trial_id !== null ? (
                                <Link
                                    href={
                                        TrialReportController.show(row.trial_id)
                                            .url
                                    }
                                    title={t('ai.widget.open_trial')}
                                    className={cn(
                                        ROW_CLASS,
                                        'bg-muted/50 hover:bg-muted',
                                    )}
                                >
                                    {body}
                                </Link>
                            ) : row.ask !== null ? (
                                <button
                                    type="button"
                                    disabled={busy}
                                    onClick={() => onPick(row.ask ?? '')}
                                    className={cn(
                                        ROW_CLASS,
                                        'bg-muted/50 hover:bg-muted disabled:opacity-60',
                                    )}
                                >
                                    {body}
                                </button>
                            ) : (
                                <div className={cn(ROW_CLASS, 'bg-muted/50')}>
                                    {body}
                                </div>
                            )}
                        </li>
                    );
                })}
            </ul>
            <p className="flex justify-between gap-2 text-[11px] text-muted-foreground">
                <span>
                    {table.rows.some(
                        (r) =>
                            r.ask !== null ||
                            r.trial_id !== null ||
                            r.details !== undefined,
                    )
                        ? t('ai.widget.row_hint')
                        : ''}
                </span>
                <span className="shrink-0">
                    {table.more > 0
                        ? t('ai.widget.more', { n: table.more })
                        : ''}
                </span>
            </p>
        </div>
    );
}

function SuggestionList({
    title,
    items,
    onPick,
}: {
    readonly title: string;
    readonly items: string[];
    readonly onPick: (text: string) => void;
}) {
    return (
        <div className="space-y-1">
            <p className="text-xs text-muted-foreground">{title}</p>
            {items.map((s) => (
                <button
                    key={s}
                    type="button"
                    onClick={() => onPick(s)}
                    className="block w-full rounded-md border px-2 py-1 text-left text-xs hover:bg-muted"
                >
                    {s}
                </button>
            ))}
        </div>
    );
}

export function BotWidget() {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const [question, setQuestion] = useState('');
    const [busy, setBusy] = useState(false);
    const [messages, setMessages] = useState<Message[]>([]);
    const [context, setContext] = useState<BotContext>({});
    const endRef = useRef<HTMLDivElement>(null);
    const lastQuestionRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        endRef.current?.scrollIntoView({ block: 'end' });
    }, [open]);

    // Keep the question on top, so a long answer is read from its beginning.
    useEffect(() => {
        lastQuestionRef.current?.scrollIntoView({ block: 'start' });
    }, [messages.length]);

    const lastQuestion = messages.findLastIndex((m) => m.role === 'user');

    function setRating(index: number, rated: Rating) {
        setMessages((m) =>
            m.map((msg, i) =>
                i === index && msg.role === 'bot' ? { ...msg, rated } : msg,
            ),
        );
    }

    async function ask(text: string, from?: number) {
        const trimmed = text.trim();

        if (!trimmed || busy) {
            return;
        }

        setQuestion('');
        setBusy(true);
        setMessages((m) => [...m, { role: 'user', text: trimmed }]);

        try {
            const reply = await postJson<BotReply>('/bot/ask', {
                question: trimmed,
                ...(from ? { from } : {}),
                ...(Object.keys(context).length > 0 ? { context } : {}),
            });
            setContext(reply.context ?? {});
            setMessages((m) => [
                ...m,
                {
                    role: 'bot',
                    reply,
                    rated: null,
                    // One answer only: while the AI words it, the template stays hidden (it returns if the AI fails).
                    explain:
                        reply.can_explain && reply.auto_explain
                            ? { status: 'loading', auto: true }
                            : { status: 'idle' },
                },
            ]);

            if (reply.can_explain && reply.auto_explain) {
                // user message sits at messages.length, this bot message right after it
                await explain(messages.length + 1, reply.id, true);
            }
        } catch {
            setMessages((m) => [
                ...m,
                { role: 'error', text: t('ai.widget.error') },
            ]);
        } finally {
            setBusy(false);
        }
    }

    function setExplain(index: number, explain: Explain) {
        setMessages((m) =>
            m.map((msg, i) =>
                i === index && msg.role === 'bot' ? { ...msg, explain } : msg,
            ),
        );
    }

    async function explain(index: number, id: number, auto = false) {
        setExplain(index, { status: 'loading', auto });

        // An automatic attempt that fails stays quiet: back to the manual button, not an error line.
        const failed = (message: string): Explain =>
            auto ? { status: 'idle' } : { status: 'error', message };

        try {
            const result = await postJson<{
                ok: boolean;
                text?: string;
                error?: string;
            }>(`/bot/${id}/explain`, {});
            setExplain(
                index,
                result.ok && result.text
                    ? { status: 'done', text: result.text }
                    : failed(result.error ?? t('ai.widget.explain_failed')),
            );
        } catch {
            setExplain(index, failed(t('ai.widget.explain_failed')));
        }
    }

    async function rate(index: number, id: number, feedback: 1 | -1) {
        setRating(index, feedback);

        try {
            await postJson(`/bot/${id}/rate`, { feedback });
        } catch {
            setRating(index, null);
        }
    }

    if (!open) {
        return (
            <Button
                type="button"
                size="icon"
                aria-label={t('ai.widget.open')}
                title={t('ai.widget.open')}
                onClick={() => setOpen(true)}
                className="fixed right-4 bottom-4 z-40 size-12 rounded-full bg-brand text-white shadow-lg hover:bg-brand/90 print:hidden"
            >
                <Bot className="size-6" />
            </Button>
        );
    }

    return (
        <section
            aria-label={t('ai.title')}
            className="fixed right-4 bottom-4 z-40 flex h-[40rem] max-h-[85vh] w-[26rem] max-w-[calc(100vw-2rem)] flex-col overflow-hidden rounded-xl border bg-background shadow-xl print:hidden"
        >
            <header className="flex items-center gap-2 bg-brand px-3 py-2 text-white">
                <Bot className="size-4" />
                <h2 className="flex-1 text-sm font-semibold">
                    {t('ai.title')}
                </h2>
                {messages.length > 0 && (
                    <button
                        type="button"
                        disabled={busy}
                        aria-label={t('ai.widget.restart')}
                        title={t('ai.widget.restart')}
                        onClick={() => {
                            setMessages([]);
                            setContext({});
                        }}
                        className="rounded p-1 hover:bg-white/20 disabled:opacity-50"
                    >
                        <RotateCcw className="size-4" />
                    </button>
                )}
                <button
                    type="button"
                    aria-label={t('ai.widget.close')}
                    onClick={() => setOpen(false)}
                    className="rounded p-1 hover:bg-white/20"
                >
                    <X className="size-4" />
                </button>
            </header>

            <div className="flex-1 space-y-3 overflow-y-auto p-3 text-sm">
                {messages.length === 0 && (
                    <>
                        <p className="text-muted-foreground">
                            {t('ai.widget.greeting')}
                        </p>
                        <SuggestionList
                            title={t('ai.widget.try_asking')}
                            items={EXAMPLE_KEYS.map((k) =>
                                t(`ai.examples.${k}`),
                            )}
                            onPick={(s) => void ask(s)}
                        />
                    </>
                )}

                {messages.map((msg, i) => {
                    if (msg.role === 'user') {
                        return (
                            <div
                                key={i}
                                ref={
                                    i === lastQuestion
                                        ? lastQuestionRef
                                        : undefined
                                }
                                className="flex justify-end"
                            >
                                <p className="max-w-[85%] rounded-lg bg-brand px-3 py-2 text-white">
                                    {msg.text}
                                </p>
                            </div>
                        );
                    }

                    if (msg.role === 'error') {
                        return (
                            <p key={i} className="text-destructive">
                                {msg.text}
                            </p>
                        );
                    }

                    const { reply, rated, explain: explained } = msg;
                    const isScan = reply.intent === 'table_search';

                    return (
                        <div key={i} className="space-y-2">
                            {!(
                                explained.status === 'done' ||
                                (explained.status === 'loading' &&
                                    explained.auto)
                            ) && (
                                <p className="rounded-lg bg-muted px-3 py-2 whitespace-pre-line">
                                    {reply.text}
                                </p>
                            )}

                            {explained.status === 'loading' && (
                                <p className="animate-pulse px-1 text-xs text-muted-foreground">
                                    {t(
                                        isScan
                                            ? 'ai.widget.scan_reading'
                                            : 'ai.widget.explaining',
                                    )}
                                </p>
                            )}
                            {explained.status === 'done' && (
                                <div className="rounded-lg bg-muted px-3 py-2">
                                    <p className="whitespace-pre-line">
                                        {explained.text}
                                    </p>
                                    <p
                                        className="mt-1 text-[11px] text-muted-foreground"
                                        title={t(
                                            isScan
                                                ? 'ai.widget.scan_by_ai_hint'
                                                : 'ai.widget.explained_by_ai_hint',
                                        )}
                                    >
                                        {t(
                                            isScan
                                                ? 'ai.widget.scan_by_ai'
                                                : 'ai.widget.explained_by_ai',
                                        )}
                                    </p>
                                </div>
                            )}

                            {reply.table && (
                                <DataTable
                                    table={reply.table}
                                    busy={busy}
                                    onPick={(q) => void ask(q)}
                                />
                            )}

                            {reply.interpreted_by_ai && (
                                <p
                                    className="px-1 text-[11px] text-muted-foreground"
                                    title={t('ai.widget.ai_interpreted_hint')}
                                >
                                    {t('ai.widget.ai_interpreted')}
                                </p>
                            )}

                            {reply.trials.length > 0 && (
                                <ul className="flex flex-wrap gap-1.5">
                                    {reply.trials.map((trial) => (
                                        <li key={trial.id}>
                                            <Link
                                                href={
                                                    TrialReportController.show(
                                                        trial.id,
                                                    ).url
                                                }
                                                title={t(
                                                    'ai.widget.open_trial',
                                                )}
                                                className="rounded-full border px-2 py-0.5 text-xs font-medium hover:bg-muted"
                                            >
                                                {trial.trial_code}
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            )}

                            {reply.can_explain && (
                                <div className="space-y-1.5">
                                    {explained.status === 'idle' && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                void explain(i, reply.id)
                                            }
                                            className="inline-flex items-center gap-1 rounded-full border border-brand/40 px-2.5 py-1 text-xs font-medium text-brand hover:bg-brand/10"
                                        >
                                            <Sparkles className="size-3" />
                                            {t('ai.widget.explain')}
                                        </button>
                                    )}
                                    {explained.status === 'error' && (
                                        <p className="px-1 text-xs text-muted-foreground">
                                            {explained.message}
                                        </p>
                                    )}
                                </div>
                            )}

                            {(reply.follow_ups?.length ?? 0) > 0 && (
                                <div className="space-y-1">
                                    <p className="text-xs text-muted-foreground">
                                        {t('ai.widget.next_steps')}
                                    </p>
                                    <div className="flex flex-wrap gap-1.5">
                                        {reply.follow_ups?.map((f) =>
                                            f.type === 'ask' ? (
                                                <button
                                                    key={f.label}
                                                    type="button"
                                                    disabled={busy}
                                                    onClick={() =>
                                                        void ask(f.question)
                                                    }
                                                    className="rounded-full border px-2.5 py-1 text-xs hover:bg-muted disabled:opacity-50"
                                                >
                                                    {f.label}
                                                </button>
                                            ) : (
                                                <Link
                                                    key={f.label}
                                                    href={f.href}
                                                    className="rounded-full border border-dashed px-2.5 py-1 text-xs hover:bg-muted"
                                                >
                                                    {f.label} →
                                                </Link>
                                            ),
                                        )}
                                    </div>
                                </div>
                            )}

                            {reply.suggestions.length > 0 && (
                                <SuggestionList
                                    title={t('ai.widget.try_asking')}
                                    items={reply.suggestions}
                                    onPick={(s) =>
                                        void ask(
                                            s,
                                            reply.intent === 'unknown'
                                                ? reply.id
                                                : undefined,
                                        )
                                    }
                                />
                            )}

                            <div className="flex items-center gap-1">
                                {([1, -1] as const).map((value) => {
                                    const label = t(
                                        value === 1
                                            ? 'ai.widget.helpful'
                                            : 'ai.widget.not_helpful',
                                    );

                                    return (
                                        <button
                                            key={value}
                                            type="button"
                                            disabled={rated !== null}
                                            aria-pressed={rated === value}
                                            aria-label={label}
                                            title={label}
                                            onClick={() =>
                                                void rate(i, reply.id, value)
                                            }
                                            className={cn(
                                                'rounded p-1 text-muted-foreground hover:bg-muted disabled:cursor-default disabled:hover:bg-transparent',
                                                rated === value &&
                                                    'text-foreground',
                                                rated !== null &&
                                                    rated !== value &&
                                                    'opacity-30',
                                            )}
                                        >
                                            {value === 1 ? (
                                                <ThumbsUp className="size-3.5" />
                                            ) : (
                                                <ThumbsDown className="size-3.5" />
                                            )}
                                        </button>
                                    );
                                })}
                                {rated !== null && (
                                    <span className="text-xs text-muted-foreground">
                                        {t(
                                            rated === 1
                                                ? 'ai.widget.thanks_up'
                                                : 'ai.widget.thanks_down',
                                        )}
                                    </span>
                                )}
                            </div>
                        </div>
                    );
                })}
                {busy && messages.at(-1)?.role === 'user' && (
                    <p
                        role="status"
                        className="flex w-fit items-center gap-2 rounded-lg bg-muted px-3 py-2 text-muted-foreground"
                    >
                        <LoaderCircle className="size-4 animate-spin" />
                        {t('ai.widget.reading')}
                    </p>
                )}
                <div ref={endRef} />
            </div>

            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    void ask(question);
                }}
                className="flex items-center gap-2 border-t p-2"
            >
                <Input
                    value={question}
                    maxLength={500}
                    placeholder={t('ai.widget.placeholder')}
                    onChange={(e) => setQuestion(e.target.value)}
                />
                <Button
                    type="submit"
                    size="icon"
                    disabled={busy || question.trim() === ''}
                    aria-label={t('ai.widget.send')}
                >
                    <Send className="size-4" />
                </Button>
            </form>
        </section>
    );
}
