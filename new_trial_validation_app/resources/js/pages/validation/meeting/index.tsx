import { Head, Link, router } from '@inertiajs/react';
import { CheckCircle2, Clock, Gavel, Users } from 'lucide-react';
import { useState } from 'react';
import { AssistedTextarea } from '@/components/assisted-textarea';
import Heading from '@/components/heading';
import { JourneyTabs } from '@/components/journey-tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { AiDraftBox } from '@/components/validation/ai-draft-box';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';

type Dept = 'prni' | 'rni_formulator' | 'rni_ct' | 'pie';

type AgendaCard = {
    dept: Dept;
    closed: boolean;
    risk: string | null;
    trial_recommendation: string | null;
    ct_conclusion: string | null;
};

type AgendaItem = {
    case_id: number;
    journey_no: string;
    product_name: string;
    status: string;
    reasons: string[];
    suggested_risk: string | null;
    scope_draft: string | null;
    cards: AgendaCard[];
    waiting_me: string[];
};

type Tab = 'meeting' | 'direct' | 'waiting_ct' | 'incomplete';

const RISK_STYLE: Record<string, string> = {
    Low: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
    Medium: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
    High: 'bg-rose-500/15 text-rose-700 dark:text-rose-300',
};

function composeScope(cards: AgendaCard[], edits: Record<string, string>) {
    return cards
        .map(
            (c) =>
                [
                    c.dept,
                    (edits[c.dept] ?? c.trial_recommendation ?? '').trim(),
                ] as const,
        )
        .filter(([, text]) => text !== '')
        .map(([dept, text]) => `${dept.toUpperCase()}: ${text}`)
        .join('\n');
}

