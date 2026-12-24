import { router } from '@inertiajs/react';
import { useState } from 'react';
import { AssistedTextarea } from '@/components/assisted-textarea';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { AiDraftBox } from '@/components/validation/ai-draft-box';
import { useTranslation } from '@/hooks/use-translation';

export type LoopStep = {
    step: string;
    state: 'pending' | 'done' | 'skipped';
    ref_id: number | null;
    ref_label: string | null;
    note: string | null;
};

export type FeedbackLoop = {
    id: number;
    trigger_type: string;
    ipc_batch_no: string | null;
    trigger_note: string | null;
    status: 'Open' | 'Closed';
    opened_at: string | null;
    closed_at: string | null;
    close_note: string | null;
    steps: LoopStep[];
    can_close: boolean;
};

type Candidates = Record<string, Record<string, string>>;

type IpcBatch = {
    no_batch: string;
    im_outcomes?: { rule_key: string; outcome: string }[];
};

const NONE = '__none__';

function stateClassName(state: string): string {
    if (state === 'done') {
        return 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-200';
    }

    if (state === 'skipped') {
        return 'bg-muted text-muted-foreground';
    }

    return 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200';
}

function post(
    url: string,
    data: Record<string, unknown>,
    onDone: () => void,
    onErrors: (errors: Record<string, string>) => void,
    method: 'post' | 'put' = 'post',
) {
    router[method](url, data as never, {
        preserveScroll: true,
        onSuccess: onDone,
        onError: onErrors,
    });
}

