import { Head, Link } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowRight,
    ChevronRight,
    ClipboardCheck,
    FlaskConical,
    Gauge,
    Layers,
    LoaderCircle,
    Repeat2,
    ScanLine,
    ShieldCheck,
    Sparkles,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import TrialReportController from '@/actions/App/Http/Controllers/TrialReportController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import { index as journeyIndex } from '@/routes/journey';
import { index as readinessIndex } from '@/routes/validation/readiness';

type StageKey = 'pie' | 'trial' | 'im' | 'ipc';
type StageCount = { state: string; count: number };
type AttentionItem = { fg_code: string; name: string };
type Attention = {
    key: string;
    severity: 'high' | 'medium' | 'low';
    count: number;
    items: AttentionItem[];
};

type Overview = {
    cards: Record<
        'tracked' | 'trial_in_review' | 'im_effective' | 'ipc_active',
        number
    >;
    extra: Record<
        'loops_open' | 'ipc_fail' | 'ipc_review' | 'needs_attention',
        number
    >;
    lowRisk: { total: number; no_trial: number; avoided: number };
    stages: Record<StageKey, StageCount[]>;
    attention: Attention[];
    health: { score: number; flow: { key: StageKey; percent: number }[] };
    ipcAvailable: boolean;
    watch: {
        baseline: boolean;
        total: number;
        items: WatchItem[];
        stalled: { total: number; items: WatchItem[] };
    };
};

type WatchItem = {
    trial_id: number;
    trial_code: string;
    stage: 'review' | 'approval';
    department: string | null;
    waited_hours: number;
    typical_hours: number;
    slow_hours: number;
};

type Props = {
    overview: Overview;
    aiEnabled: boolean;
    generatedAt: string;
};

const GOOD = new Set(['ready', 'pass', 'pass_client', 'effective', 'complete']);
const BAD = new Set(['fail', 'rejected']);
const WARN = new Set([
    'waiting_client',
    'revision',
    'scheduled',
    'in_review',
    'in_progress',
    'active',
    'draft',
    'pending',
]);

// Segment fill + legend dot per state tone (kept in sync with the readiness matrix badges).
function tone(state: string): { bar: string; dot: string } {
    if (GOOD.has(state)) {
        return { bar: 'bg-emerald-500', dot: 'bg-emerald-500' };
    }

    if (BAD.has(state)) {
        return { bar: 'bg-rose-500', dot: 'bg-rose-500' };
    }

    if (WARN.has(state)) {
        return { bar: 'bg-amber-400', dot: 'bg-amber-400' };
    }

    return {
        bar: 'bg-slate-300 dark:bg-slate-600',
        dot: 'bg-slate-300 dark:bg-slate-600',
    };
}

const STAGE_META: Record<
    StageKey,
    { icon: typeof Layers; accent: string; ring: string }
> = {
    pie: {
        icon: Layers,
        accent: 'text-sky-600 dark:text-sky-400',
        ring: 'bg-sky-500/10',
    },
    trial: {
        icon: FlaskConical,
        accent: 'text-violet-600 dark:text-violet-400',
        ring: 'bg-violet-500/10',
    },
    im: {
        icon: ClipboardCheck,
        accent: 'text-teal-600 dark:text-teal-400',
        ring: 'bg-teal-500/10',
    },
    ipc: {
        icon: ScanLine,
        accent: 'text-amber-600 dark:text-amber-400',
        ring: 'bg-amber-500/10',
    },
};

const SEVERITY_STYLE: Record<Attention['severity'], string> = {
    high: 'border-l-rose-500 bg-rose-500/5',
    medium: 'border-l-amber-400 bg-amber-400/5',
    low: 'border-l-sky-400 bg-sky-400/5',
};

const SEVERITY_BADGE: Record<Attention['severity'], string> = {
    high: 'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-200',
    medium: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200',
    low: 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-200',
};

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}

function readinessHref(stage: StageKey, state: string): string {
    return readinessIndex({ query: { [stage]: state } }).url;
}