function MeetingCard({
    item,
    canConfirm,
    levels,
    index,
}: {
    item: AgendaItem;
    canConfirm: boolean;
    levels: string[];
    index: number;
}) {
    const { t } = useTranslation();
    const [edits, setEdits] = useState<Record<string, string>>({});
    const [risk, setRisk] = useState(item.suggested_risk ?? 'Medium');
    const [scope, setScope] = useState<string | null>(null);
    const [note, setNote] = useState('');
    const [busy, setBusy] = useState(false);

    const scopeValue = scope ?? composeScope(item.cards, edits);

    const saveRec = (dept: Dept) => {
        const text = edits[dept];

        if (text === undefined) {
            return;
        }

        setBusy(true);
        router.put(
            `/journey/${item.case_id}/risk-assessment/depts/${dept}/recommendation`,
            { trial_recommendation: text },
            {
                preserveScroll: true,
                preserveState: true,
                onFinish: () => setBusy(false),
            },
        );
    };

    const confirm = () => {
        setBusy(true);
        router.post(
            `/journey/${item.case_id}/risk-assessment/confirm`,
            {
                final_risk: risk,
                final_trial_scope: scopeValue,
                final_note: note,
                via_meeting: 1,
            },
            {
                preserveScroll: true,
                preserveState: true,
                onFinish: () => setBusy(false),
            },
        );
    };

    return (
        <Card
            style={{ animationDelay: `${index * 60}ms` }}
            className={cn(
                'flex animate-in flex-col duration-500 fill-mode-backwards fade-in slide-in-from-bottom-2',
                item.waiting_me.length > 0 &&
                    'border-brand/60 ring-1 ring-brand/30',
            )}
        >
            <CardContent className="flex flex-1 flex-col gap-4 p-5">
                <div className="flex items-start justify-between gap-2">
                    <div>
                        <Link
                            href={`/journey/${item.case_id}`}
                            className="font-semibold underline underline-offset-2"
                        >
                            {item.journey_no}
                        </Link>
                        <p className="text-sm text-muted-foreground">
                            {item.product_name}
                        </p>
                    </div>
                    <div className="flex flex-wrap justify-end gap-1">
                        {item.reasons.map((r) => (
                            <Badge
                                key={r}
                                variant="outline"
                                className="border-rose-500/40 text-rose-700 dark:text-rose-300"
                            >
                                {t(`risk.meeting.reasons.${r}`)}
                            </Badge>
                        ))}
                        {item.waiting_me.includes('confirm') && (
                            <Badge className="animate-pulse bg-brand text-white">
                                {t('risk.waiting.badge')}
                            </Badge>
                        )}
                    </div>
                </div>

                <div className="space-y-2">
                    <p className="text-xs font-semibold text-muted-foreground uppercase">
                        {t('risk.meeting.recommendations')}
                    </p>
                    {item.cards.map((c) => {
                        const value =
                            edits[c.dept] ?? c.trial_recommendation ?? '';
                        const dirty =
                            edits[c.dept] !== undefined &&
                            edits[c.dept] !== (c.trial_recommendation ?? '');

                        return (
                            <div
                                key={c.dept}
                                className="space-y-1 rounded-lg border p-2.5"
                            >
                                <div className="flex items-center justify-between gap-2 text-xs">
                                    <span className="font-semibold">
                                        {t(`risk.depts.${c.dept}.name`)}
                                    </span>
                                    <span className="flex items-center gap-1.5">
                                        {c.ct_conclusion && (
                                            <span className="rounded bg-muted px-1.5 py-0.5">
                                                {t(
                                                    `risk.ct_values.${c.ct_conclusion}`,
                                                )}
                                            </span>
                                        )}
                                        <span
                                            className={cn(
                                                'rounded-full px-2 py-0.5 font-semibold',
                                                c.risk
                                                    ? RISK_STYLE[c.risk]
                                                    : 'bg-muted',
                                            )}
                                        >
                                            {c.risk ??
                                                t('risk.meeting.unfilled')}
                                        </span>
                                    </span>
                                </div>
                                {canConfirm ? (
                                    <div className="flex items-end gap-2">
                                        <AssistedTextarea
                                            assistField="note"
                                            rows={2}
                                            value={value}
                                            onChange={(e) =>
                                                setEdits((p) => ({
                                                    ...p,
                                                    [c.dept]: e.target.value,
                                                }))
                                            }
                                            className="text-sm"
                                        />
                                        {dirty && (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                disabled={
                                                    busy || value.trim() === ''
                                                }
                                                onClick={() => saveRec(c.dept)}
                                            >
                                                {t('risk.meeting.save')}
                                            </Button>
                                        )}
                                    </div>
                                ) : (
                                    <p className="text-sm whitespace-pre-line">
                                        {value || '-'}
                                    </p>
                                )}
                            </div>
                        );
                    })}
                </div>

                {canConfirm && (
                    <div className="mt-auto space-y-2 border-t pt-3">
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="text-xs font-medium">
                                {t('risk.meeting.final_risk')}
                            </span>
                            {levels.map((l) => (
                                <button
                                    key={l}
                                    type="button"
                                    onClick={() => setRisk(l)}
                                    className={cn(
                                        'rounded-full px-3 py-1 text-xs font-semibold ring-1 transition-all',
                                        risk === l
                                            ? `${RISK_STYLE[l]} ring-current`
                                            : 'text-muted-foreground ring-transparent hover:bg-muted',
                                    )}
                                >
                                    {l}
                                </button>
                            ))}
                            {item.suggested_risk && (
                                <span className="text-xs text-muted-foreground">
                                    {t('risk.meeting.suggested')}:{' '}
                                    {item.suggested_risk}
                                </span>
                            )}
                        </div>
                        <AssistedTextarea
                            assistField="note"
                            rows={3}
                            value={scopeValue}
                            onChange={(e) => setScope(e.target.value)}
                            placeholder={t('risk.meeting.scope')}
                        />
                        <p className="text-xs text-muted-foreground">
                            {t('risk.meeting.scope_hint')}
                        </p>
                        <AssistedTextarea
                            assistField="note"
                            rows={2}
                            value={note}
                            onChange={(e) => setNote(e.target.value)}
                            placeholder={t('risk.meeting.note')}
                        />
                        <Button
                            className="w-full transition-transform active:scale-95"
                            disabled={
                                busy ||
                                (risk !== 'Low' && scopeValue.trim() === '')
                            }
                            onClick={confirm}
                        >
                            <Gavel className="size-4" />
                            {t('risk.meeting.confirm')}
                        </Button>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}

function CompactList({ items, hint }: { items: AgendaItem[]; hint?: string }) {
    const { t } = useTranslation();

    if (items.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                {t('risk.meeting.empty.other')}
            </p>
        );
    }

    return (
        <div className="space-y-2">
            {hint && <p className="text-sm text-muted-foreground">{hint}</p>}
            <div className="grid gap-3 lg:grid-cols-2">
                {items.map((item) => (
                    <Card
                        key={item.case_id}
                        className={cn(
                            item.waiting_me.length > 0 && 'border-brand/60',
                        )}
                    >
                        <CardContent className="flex items-center justify-between gap-3 p-4">
                            <div>
                                <Link
                                    href={`/journey/${item.case_id}`}
                                    className="font-medium underline underline-offset-2"
                                >
                                    {item.journey_no}
                                </Link>
                                <p className="text-xs text-muted-foreground">
                                    {item.product_name}
                                </p>
                            </div>
                            <div className="flex flex-wrap justify-end gap-1">
                                {item.waiting_me.length > 0 && (
                                    <Badge className="animate-pulse bg-brand text-white">
                                        {t('risk.waiting.badge')}
                                    </Badge>
                                )}
                                {item.cards
                                    .filter((c) => !c.closed)
                                    .map((c) => (
                                        <Badge key={c.dept} variant="outline">
                                            {t(`risk.depts.${c.dept}.name`)}
                                        </Badge>
                                    ))}
                            </div>
                        </CardContent>
                    </Card>
                ))}
            </div>
        </div>
    );
}

export default function MeetingIndex({
    meeting,
    direct,
    waitingCt,
    incomplete,
    canConfirm,
    levels,
    aiEnabled,
}: {
    meeting: AgendaItem[];
    direct: AgendaItem[];
    waitingCt: AgendaItem[];
    incomplete: AgendaItem[];
    canConfirm: boolean;
    levels: string[];
    aiEnabled: boolean;
}) {
    const { t } = useTranslation();
    const [tab, setTab] = useState<Tab>('meeting');

    const tabs: { key: Tab; items: AgendaItem[]; icon: typeof Gavel }[] = [
        { key: 'meeting', items: meeting, icon: Gavel },
        { key: 'direct', items: direct, icon: CheckCircle2 },
        { key: 'waiting_ct', items: waitingCt, icon: Clock },
        { key: 'incomplete', items: incomplete, icon: Users },
    ];

    return (
        <>
            <Head title={t('risk.meeting.title')} />
            <div className="space-y-6 p-4">
                <JourneyTabs active="meeting" />

                <Heading
                    title={t('risk.meeting.title')}
                    description={t('risk.meeting.subtitle')}
                />

                {aiEnabled && (meeting.length > 0 || direct.length > 0) && (
                    <AiDraftBox
                        runUrl="/validation/meeting/ai-summary"
                        rateUrl={(draftId) =>
                            `/validation/meeting/ai-summary/${draftId}/rate`
                        }
                        i18nPrefix="risk.meeting.ai"
                    />
                )}

                <div className="flex flex-wrap gap-2">
                    {tabs.map(({ key, items, icon: Icon }) => (
                        <button
                            key={key}
                            type="button"
                            onClick={() => setTab(key)}
                            className={cn(
                                'flex items-center gap-2 rounded-full border px-4 py-1.5 text-sm font-medium transition-all',
                                tab === key
                                    ? 'border-brand bg-brand/10 text-brand'
                                    : 'text-muted-foreground hover:bg-muted',
                            )}
                        >
                            <Icon className="size-4" />
                            {t(`risk.meeting.tabs.${key}`)}
                            <span className="rounded-full bg-muted px-2 text-xs">
                                {items.length}
                            </span>
                        </button>
                    ))}
                </div>

                {tab === 'meeting' &&
                    (meeting.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('risk.meeting.empty.meeting')}
                        </p>
                    ) : (
                        <div className="grid items-stretch gap-4 lg:grid-cols-2">
                            {meeting.map((item, i) => (
                                <MeetingCard
                                    key={item.case_id}
                                    item={item}
                                    canConfirm={canConfirm}
                                    levels={levels}
                                    index={i}
                                />
                            ))}
                        </div>
                    ))}
                {tab === 'direct' && (
                    <CompactList
                        items={direct}
                        hint={t('risk.meeting.direct_hint')}
                    />
                )}
                {tab === 'waiting_ct' && (
                    <CompactList
                        items={waitingCt}
                        hint={t('risk.meeting.later')}
                    />
                )}
                {tab === 'incomplete' && <CompactList items={incomplete} />}
            </div>
        </>
    );
}
