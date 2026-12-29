import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, CalendarRange, RotateCcw, Search } from 'lucide-react';
import { useEffect, useState } from 'react';
import Heading from '@/components/heading';
import { FeatureListDialog } from '@/components/projects/feature-list-dialog';
import type {
    FeatureKind,
    FeatureRow,
} from '@/components/projects/feature-list-dialog';
import { ProgressBoard } from '@/components/projects/progress-board';
import {
    ProjectDashboardDialogs,
    STATUS_COLOR,
} from '@/components/projects/project-progress-dialog';
import type {
    BoardRow,
    DashboardView,
} from '@/components/projects/project-progress-dialog';
import { SectionTabs } from '@/components/projects/section-tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import {
    improvementStatusClassName,
    improvementStatusLabel,
    projectStatusLabel,
    quotationStatusClassName,
    quotationStatusLabel,
} from '@/lib/project';
import { ATTENTION_TAG_COLOR, attentionText } from '@/lib/project-dashboard';
import type { AttentionItem } from '@/lib/project-dashboard';
import { toolingStatusClassName, toolingStatusLabel } from '@/lib/tooling';
import { dashboard, index as portfolioIndex, show } from '@/routes/projects';
import {
    index as improvementsIndex,
    show as improvementShow,
} from '@/routes/projects/improvements';
import {
    index as purchaseOrdersIndex,
    show as purchaseOrderShow,
} from '@/routes/projects/purchase-orders';
import { index as quotationsIndex } from '@/routes/projects/quotations';
import {
    index as toolingsIndex,
    show as toolingShow,
} from '@/routes/projects/toolings';

type ProjectRef = {
    id: number;
    code: string;
    name: string;
    pic_name: string;
};

type Reminder = {
    kind: 'project' | 'stage' | 'milestone' | 'tooling';
    label: string;
    date: string;
    days: number;
    project: ProjectRef | null;
    tooling: {
        id: number;
        npd_no: string;
        status: string;
        is_critical: boolean;
    } | null;
};

type Cards = {
    improvement: {
        count: number;
        own: boolean;
        new: number;
        avg_progress: number;
    };
    tooling: { count: number; active: number; avg_progress: number };
    quotation: { count: number; waiting: number } | null;
    po: { count: number; waiting: number } | null;
};

type PageProps = {
    range: {
        period: string;
        start: string | null;
        end: string | null;
        valid: boolean;
        unlisted: number;
        total: number;
    };
    reminderPeriod: 'day' | 'week' | 'month';
    filters: { q: string; category: string; status: string; pic: string };
    filterOptions: { categories: string[]; pics: string[] };
    kpi: {
        total: number;
        on_progress: number;
        completed: number;
        delayed: number;
        on_hold: number;
        not_started: number;
        avg_progress: number;
    };
    codes: { last: string; unused: number } | null;
    statusDonut: { label: string; value: number }[];
    categoryDonut: { label: string; value: number }[];
    cards: Cards;
    lists: Record<FeatureKind, FeatureRow[]>;
    reminders: Reminder[];
    attention: AttentionItem[];
    board: BoardRow[];
    can: { finance: boolean };
};

function StatCard({
    label,
    value,
    sub,
    href,
    onClick,
    tone,
    progress,
}: {
    readonly label: string;
    readonly value: string | number;
    readonly sub?: string;
    readonly href?: string;
    readonly onClick?: () => void;
    readonly tone?: 'danger';
    readonly progress?: number;
}) {
    const body = (
        <Card
            className={`h-full ${href || onClick ? 'transition-colors hover:bg-muted/40' : ''}`}
        >
            <CardContent className="space-y-1">
                <p className="text-sm text-muted-foreground">{label}</p>
                <p
                    className={`text-2xl font-semibold tabular-nums ${tone === 'danger' && Number(value) > 0 ? 'text-red-600 dark:text-red-400' : ''}`}
                >
                    {value}
                </p>
                {sub && <p className="text-xs text-muted-foreground">{sub}</p>}
                {progress !== undefined && (
                    <div className="h-1.5 overflow-hidden rounded-full bg-muted">
                        <div
                            className="h-full rounded-full bg-brand"
                            style={{ width: `${progress}%` }}
                        />
                    </div>
                )}
            </CardContent>
        </Card>
    );

    if (onClick) {
        return (
            <button
                type="button"
                onClick={onClick}
                className="block h-full w-full rounded-xl text-left outline-none focus-visible:ring-2 focus-visible:ring-ring"
            >
                {body}
            </button>
        );
    }

    return href ? (
        <Link
            href={href}
            className="block h-full rounded-xl outline-none focus-visible:ring-2 focus-visible:ring-ring"
        >
            {body}
        </Link>
    ) : (
        body
    );
}