function Kpi({
    label,
    value,
    icon: Icon,
    accent,
    href,
    emphasis,
}: {
    label: string;
    value: number;
    icon: typeof Layers;
    accent: string;
    href?: string;
    emphasis?: boolean;
}) {
    const body = (
        <Card
            className={cn(
                'h-full overflow-hidden transition-shadow hover:shadow-md',
                emphasis && value > 0 && 'ring-1 ring-rose-500/40',
            )}
        >
            <CardContent className="flex items-center gap-4 p-4">
                <span
                    className={cn(
                        'flex size-11 shrink-0 items-center justify-center rounded-xl bg-muted',
                        accent,
                    )}
                >
                    <Icon className="size-5" />
                </span>
                <div className="min-w-0">
                    <div className="text-3xl leading-none font-semibold tabular-nums">
                        {value}
                    </div>
                    <div className="mt-1 truncate text-xs text-muted-foreground">
                        {label}
                    </div>
                </div>
            </CardContent>
        </Card>
    );

    return href ? (
        <Link href={href} className="block">
            {body}
        </Link>
    ) : (
        body
    );
}

function StageCard({
    stage,
    counts,
    percent,
}: {
    stage: StageKey;
    counts: StageCount[];
    percent: number | undefined;
}) {
    const { t } = useTranslation();
    const meta = STAGE_META[stage];
    const Icon = meta.icon;
    const total = counts.reduce((sum, c) => sum + c.count, 0);
    const visible = counts.filter((c) => c.count > 0);

    return (
        <Card className="h-full">
            <CardHeader className="pb-3">
                <div className="flex items-center gap-3">
                    <span
                        className={cn(
                            'flex size-9 items-center justify-center rounded-lg',
                            meta.ring,
                            meta.accent,
                        )}
                    >
                        <Icon className="size-[18px]" />
                    </span>
                    <div className="min-w-0 flex-1">
                        <CardTitle className="truncate text-sm">
                            {t(`overview.lifecycle.${stage}`)}
                        </CardTitle>
                        <div className="text-xs text-muted-foreground">
                            {percent !== undefined
                                ? `${percent}% · ${t(`overview.health.gate.${stage}`)}`
                                : ''}
                        </div>
                    </div>
                </div>
            </CardHeader>
            <CardContent className="space-y-3">
                <div className="flex h-2.5 w-full overflow-hidden rounded-full bg-muted">
                    {visible.map((c) => (
                        <Link
                            key={c.state}
                            href={readinessHref(stage, c.state)}
                            title={`${t(`readiness.state.${stage}.${c.state}`)}: ${c.count}`}
                            className={cn(
                                'h-full transition-opacity hover:opacity-70',
                                tone(c.state).bar,
                            )}
                            style={{ width: `${(c.count / total) * 100}%` }}
                        />
                    ))}
                </div>
                <ul className="space-y-1.5">
                    {visible.length === 0 && (
                        <li className="text-xs text-muted-foreground">-</li>
                    )}
                    {visible.map((c) => (
                        <li key={c.state}>
                            <Link
                                href={readinessHref(stage, c.state)}
                                className="flex items-center gap-2 rounded-md px-1.5 py-1 text-xs hover:bg-muted"
                            >
                                <span
                                    className={cn(
                                        'size-2 shrink-0 rounded-full',
                                        tone(c.state).dot,
                                    )}
                                />
                                <span className="min-w-0 flex-1 truncate">
                                    {t(`readiness.state.${stage}.${c.state}`)}
                                </span>
                                <span className="font-medium tabular-nums">
                                    {c.count}
                                </span>
                            </Link>
                        </li>
                    ))}
                </ul>
            </CardContent>
        </Card>
    );
}

