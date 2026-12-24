import { Form } from '@inertiajs/react';
import { History, MessageSquare, Send } from 'lucide-react';
import { useState } from 'react';
import ValidationJourneyCommentController from '@/actions/App/Http/Controllers/ValidationJourneyCommentController';
import { AssistedTextarea } from '@/components/assisted-textarea';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';

export type ThreadEntry = {
    key: string;
    kind: 'comment' | 'change';
    at: string;
    by: string | null;
    dept: string | null;
    stage: number | null;
    body: string;
    mentions: string[];
    change_type: string | null;
};

const DEPTS = ['PRNI', 'RNI', 'PIE', 'QA', 'PPIC'];

export function JourneyComments({
    caseId,
    thread,
    canComment,
}: {
    caseId: number;
    thread: ThreadEntry[];
    canComment: boolean;
}) {
    const { t } = useTranslation();
    const [filter, setFilter] = useState<number | null>(null);
    const stages = [1, 2, 3, 4, 5, 6];
    const shown =
        filter === null ? thread : thread.filter((e) => e.stage === filter);

    return (
        <section className="overflow-hidden rounded-xl border bg-card">
            <div className="border-b p-5">
                <h2 className="flex items-center gap-2 text-base font-semibold">
                    <MessageSquare className="size-4 text-muted-foreground" />
                    {t('journey.comments.title')}
                </h2>
                <p className="mt-1 text-sm text-muted-foreground">
                    {t('journey.comments.hint')}
                </p>
            </div>

            {canComment && (
                <Form
                    {...ValidationJourneyCommentController.store.form(caseId)}
                    options={{ preserveScroll: true }}
                    resetOnSuccess
                    className="grid gap-3 border-b p-5"
                >
                    {({ processing, errors }) => (
                        <>
                            <AssistedTextarea
                                name="body"
                                rows={3}
                                placeholder={t('journey.comments.placeholder')}
                            />
                            <InputError message={errors.body} />
                            <div className="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
                                <label className="flex items-center gap-2">
                                    <span className="text-muted-foreground">
                                        {t('journey.comments.stage')}
                                    </span>
                                    <select
                                        name="stage"
                                        defaultValue=""
                                        className="h-8 rounded-md border bg-background px-2 text-sm"
                                    >
                                        <option value="">
                                            {t('journey.comments.general')}
                                        </option>
                                        {stages.map((s) => (
                                            <option key={s} value={s}>
                                                {s}.{' '}
                                                {t(
                                                    `journey.comments.stages.${s}`,
                                                )}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <span className="text-muted-foreground">
                                    {t('journey.comments.mention')}
                                </span>
                                {DEPTS.map((d) => (
                                    <label
                                        key={d}
                                        className="flex items-center gap-1.5"
                                    >
                                        <input
                                            type="checkbox"
                                            name="mentions[]"
                                            value={d}
                                        />
                                        {d}
                                    </label>
                                ))}
                                <Button
                                    type="submit"
                                    size="sm"
                                    className="ml-auto"
                                    disabled={processing}
                                >
                                    <Send className="size-3.5" />
                                    {t('journey.comments.send')}
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            )}

            <div className="flex flex-wrap gap-1.5 px-5 pt-4">
                {[null, ...stages].map((s) => (
                    <button
                        key={s ?? 'all'}
                        type="button"
                        onClick={() => setFilter(s)}
                        className={`rounded-full border px-2.5 py-0.5 text-xs transition-colors ${
                            filter === s
                                ? 'border-brand bg-brand/10 font-semibold'
                                : 'text-muted-foreground hover:bg-muted'
                        }`}
                    >
                        {s === null
                            ? t('journey.comments.all')
                            : `${s}. ${t(`journey.comments.stages.${s}`)}`}
                    </button>
                ))}
            </div>

            <ul className="space-y-2 p-5">
                {shown.length === 0 && (
                    <li className="text-sm text-muted-foreground">
                        {t('journey.comments.empty')}
                    </li>
                )}
                {shown.map((e) => (
                    <li
                        key={e.key}
                        className="rounded-lg border bg-muted/20 p-3 text-sm"
                    >
                        <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                            {e.kind === 'change' ? (
                                <span className="flex items-center gap-1 rounded bg-amber-500/15 px-1.5 py-0.5 font-semibold text-amber-700 dark:text-amber-300">
                                    <History className="size-3" />
                                    {t('journey.comments.change')}:{' '}
                                    {t(`risk.change.types.${e.change_type}`)}
                                </span>
                            ) : (
                                e.dept && (
                                    <span className="rounded bg-brand/10 px-1.5 py-0.5 font-semibold">
                                        {e.dept}
                                    </span>
                                )
                            )}
                            {e.by && <span>{e.by}</span>}
                            <span>· {e.at}</span>
                            {e.stage !== null && (
                                <span>
                                    · {e.stage}.{' '}
                                    {t(`journey.comments.stages.${e.stage}`)}
                                </span>
                            )}
                        </div>
                        <p className="mt-1 whitespace-pre-line">{e.body}</p>
                        {e.mentions.length > 0 && (
                            <p className="mt-1 text-xs text-muted-foreground">
                                @ {e.mentions.join(', ')}
                            </p>
                        )}
                    </li>
                ))}
            </ul>
        </section>
    );
}