function Donut({
    data,
    centerLabel,
    onPick,
}: {
    readonly data: {
        label: string;
        value: number;
        color: string;
        text: string;
    }[];
    readonly centerLabel: string;
    readonly onPick: (label: string) => void;
}) {
    const total = data.reduce((sum, d) => sum + d.value, 0);
    const radius = 50;
    const circumference = 2 * Math.PI * radius;
    let offset = 0;

    return (
        <div className="flex flex-wrap items-center gap-6">
            <svg
                viewBox="0 0 140 140"
                className="size-40 shrink-0"
                role="img"
                aria-label={`${total} ${centerLabel}`}
            >
                <circle
                    cx="70"
                    cy="70"
                    r={radius}
                    fill="none"
                    stroke="var(--muted)"
                    strokeWidth="20"
                />
                {total > 0 &&
                    data
                        .filter((d) => d.value > 0)
                        .map((d) => {
                            const length = (d.value / total) * circumference;
                            const el = (
                                <circle
                                    key={d.label}
                                    cx="70"
                                    cy="70"
                                    r={radius}
                                    fill="none"
                                    stroke={d.color}
                                    strokeWidth="20"
                                    strokeDasharray={`${length} ${circumference - length}`}
                                    strokeDashoffset={-offset}
                                    transform="rotate(-90 70 70)"
                                />
                            );
                            offset += length;

                            return el;
                        })}
                <text
                    x="70"
                    y="68"
                    textAnchor="middle"
                    fontSize="26"
                    fontWeight="700"
                    fill="currentColor"
                >
                    {total}
                </text>
                <text
                    x="70"
                    y="86"
                    textAnchor="middle"
                    fontSize="10"
                    fill="var(--muted-foreground)"
                >
                    {centerLabel}
                </text>
            </svg>
            <ul className="min-w-40 flex-1 space-y-1.5 text-sm">
                {data.map((d) => (
                    <li key={d.label}>
                        <button
                            type="button"
                            onClick={() => onPick(d.label)}
                            className="flex w-full items-center gap-2 rounded px-1 py-0.5 text-left hover:bg-muted"
                        >
                            <span
                                className="size-2.5 shrink-0 rounded-full"
                                style={{ background: d.color }}
                            />
                            <span className="flex-1">{d.text}</span>
                            <b className="tabular-nums">{d.value}</b>
                        </button>
                    </li>
                ))}
            </ul>
        </div>
    );
}

function dueLabel(
    t: (k: string, r?: Record<string, string | number>) => string,
    days: number,
): string {
    if (days < 0) {
        return t('projects.dashboard.reminders.overdue', {
            days: Math.abs(days),
        });
    }

    return days === 0
        ? t('projects.dashboard.reminders.today')
        : t('projects.dashboard.reminders.in_days', { days });
}