function HealthRing({ score }: { score: number }) {
    const radius = 52;
    const circumference = 2 * Math.PI * radius;
    const color =
        score >= 66
            ? 'stroke-emerald-500'
            : score >= 33
              ? 'stroke-amber-400'
              : 'stroke-rose-500';

    return (
        <div className="relative size-36 shrink-0">
            <svg viewBox="0 0 128 128" className="size-full -rotate-90">
                <circle
                    cx="64"
                    cy="64"
                    r={radius}
                    fill="none"
                    strokeWidth="12"
                    className="stroke-muted"
                />
                <circle
                    cx="64"
                    cy="64"
                    r={radius}
                    fill="none"
                    strokeWidth="12"
                    strokeLinecap="round"
                    strokeDasharray={circumference}
                    strokeDashoffset={circumference * (1 - score / 100)}
                    className={cn('transition-all duration-700', color)}
                />
            </svg>
            <div className="absolute inset-0 flex flex-col items-center justify-center">
                <span className="text-4xl font-semibold tabular-nums">
                    {score}
                </span>
                <span className="text-[10px] tracking-wide text-muted-foreground uppercase">
                    / 100
                </span>
            </div>
        </div>
    );
}

function AiPanel({ enabled }: { enabled: boolean }) {
    const { t } = useTranslation();
    const [state, setState] = useState<{
        loading: boolean;
        text?: string;
        cached?: boolean;
        error?: string;
    }>({ loading: false });

    const run = async () => {
        setState({ loading: true });

        try {
            const response = await fetch('/validation/overview/summary', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': xsrfToken(),
                },
            });
            const data = (await response.json().catch(() => ({}))) as {
                ok?: boolean;
                text?: string;
                cached?: boolean;
                error?: string;
            };

            setState(
                data.ok && data.text
                    ? { loading: false, text: data.text, cached: data.cached }
                    : {
                          loading: false,
                          error: data.error ?? t('insight.errors.failed'),
                      },
            );
        } catch {
            setState({ loading: false, error: t('insight.errors.network') });
        }
    };

    return (
        <Card className="relative overflow-hidden border-violet-500/30">
            <div className="pointer-events-none absolute -top-16 -right-16 size-48 rounded-full bg-violet-500/15 blur-3xl" />
            <CardHeader className="relative flex flex-row flex-wrap items-start gap-3">
                <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-violet-500 to-fuchsia-500 text-white shadow-sm">
                    <Sparkles className="size-5" />
                </span>
                <div className="min-w-0 flex-1 space-y-1">
                    <CardTitle className="text-base">
                        {t('overview.ai.title')}
                    </CardTitle>
                    <p className="text-xs text-muted-foreground">
                        {t('overview.ai.subtitle')}
                    </p>
                </div>
                {enabled && (
                    <Button
                        type="button"
                        size="sm"
                        onClick={() => void run()}
                        disabled={state.loading}
                        className="gap-1.5"
                    >
                        {state.loading ? (
                            <LoaderCircle className="size-4 animate-spin" />
                        ) : (
                            <Sparkles className="size-4" />
                        )}
                        {state.loading
                            ? t('overview.ai.busy')
                            : state.text
                              ? t('overview.ai.button_again')
                              : t('overview.ai.button')}
                    </Button>
                )}
            </CardHeader>
            <CardContent className="relative space-y-2">
                {!enabled && (
                    <p className="text-sm text-muted-foreground">
                        {t('overview.ai.disabled')}
                    </p>
                )}
                {state.loading && (
                    <p className="text-xs text-muted-foreground">
                        {t('overview.ai.wait_hint')}
                    </p>
                )}
                {state.error && (
                    <p className="text-sm text-rose-600 dark:text-rose-400">
                        {state.error}
                    </p>
                )}
                {state.text && (
                    <div className="rounded-lg border bg-background/70 p-4">
                        <div className="mb-2 flex items-center gap-2 text-xs font-medium text-violet-700 dark:text-violet-300">
                            {t('overview.ai.label')}
                            {state.cached && (
                                <span className="font-normal text-muted-foreground">
                                    · {t('overview.ai.cached')}
                                </span>
                            )}
                        </div>
                        <p className="text-sm leading-relaxed whitespace-pre-line">
                            {state.text}
                        </p>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}

function Section({
    title,
    subtitle,
    children,
}: {
    title: string;
    subtitle?: string;
    children: ReactNode;
}) {
    return (
        <section className="space-y-3">
            <div>
                <h2 className="text-base font-semibold">{title}</h2>
                {subtitle && (
                    <p className="text-xs text-muted-foreground">{subtitle}</p>
                )}
            </div>
            {children}
        </section>
    );
}

export default function QualityOverview({
    overview,
    aiEnabled,
    generatedAt,
}: Props) {
    const { t, formatDate } = useTranslation();
    const percentOf = (key: StageKey) =>
        overview.health.flow.find((f) => f.key === key)?.percent;
    const stageKeys: StageKey[] = ['pie', 'trial', 'im', 'ipc'];

    return (
        <>
            <Head title={t('overview.title')} />

            <div className="space-y-8 p-4">
                {/* Hero */}
                <div className="relative overflow-hidden rounded-2xl border bg-gradient-to-br from-slate-900 via-slate-800 to-indigo-950 p-6 text-white shadow-sm md:p-8">
                    <div className="pointer-events-none absolute -right-20 -bottom-24 size-72 rounded-full bg-violet-500/30 blur-3xl" />
                    <div className="pointer-events-none absolute -top-24 left-1/3 size-64 rounded-full bg-sky-500/20 blur-3xl" />
                    <div className="relative flex flex-wrap items-center gap-6">
                        <div className="min-w-0 flex-1 space-y-2">
                            <div className="flex items-center gap-2 text-xs tracking-widest text-sky-200 uppercase">
                                <ShieldCheck className="size-4" />
                                QAC SuperApp
                            </div>
                            <h1 className="text-2xl font-semibold md:text-3xl">
                                {t('overview.title')}
                            </h1>
                            <p className="max-w-2xl text-sm text-slate-300">
                                {t('overview.subtitle')}
                            </p>
                            <div className="flex flex-wrap items-center gap-2 pt-2">
                                <Button
                                    asChild
                                    size="sm"
                                    variant="secondary"
                                    className="gap-1.5"
                                >
                                    <Link href={readinessIndex().url}>
                                        {t('overview.open_readiness')}
                                        <ArrowRight className="size-4" />
                                    </Link>
                                </Button>
                                <Button
                                    asChild
                                    size="sm"
                                    variant="ghost"
                                    className="text-slate-200 hover:bg-white/10 hover:text-white"
                                >
                                    <Link href={journeyIndex().url}>
                                        {t('overview.open_journey')}
                                    </Link>
                                </Button>
                                <span className="text-xs text-slate-400">
                                    {t('overview.updated', {
                                        time: formatDate(generatedAt),
                                    })}
                                </span>
                            </div>
                        </div>
                        <div className="flex items-center gap-4 rounded-2xl bg-white/5 p-4 ring-1 ring-white/10 backdrop-blur">
                            <HealthRing score={overview.health.score} />
                            <div className="max-w-40 space-y-1">
                                <div className="flex items-center gap-1.5 text-sm font-medium">
                                    <Gauge className="size-4 text-sky-300" />
                                    {t('overview.health.title')}
                                </div>
                                <p className="text-[11px] leading-snug text-slate-400">
                                    {t('overview.health.hint')}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                {!overview.ipcAvailable && (
                    <div className="flex items-center gap-2 rounded-lg border border-amber-400/50 bg-amber-400/10 px-4 py-2 text-sm">
                        <AlertTriangle className="size-4 text-amber-500" />
                        {t('overview.ipc_unavailable')}
                    </div>
                )}

                {/* KPI */}
                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <Kpi
                        label={t('overview.kpi.tracked')}
                        value={overview.cards.tracked}
                        icon={Layers}
                        accent="text-slate-600 dark:text-slate-300"
                        href={readinessIndex().url}
                    />
                    <Kpi
                        label={t('overview.kpi.trial')}
                        value={overview.cards.trial_in_review}
                        icon={FlaskConical}
                        accent={STAGE_META.trial.accent}
                        href={readinessHref('trial', 'in_review')}
                    />
                    <Kpi
                        label={t('overview.kpi.im')}
                        value={overview.cards.im_effective}
                        icon={ClipboardCheck}
                        accent={STAGE_META.im.accent}
                        href={readinessHref('im', 'effective')}
                    />
                    <Kpi
                        label={t('overview.kpi.ipc')}
                        value={overview.cards.ipc_active}
                        icon={ScanLine}
                        accent={STAGE_META.ipc.accent}
                        href={readinessHref('ipc', 'active')}
                    />
                    <Kpi
                        label={t('overview.kpi.attention')}
                        value={overview.extra.needs_attention}
                        icon={AlertTriangle}
                        accent="text-rose-600 dark:text-rose-400"
                        emphasis
                    />
                    <Kpi
                        label={t('overview.kpi.loops')}
                        value={overview.extra.loops_open}
                        icon={Repeat2}
                        accent="text-indigo-600 dark:text-indigo-400"
                    />
                    <Kpi
                        label={t('overview.kpi.ipc_issue')}
                        value={
                            overview.extra.ipc_fail + overview.extra.ipc_review
                        }
                        icon={ScanLine}
                        accent="text-rose-600 dark:text-rose-400"
                        emphasis
                    />
                    <Kpi
                        label={t('overview.kpi.low_risk')}
                        value={overview.lowRisk.avoided}
                        icon={ShieldCheck}
                        accent="text-emerald-600 dark:text-emerald-400"
                    />
                </div>

                {/* Lifecycle lane */}
                <Section
                    title={t('overview.lifecycle.title')}
                    subtitle={t('overview.lifecycle.subtitle')}
                >
                    <div className="grid items-stretch gap-3 lg:grid-cols-[1fr_auto_1fr_auto_1fr_auto_1fr]">
                        {stageKeys.map((key, i) => (
                            <FragmentWithArrow key={key} showArrow={i > 0}>
                                <StageCard
                                    stage={key}
                                    counts={overview.stages[key]}
                                    percent={percentOf(key)}
                                />
                            </FragmentWithArrow>
                        ))}
                    </div>
                    <div className="flex items-center gap-2 rounded-xl border border-dashed bg-muted/40 px-4 py-3 text-xs text-muted-foreground">
                        <Repeat2 className="size-4 shrink-0 text-indigo-500" />
                        {t('overview.lifecycle.feedback')}
                    </div>
                </Section>

                {/* Attention + AI */}
                <div className="grid gap-6 xl:grid-cols-5">
                    <div className="xl:col-span-3">
                        <Section
                            title={t('overview.attention.title')}
                            subtitle={t('overview.attention.subtitle')}
                        >
                            {overview.attention.length === 0 ? (
                                <Card>
                                    <CardContent className="flex items-center gap-3 p-6 text-sm text-muted-foreground">
                                        <ShieldCheck className="size-5 text-emerald-500" />
                                        {t('overview.attention.empty')}
                                    </CardContent>
                                </Card>
                            ) : (
                                <div className="space-y-3">
                                    {overview.attention.map((a) => (
                                        <div
                                            key={a.key}
                                            className={cn(
                                                'rounded-xl border border-l-4 p-4',
                                                SEVERITY_STYLE[a.severity],
                                            )}
                                        >
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="font-medium">
                                                    {t(
                                                        `overview.attention.${a.key}.title`,
                                                    )}
                                                </span>
                                                <Badge
                                                    variant="secondary"
                                                    className={
                                                        SEVERITY_BADGE[
                                                            a.severity
                                                        ]
                                                    }
                                                >
                                                    {t(
                                                        `overview.attention.severity.${a.severity}`,
                                                    )}
                                                </Badge>
                                                <span className="ml-auto text-2xl font-semibold tabular-nums">
                                                    {a.count}
                                                </span>
                                            </div>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {t(
                                                    `overview.attention.${a.key}.hint`,
                                                )}
                                            </p>
                                            <div className="mt-3 flex flex-wrap gap-1.5">
                                                {a.items.map((item) => (
                                                    <Link
                                                        key={item.fg_code}
                                                        href={
                                                            readinessIndex({
                                                                query: {
                                                                    q: item.fg_code,
                                                                },
                                                            }).url
                                                        }
                                                        title={item.name}
                                                        className="rounded-md border bg-background px-2 py-1 font-mono text-xs hover:bg-muted"
                                                    >
                                                        {item.fg_code}
                                                    </Link>
                                                ))}
                                                {a.count > a.items.length && (
                                                    <span className="px-1 py-1 text-xs text-muted-foreground">
                                                        {t(
                                                            'overview.attention.more',
                                                            {
                                                                count:
                                                                    a.count -
                                                                    a.items
                                                                        .length,
                                                            },
                                                        )}
                                                    </span>
                                                )}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </Section>
                    </div>
                    <div className="xl:col-span-2">
                        <AiPanel enabled={aiEnabled} />
                    </div>
                </div>

                {/* Process watch (advisory) */}
                <Section
                    title={t('overview.watch.title')}
                    subtitle={t('overview.watch.subtitle')}
                >
                    {!overview.watch.baseline ||
                    (overview.watch.total === 0 &&
                        overview.watch.stalled.total === 0) ? (
                        <Card>
                            <CardContent className="flex items-center gap-3 p-6 text-sm text-muted-foreground">
                                <ShieldCheck className="size-5 text-emerald-500" />
                                {t(
                                    overview.watch.baseline
                                        ? 'overview.watch.empty'
                                        : 'overview.watch.no_baseline',
                                )}
                            </CardContent>
                        </Card>
                    ) : (
                        <div className="space-y-4">
                            {overview.watch.total === 0 ? (
                                <p className="px-1 text-sm text-muted-foreground">
                                    {t('overview.watch.empty_recent')}
                                </p>
                            ) : (
                                <WatchList
                                    items={overview.watch.items}
                                    total={overview.watch.total}
                                    tone="amber"
                                />
                            )}
                            {overview.watch.stalled.total > 0 && (
                                <details className="rounded-xl border bg-card p-3">
                                    <summary className="cursor-pointer text-sm text-muted-foreground">
                                        {t('overview.watch.stalled', {
                                            count: overview.watch.stalled.total,
                                            ratio: 4,
                                        })}
                                    </summary>
                                    <div className="mt-3">
                                        <WatchList
                                            items={overview.watch.stalled.items}
                                            total={overview.watch.stalled.total}
                                            tone="slate"
                                            moreKey="overview.watch.stalled_more"
                                        />
                                    </div>
                                </details>
                            )}
                        </div>
                    )}
                </Section>
            </div>
        </>
    );
}

function WatchList({
    items,
    total,
    tone,
    moreKey = 'overview.watch.more',
}: {
    items: WatchItem[];
    total: number;
    tone: 'amber' | 'slate';
    moreKey?: string;
}) {
    const { t } = useTranslation();
    const border =
        tone === 'amber' ? 'border-l-amber-500' : 'border-l-slate-400';
    const hours =
        tone === 'amber'
            ? 'text-amber-700 dark:text-amber-400'
            : 'text-muted-foreground';

    return (
        <div className="grid gap-2 md:grid-cols-2">
            {items.map((item) => (
                <Link
                    key={item.trial_id}
                    href={TrialReportController.show(item.trial_id).url}
                    className={`flex flex-wrap items-center gap-x-3 gap-y-1 rounded-xl border border-l-4 bg-card p-3 text-sm hover:bg-muted/50 ${border}`}
                >
                    <span className="font-mono text-xs font-medium">
                        {item.trial_code}
                    </span>
                    <span>
                        {item.stage === 'review'
                            ? t('overview.watch.review', {
                                  department: item.department ?? '',
                              })
                            : t('overview.watch.approval')}
                    </span>
                    <span
                        className={`ml-auto text-xs font-semibold tabular-nums ${hours}`}
                    >
                        {t('overview.watch.waited', {
                            hours: item.waited_hours,
                        })}
                    </span>
                    <span className="basis-full text-xs text-muted-foreground">
                        {t('overview.watch.usual', {
                            slow: Math.round(item.slow_hours),
                            typical: Math.round(item.typical_hours),
                        })}
                    </span>
                </Link>
            ))}
            {total > items.length && (
                <p className="px-1 text-xs text-muted-foreground">
                    {t(moreKey, { count: total - items.length })}
                </p>
            )}
        </div>
    );
}

function FragmentWithArrow({
    showArrow,
    children,
}: {
    showArrow: boolean;
    children: ReactNode;
}) {
    return (
        <>
            {showArrow && (
                <div className="hidden items-center justify-center text-muted-foreground lg:flex">
                    <ChevronRight className="size-5" />
                </div>
            )}
            {children}
        </>
    );
}