function OpenDialog({
    caseId,
    ipcBatches,
    open,
    onOpenChange,
}: {
    caseId: number;
    ipcBatches: IpcBatch[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const { t } = useTranslation();
    const options: { value: string; label: string }[] = [
        { value: 'manual|', label: t('journey.loop.trigger.manual') },
    ];

    for (const batch of ipcBatches) {
        const outcomes = (batch.im_outcomes ?? []).map((o) => o.outcome);

        if (outcomes.includes('FAIL')) {
            options.push({
                value: `ipc_fail|${batch.no_batch}`,
                label: `${t('journey.loop.trigger.ipc_fail')} · ${batch.no_batch}`,
            });
        }

        if (outcomes.includes('REVIEW')) {
            options.push({
                value: `ipc_review|${batch.no_batch}`,
                label: `${t('journey.loop.trigger.ipc_review')} · ${batch.no_batch}`,
            });
        }
    }

    const [trigger, setTrigger] = useState('manual|');
    const [note, setNote] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});

    function submit() {
        const [type, batch] = trigger.split('|');
        post(
            `/journey/${caseId}/feedback-loops`,
            {
                trigger_type: type,
                ipc_batch_no: batch || null,
                trigger_note: note || null,
            },
            () => {
                setNote('');
                setErrors({});
                onOpenChange(false);
            },
            setErrors,
        );
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{t('journey.loop.open_title')}</DialogTitle>
                </DialogHeader>
                <div className="space-y-3">
                    <div className="grid gap-1.5">
                        <Label>{t('journey.loop.trigger_type')}</Label>
                        <Select value={trigger} onValueChange={setTrigger}>
                            <SelectTrigger className="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {options.map((o) => (
                                    <SelectItem key={o.value} value={o.value}>
                                        {o.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        {errors.ipc_batch_no && (
                            <p className="text-xs text-destructive">
                                {errors.ipc_batch_no}
                            </p>
                        )}
                    </div>
                    <div className="grid gap-1.5">
                        <Label>{t('journey.loop.note')}</Label>
                        <AssistedTextarea
                            assistField="note"
                            value={note}
                            onChange={(e) => setNote(e.target.value)}
                            rows={3}
                        />
                    </div>
                </div>
                <DialogFooter>
                    <Button onClick={submit}>{t('journey.loop.open')}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function StepDialog({
    caseId,
    loop,
    step,
    candidates,
    onClose,
}: {
    caseId: number;
    loop: FeedbackLoop;
    step: LoopStep;
    candidates: Record<string, string>;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const [state, setState] = useState<string>(
        step.state === 'pending' ? 'done' : step.state,
    );
    const [ref, setRef] = useState<string>(
        step.ref_id === null ? NONE : String(step.ref_id),
    );
    const [note, setNote] = useState(step.note ?? '');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const entries = Object.entries(candidates);

    function submit(next: string) {
        post(
            `/journey/${caseId}/feedback-loops/${loop.id}/steps/${step.step}`,
            {
                state: next,
                ref_id: next === 'done' && ref !== NONE ? Number(ref) : null,
                note: note || null,
            },
            onClose,
            setErrors,
            'put',
        );
    }

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {t(`journey.loop.steps.${step.step}`)}
                    </DialogTitle>
                </DialogHeader>
                <div className="space-y-3">
                    <div className="grid gap-1.5">
                        <Label>
                            {t('journey.loop.state.done')} /{' '}
                            {t('journey.loop.skip')}
                        </Label>
                        <Select value={state} onValueChange={setState}>
                            <SelectTrigger className="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="done">
                                    {t('journey.loop.state.done')}
                                </SelectItem>
                                <SelectItem value="skipped">
                                    {t('journey.loop.state.skipped')}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    {state === 'done' && (
                        <div className="grid gap-1.5">
                            <Label>{t('journey.loop.document')}</Label>
                            <Select value={ref} onValueChange={setRef}>
                                <SelectTrigger className="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={NONE}>-</SelectItem>
                                    {entries.map(([id, label]) => (
                                        <SelectItem key={id} value={id}>
                                            {label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            {entries.length === 0 && (
                                <p className="text-xs text-muted-foreground">
                                    {t('journey.loop.none_available')}
                                </p>
                            )}
                            {errors.ref_id && (
                                <p className="text-xs text-destructive">
                                    {errors.ref_id}
                                </p>
                            )}
                        </div>
                    )}
                    <div className="grid gap-1.5">
                        <Label>
                            {state === 'skipped'
                                ? t('journey.loop.reason')
                                : t('journey.loop.note')}
                        </Label>
                        <AssistedTextarea
                            assistField="note"
                            value={note}
                            onChange={(e) => setNote(e.target.value)}
                            rows={3}
                        />
                        {errors.note && (
                            <p className="text-xs text-destructive">
                                {errors.note}
                            </p>
                        )}
                    </div>
                </div>
                <DialogFooter className="gap-2">
                    {step.state !== 'pending' && (
                        <Button
                            variant="outline"
                            onClick={() => submit('pending')}
                        >
                            {t('journey.loop.clear')}
                        </Button>
                    )}
                    <Button onClick={() => submit(state)}>
                        {t('journey.loop.save')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/**
 * "AI draft suggestion" for an open loop: the Vision Service words a first reading of the IPC
 * outcome and the FG history. Advice text only; nothing is saved or linked from here.
 */
function LoopAiDraft({ caseId, loopId }: { caseId: number; loopId: number }) {
    const base = `/journey/${caseId}/feedback-loops/${loopId}/ai-draft`;

    return (
        <AiDraftBox
            runUrl={base}
            rateUrl={(draftId) => `${base}/${draftId}/rate`}
            i18nPrefix="journey.loop.ai"
        />
    );
}

function LoopCard({
    caseId,
    loop,
    candidates,
    canManage,
    aiEnabled,
}: {
    caseId: number;
    loop: FeedbackLoop;
    candidates: Candidates;
    canManage: boolean;
    aiEnabled: boolean;
}) {
    const { t, formatDateOnly } = useTranslation();
    const [editing, setEditing] = useState<LoopStep | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});

    return (
        <div className="space-y-2 rounded-md border p-3 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <Badge
                    variant="secondary"
                    className={
                        loop.status === 'Open'
                            ? 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200'
                            : 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-200'
                    }
                >
                    {t(`journey.loop.status.${loop.status}`)}
                </Badge>
                <span className="font-medium">
                    {t(`journey.loop.trigger.${loop.trigger_type}`)}
                    {loop.ipc_batch_no ? ` · ${loop.ipc_batch_no}` : ''}
                </span>
                <span className="text-xs text-muted-foreground">
                    {t('journey.loop.opened')}{' '}
                    {loop.opened_at ? formatDateOnly(loop.opened_at) : '-'}
                    {loop.closed_at
                        ? ` · ${t('journey.loop.closed')} ${formatDateOnly(loop.closed_at)}`
                        : ''}
                </span>
            </div>
            {loop.trigger_note && (
                <p className="text-xs text-muted-foreground">
                    {loop.trigger_note}
                </p>
            )}
            <ol className="grid gap-2 md:grid-cols-4">
                {loop.steps.map((step, index) => (
                    <li key={step.step} className="rounded-md bg-muted/40 p-2">
                        <div className="text-xs text-muted-foreground">
                            {index + 1}. {t(`journey.loop.steps.${step.step}`)}
                        </div>
                        <Badge
                            variant="secondary"
                            className={stateClassName(step.state)}
                        >
                            {t(`journey.loop.state.${step.state}`)}
                        </Badge>
                        {step.ref_label && (
                            <div className="mt-1 text-xs">{step.ref_label}</div>
                        )}
                        {step.note && (
                            <div className="mt-1 text-xs text-muted-foreground">
                                {step.note}
                            </div>
                        )}
                        {canManage && loop.status === 'Open' && (
                            <Button
                                variant="outline"
                                size="sm"
                                className="mt-2"
                                onClick={() => setEditing(step)}
                            >
                                {t('journey.loop.link')}
                            </Button>
                        )}
                    </li>
                ))}
            </ol>
            {aiEnabled && canManage && loop.status === 'Open' && (
                <LoopAiDraft caseId={caseId} loopId={loop.id} />
            )}
            {errors.status && (
                <p className="text-xs text-destructive">{errors.status}</p>
            )}
            {canManage && loop.status === 'Open' && loop.can_close && (
                <Button
                    size="sm"
                    onClick={() =>
                        post(
                            `/journey/${caseId}/feedback-loops/${loop.id}/close`,
                            {},
                            () => setErrors({}),
                            setErrors,
                        )
                    }
                >
                    {t('journey.loop.close')}
                </Button>
            )}
            {loop.close_note && (
                <p className="text-xs text-muted-foreground">
                    {loop.close_note}
                </p>
            )}
            {editing && (
                <StepDialog
                    caseId={caseId}
                    loop={loop}
                    step={editing}
                    candidates={candidates[editing.step] ?? {}}
                    onClose={() => setEditing(null)}
                />
            )}
        </div>
    );
}

/** Conditional quality feedback loop on a Case (Tahap 9). */
export function CaseFeedbackLoops({
    caseId,
    loops,
    candidates,
    canManage,
    aiEnabled,
    ipcBatches,
}: {
    caseId: number;
    loops: FeedbackLoop[];
    candidates: Candidates | null;
    canManage: boolean;
    aiEnabled: boolean;
    ipcBatches: IpcBatch[];
}) {
    const { t } = useTranslation();
    const [opening, setOpening] = useState(false);

    // The migration may not have run on this server yet: hide the card.
    if (candidates === null) {
        return null;
    }

    return (
        <Card>
            <CardHeader className="flex flex-row items-start justify-between gap-4">
                <div className="space-y-1.5">
                    <CardTitle>{t('journey.loop.title')}</CardTitle>
                    <CardDescription>
                        {t('journey.loop.description')}
                    </CardDescription>
                </div>
                {canManage && (
                    <Button size="sm" onClick={() => setOpening(true)}>
                        {t('journey.loop.open')}
                    </Button>
                )}
            </CardHeader>
            <CardContent className="space-y-3">
                {loops.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        {t('journey.loop.empty')}
                    </p>
                )}
                {loops.map((loop) => (
                    <LoopCard
                        key={loop.id}
                        caseId={caseId}
                        loop={loop}
                        candidates={candidates}
                        canManage={canManage}
                        aiEnabled={aiEnabled}
                    />
                ))}
            </CardContent>
            {opening && (
                <OpenDialog
                    caseId={caseId}
                    ipcBatches={ipcBatches}
                    open={opening}
                    onOpenChange={setOpening}
                />
            )}
        </Card>
    );
}