export default function ProjectDashboard({
    range,
    reminderPeriod,
    filters,
    filterOptions,
    kpi,
    codes,
    statusDonut,
    categoryDonut,
    cards,
    lists,
    reminders,
    attention,
    board,
    can,
}: PageProps) {
    const { t } = useTranslation();
    const [start, setStart] = useState(range.start ?? '');
    const [end, setEnd] = useState(range.end ?? '');
    const [dialog, setDialog] = useState<FeatureKind | null>(null);
    const [view, setView] = useState<DashboardView>(null);
    const [search, setSearch] = useState(filters.q);
    const filtered = Object.values(filters).some((v) => v !== '');

    useEffect(() => {
        if (search === filters.q) {
            return;
        }

        const timer = setTimeout(() => {
            router.get(
                dashboard().url,
                {
                    period: range.period,
                    ...(range.period === 'custom'
                        ? { start: range.start ?? '', end: range.end ?? '' }
                        : {}),
                    reminder: reminderPeriod,
                    ...Object.fromEntries(
                        Object.entries({ ...filters, q: search }).filter(
                            ([, v]) => v !== '',
                        ),
                    ),
                },
                { preserveScroll: true, preserveState: true, replace: true },
            );
        }, 400);

        return () => clearTimeout(timer);
    }, [search, filters, range, reminderPeriod]);
    const openList = (status: string) => setView({ type: 'list', status });
    const go = (params: Record<string, string>) =>
        router.get(
            dashboard().url,
            {
                period: range.period,
                ...(range.period === 'custom'
                    ? { start: range.start ?? '', end: range.end ?? '' }
                    : {}),
                reminder: reminderPeriod,
                ...Object.fromEntries(
                    Object.entries(filters).filter(([, v]) => v !== ''),
                ),
                ...params,
            },
            { preserveScroll: true, preserveState: true, replace: true },
        );

    const categoryTotal = categoryDonut.reduce((s, c) => s + c.value, 0);
    const maxCategory = Math.max(1, ...categoryDonut.map((c) => c.value));

    const reminderTitle = t(
        `projects.dashboard.reminders.title_${reminderPeriod}`,
    );

    return (
        <>
            <Head title={t('projects.dashboard.head_title')} />

            <div className="space-y-6 p-4">
                <SectionTabs section="portfolio" active="dashboard" />

                <div className="flex flex-wrap items-end justify-between gap-3">
                    <Heading
                        className="space-y-0.5"
                        title={t('projects.dashboard.title')}
                        description={t('projects.dashboard.description')}
                    />
                    <div className="flex flex-wrap items-end gap-2">
                        <div className="grid gap-1">
                            <Label className="flex items-center gap-1 text-xs text-muted-foreground">
                                <CalendarRange className="size-3.5" />
                                {t('projects.dashboard.period.label')}
                            </Label>
                            <Select
                                value={range.period}
                                onValueChange={(value) =>
                                    value === 'custom'
                                        ? go({
                                              period: 'custom',
                                              start: start || '',
                                              end: end || '',
                                          })
                                        : go({
                                              period: value,
                                              start: '',
                                              end: '',
                                          })
                                }
                            >
                                <SelectTrigger className="w-44">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {[
                                        'all',
                                        'month',
                                        'quarter',
                                        'year',
                                        'custom',
                                    ].map((p) => (
                                        <SelectItem key={p} value={p}>
                                            {t(
                                                `projects.dashboard.period.${p}`,
                                            )}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        {range.period === 'custom' && (
                            <>
                                <div className="grid gap-1">
                                    <Label
                                        htmlFor="dash-from"
                                        className="text-xs text-muted-foreground"
                                    >
                                        {t('projects.dashboard.period.from')}
                                    </Label>
                                    <Input
                                        id="dash-from"
                                        type="date"
                                        value={start}
                                        onChange={(e) =>
                                            setStart(e.target.value)
                                        }
                                    />
                                </div>
                                <div className="grid gap-1">
                                    <Label
                                        htmlFor="dash-to"
                                        className="text-xs text-muted-foreground"
                                    >
                                        {t('projects.dashboard.period.to')}
                                    </Label>
                                    <Input
                                        id="dash-to"
                                        type="date"
                                        value={end}
                                        onChange={(e) => setEnd(e.target.value)}
                                    />
                                </div>
                                <Button
                                    type="button"
                                    onClick={() =>
                                        go({ period: 'custom', start, end })
                                    }
                                >
                                    {t('projects.dashboard.period.apply')}
                                </Button>
                            </>
                        )}
                    </div>
                </div>

                <p className="-mt-3 text-xs text-muted-foreground">
                    {range.valid
                        ? t('projects.dashboard.period.hint')
                        : t('projects.dashboard.period.invalid')}
                    {range.unlisted > 0 && (
                        <>
                            {' '}
                            {t('projects.dashboard.period.unlisted', {
                                count: range.unlisted,
                            })}
                        </>
                    )}
                </p>

                <div className="flex flex-wrap items-center gap-2 rounded-xl border bg-card p-3">
                    <div className="relative min-w-56 flex-1">
                        <Search className="absolute top-2.5 left-3 size-4 text-muted-foreground" />
                        <Input
                            className="pl-9"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder={t('projects.dashboard.filters.search')}
                            aria-label={t('projects.dashboard.filters.search')}
                        />
                    </div>
                    {(
                        [
                            [
                                'category',
                                filters.category,
                                t('projects.dashboard.board.all_categories'),
                                filterOptions.categories,
                            ],
                            [
                                'status',
                                filters.status,
                                t('projects.dashboard.filters.all_status'),
                                Object.keys(STATUS_COLOR),
                            ],
                            [
                                'pic',
                                filters.pic,
                                t('projects.dashboard.board.all_pics'),
                                filterOptions.pics,
                            ],
                        ] as const
                    ).map(([key, value, all, options]) => (
                        <select
                            key={key}
                            value={value}
                            onChange={(e) => go({ [key]: e.target.value })}
                            aria-label={all}
                            className="h-9 rounded-md border bg-background px-2.5 text-sm shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        >
                            <option value="">{all}</option>
                            {options.map((o) => (
                                <option key={o} value={o}>
                                    {key === 'status'
                                        ? projectStatusLabel(t, o)
                                        : o}
                                </option>
                            ))}
                        </select>
                    ))}
                    {filtered && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() => {
                                setSearch('');
                                router.get(
                                    dashboard().url,
                                    {
                                        period: range.period,
                                        ...(range.period === 'custom'
                                            ? {
                                                  start: range.start ?? '',
                                                  end: range.end ?? '',
                                              }
                                            : {}),
                                        reminder: reminderPeriod,
                                    },
                                    { preserveScroll: true, replace: true },
                                );
                            }}
                        >
                            <RotateCcw className="size-3.5" />
                            {t('projects.dashboard.board.reset')}
                        </Button>
                    )}
                    <span className="ml-auto text-xs text-muted-foreground tabular-nums">
                        {t('projects.dashboard.board.shown', {
                            shown: kpi.total,
                            total: range.total,
                        })}
                    </span>
                </div>

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7">
                    <StatCard
                        label={t('projects.dashboard.kpi.total')}
                        value={kpi.total}
                        sub={
                            codes && kpi.total === range.total
                                ? t('projects.kpi.codes_hint', {
                                      code: codes.last,
                                      count: codes.unused,
                                  })
                                : undefined
                        }
                        onClick={() => openList('')}
                    />
                    <StatCard
                        label={t('projects.dashboard.kpi.on_progress')}
                        value={kpi.on_progress}
                        onClick={() => openList('On Progress')}
                    />
                    <StatCard
                        label={t('projects.dashboard.kpi.completed')}
                        value={kpi.completed}
                        onClick={() => openList('Completed')}
                    />
                    <StatCard
                        label={t('projects.dashboard.kpi.delayed')}
                        value={kpi.delayed}
                        sub={t('projects.kpi.delayed_hint')}
                        onClick={() => openList('Delayed')}
                        tone="danger"
                    />
                    <StatCard
                        label={t('projects.dashboard.kpi.on_hold')}
                        value={kpi.on_hold}
                        onClick={() => openList('On Hold')}
                    />
                    <StatCard
                        label={t('projects.dashboard.kpi.not_started')}
                        value={kpi.not_started}
                        onClick={() => openList('Not Started')}
                    />
                    <StatCard
                        label={t('projects.dashboard.kpi.avg_progress')}
                        value={`${kpi.avg_progress}%`}
                        sub={t(
                            kpi.total === range.total
                                ? 'projects.kpi.avg_hint'
                                : 'projects.kpi.avg_hint_filtered',
                        )}
                        progress={kpi.avg_progress}
                    />
                </div>

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <StatCard
                        label={t(
                            cards.improvement.own
                                ? 'projects.dashboard.cards.improvement_own'
                                : 'projects.dashboard.cards.improvement',
                        )}
                        value={cards.improvement.count}
                        sub={t('projects.dashboard.cards.improvement_sub', {
                            new: cards.improvement.new,
                            avg: cards.improvement.avg_progress,
                        })}
                        progress={cards.improvement.avg_progress}
                        onClick={() => setDialog('improvement')}
                    />
                    <StatCard
                        label={t('projects.dashboard.cards.tooling')}
                        value={cards.tooling.count}
                        sub={t('projects.dashboard.cards.tooling_sub', {
                            active: cards.tooling.active,
                            avg: cards.tooling.avg_progress,
                        })}
                        progress={cards.tooling.avg_progress}
                        onClick={() => setDialog('tooling')}
                    />
                    {can.finance && cards.quotation && (
                        <StatCard
                            label={t('projects.dashboard.cards.quotation')}
                            value={cards.quotation.count}
                            sub={t('projects.dashboard.cards.quotation_sub', {
                                count: cards.quotation.waiting,
                            })}
                            onClick={() => setDialog('quotation')}
                        />
                    )}
                    {can.finance && cards.po && (
                        <StatCard
                            label={t('projects.dashboard.cards.po')}
                            value={cards.po.count}
                            sub={t('projects.dashboard.cards.po_sub', {
                                count: cards.po.waiting,
                            })}
                            onClick={() => setDialog('po')}
                        />
                    )}
                </div>

                <Card
                    className={
                        reminders.some((r) => r.days < 0)
                            ? 'border-red-300/60 dark:border-red-500/30'
                            : ''
                    }
                >
                    <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3">
                        <h3 className="font-semibold">
                            {reminderTitle}{' '}
                            <span className="text-sm font-normal text-muted-foreground">
                                ({reminders.length})
                            </span>
                        </h3>
                        <div
                            className="inline-flex rounded-lg bg-muted p-1"
                            role="group"
                        >
                            {(['day', 'week', 'month'] as const).map((p) => (
                                <button
                                    key={p}
                                    type="button"
                                    aria-pressed={reminderPeriod === p}
                                    onClick={() => go({ reminder: p })}
                                    className={`rounded-md px-3 py-1 text-sm font-medium ${reminderPeriod === p ? 'bg-background shadow-sm' : 'text-muted-foreground hover:text-foreground'}`}
                                >
                                    {t(`projects.dashboard.reminders.${p}`)}
                                </button>
                            ))}
                        </div>
                    </CardHeader>
                    <CardContent>
                        {reminders.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('projects.dashboard.reminders.empty')}
                            </p>
                        ) : (
                            <ul className="max-h-96 divide-y overflow-y-auto">
                                {reminders.map((r, i) => {
                                    const href = r.tooling
                                        ? toolingShow(r.tooling.id).url
                                        : show(r.project!.id).url;
                                    const title =
                                        r.kind === 'project'
                                            ? `${t('projects.dashboard.reminders.project')} · ${r.project!.name}`
                                            : r.kind === 'tooling'
                                              ? t(
                                                    'projects.dashboard.reminders.tooling',
                                                    { name: r.label || '-' },
                                                )
                                              : `${t(`projects.dashboard.reminders.${r.kind}`, { name: r.label })} · ${r.project!.name}`;
                                    const tone =
                                        r.days < 0
                                            ? 'bg-red-600'
                                            : r.days <= 2
                                              ? 'bg-amber-500'
                                              : 'bg-sky-600';

                                    return (
                                        <li key={`${r.kind}-${i}`}>
                                            <Link
                                                href={href}
                                                className="flex items-start gap-3 py-2 hover:bg-muted/50"
                                            >
                                                <span
                                                    className={`mt-0.5 shrink-0 rounded px-2 py-0.5 text-xs font-medium text-white ${tone}`}
                                                >
                                                    {dueLabel(t, r.days)}
                                                </span>
                                                <span className="min-w-0 text-sm">
                                                    <b className="block truncate">
                                                        {title}
                                                        {r.tooling
                                                            ?.is_critical && (
                                                            <Badge
                                                                variant="destructive"
                                                                className="ml-2"
                                                            >
                                                                {t(
                                                                    'projects.dashboard.reminders.critical',
                                                                )}
                                                            </Badge>
                                                        )}
                                                    </b>
                                                    <span className="block text-xs text-muted-foreground">
                                                        {r.tooling
                                                            ? `${r.tooling.npd_no || 'FR.PRNI.002.00'} · ${t('projects.dashboard.reminders.tooling_due', { date: r.date, status: r.tooling.status })}`
                                                            : `${r.project!.code} · ${r.date}${r.project!.pic_name ? ` · ${r.project!.pic_name}` : ''}`}
                                                    </span>
                                                </span>
                                            </Link>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </CardContent>
                </Card>

                <div className="grid gap-4 xl:grid-cols-3">
                    <Card>
                        <CardHeader>
                            <h3 className="font-semibold">
                                {t('projects.dashboard.status_title')}
                            </h3>
                            <p className="text-sm text-muted-foreground">
                                {t('projects.dashboard.status_hint')}
                            </p>
                        </CardHeader>
                        <CardContent>
                            <Donut
                                centerLabel={t('projects.dashboard.center')}
                                data={statusDonut.map((d) => ({
                                    ...d,
                                    color: STATUS_COLOR[d.label] ?? '#94a3b8',
                                    text: projectStatusLabel(t, d.label),
                                }))}
                                onPick={openList}
                            />
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <h3 className="font-semibold">
                                {t('projects.dashboard.category_title')}{' '}
                                <span className="text-sm font-normal text-muted-foreground">
                                    ({categoryTotal})
                                </span>
                            </h3>
                        </CardHeader>
                        <CardContent>
                            <ul className="space-y-2">
                                {categoryDonut.map((c) => (
                                    <li key={c.label}>
                                        <Link
                                            href={
                                                portfolioIndex({
                                                    query: {
                                                        category: c.label,
                                                    },
                                                }).url
                                            }
                                            className="block rounded px-1 py-0.5 hover:bg-muted"
                                        >
                                            <div className="flex justify-between text-sm">
                                                <span>{c.label}</span>
                                                <b className="tabular-nums">
                                                    {c.value}
                                                </b>
                                            </div>
                                            <div className="mt-1 h-2 overflow-hidden rounded-full bg-muted">
                                                <div
                                                    className="h-full rounded-full bg-brand"
                                                    style={{
                                                        width: `${(c.value / maxCategory) * 100}%`,
                                                    }}
                                                />
                                            </div>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </CardContent>
                    </Card>

                    <Card className="border-amber-300/60 dark:border-amber-500/30">
                        <CardHeader>
                            <h3 className="flex items-center gap-2 font-semibold">
                                <AlertTriangle className="size-4 text-amber-600" />
                                {t('projects.dashboard.attention.title', {
                                    count: attention.length,
                                })}
                            </h3>
                        </CardHeader>
                        <CardContent>
                            {attention.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    {t('projects.dashboard.attention.empty')}
                                </p>
                            ) : (
                                <ul className="max-h-96 divide-y overflow-y-auto">
                                    {attention.map((a, i) => (
                                        <li
                                            key={`${a.project.id}-${a.tag}-${i}`}
                                        >
                                            <Link
                                                href={show(a.project.id).url}
                                                className="flex items-start gap-3 py-2 hover:bg-muted/50"
                                            >
                                                <span
                                                    className={`mt-0.5 shrink-0 rounded px-2 py-0.5 text-xs font-medium text-white ${ATTENTION_TAG_COLOR[a.tag]}`}
                                                >
                                                    {t(
                                                        `projects.dashboard.attention.tags.${a.tag}`,
                                                    )}
                                                </span>
                                                <span className="min-w-0 text-sm">
                                                    <b className="block truncate">
                                                        {a.project.name}
                                                    </b>
                                                    <span className="block text-xs text-muted-foreground">
                                                        {attentionText(t, a)}
                                                    </span>
                                                </span>
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <ProgressBoard
                    board={board}
                    onOpen={(id) =>
                        setView({ type: 'project', id, fromList: null })
                    }
                />
            </div>

            <ProjectDashboardDialogs
                view={view}
                board={board}
                onChange={setView}
            />

            <FeatureListDialog
                kind={dialog}
                rows={dialog ? lists[dialog] : []}
                onClose={() => setDialog(null)}
                hrefFor={(kind, row) => {
                    switch (kind) {
                        case 'improvement':
                            return improvementShow(row.id).url;
                        case 'tooling':
                            return toolingShow(row.id).url;
                        case 'po':
                            return purchaseOrderShow(row.id).url;
                        default:
                            return show(
                                (row as FeatureRow & { project_id?: number })
                                    .project_id ?? row.id,
                            ).url;
                    }
                }}
                fullHrefFor={(kind) =>
                    ({
                        improvement: improvementsIndex().url,
                        tooling: toolingsIndex().url,
                        quotation: quotationsIndex().url,
                        po: purchaseOrdersIndex().url,
                    })[kind]
                }
                statusLabel={(kind, status) =>
                    kind === 'improvement'
                        ? improvementStatusLabel(t, status)
                        : kind === 'tooling'
                          ? toolingStatusLabel(t, status)
                          : kind === 'quotation'
                            ? quotationStatusLabel(t, status)
                            : status
                }
                statusClassName={(kind, status) =>
                    kind === 'improvement'
                        ? improvementStatusClassName(status)
                        : kind === 'tooling'
                          ? toolingStatusClassName(status)
                          : kind === 'quotation'
                            ? quotationStatusClassName(status)
                            : ''
                }
            />
        </>
    );
}
