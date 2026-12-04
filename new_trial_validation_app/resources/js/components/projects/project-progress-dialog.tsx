import { Link } from '@inertiajs/react';
import {
    ArrowLeft,
    CalendarDays,
    ChevronDown,
    ExternalLink,
    FileText,
    FileWarning,
    Flag,
    Paperclip,
    Search,
    ShoppingCart,
    StickyNote,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/hooks/use-translation';
import {
    formatMoney,
    projectStatusClassName,
    projectStatusLabel,
    quotationStatusClassName,
    quotationStatusLabel,
} from '@/lib/project';
import { show as projectShow } from '@/routes/projects';
import { show as fileShow } from '@/routes/projects/files';
import { show as purchaseOrderShow } from '@/routes/projects/purchase-orders';

export type StageDot = { name: string; status: string };

export type StageFile = {
    id: number;
    name: string;
    mime: string;
    missing: boolean;
};

export type StageDetail = {
    id: number;
    name: string;
    status: string;
    pic_name: string;
    plan_start: string | null;
    plan_end: string | null;
    actual_start: string | null;
    actual_end: string | null;
    progress: number;
    note: string | null;
    files: StageFile[];
};

export type BoardRow = {
    id: number;
    code: string;
    name: string;
    category: string;
    pic_name: string;
    status: string;
    progress: number;
    planned: number | null;
    at_risk: boolean;
    start_date: string | null;
    end_date: string | null;
    completed_on: string | null;
    stages_total: number;
    stages_done: number;
    late_stages: number;
    current_stage: string | null;
    stage_strip: StageDot[];
    stages: StageDetail[];
    milestones_total: number;
    milestones_done: number;
    procurement: {
        quotations: {
            id: number;
            vendor: string;
            no: string;
            amount: number;
            currency: string;
            date: string | null;
            valid_until: string | null;
            status: string;
            file_id: number | null;
        }[];
        pos: {
            id: number;
            no: string;
            vendor: string;
            total: number;
            currency: string;
        }[];
    } | null;
};

export const STATUS_COLOR: Record<string, string> = {
    'On Progress': '#0284c7',
    Delayed: '#dc2626',
    'On Hold': '#d97706',
    'Not Started': '#94a3b8',
    Completed: '#059669',
};

export type DashboardView =
    | { type: 'list'; status: string }
    | { type: 'project'; id: number; fromList: string | null }
    | null;

type Props = {
    readonly view: DashboardView;
    readonly board: BoardRow[];
    readonly onChange: (view: DashboardView) => void;
};

/**
 * The old tracker's two dashboard pop-ups in one place: a project list per
 * status (click a KPI card) and a project progress summary with expandable
 * stages, documentation and procurement (click a project).
 */
export function ProjectDashboardDialogs({ view, board, onChange }: Props) {
    const project =
        view?.type === 'project'
            ? (board.find((p) => p.id === view.id) ?? null)
            : null;

    return (
        <Dialog
            open={view !== null}
            onOpenChange={(next) => {
                if (!next) {
                    onChange(null);
                }
            }}
        >
            <DialogContent className="flex max-h-[88vh] flex-col gap-0 p-0 sm:max-w-3xl">
                {view?.type === 'list' && (
                    <ListView
                        status={view.status}
                        board={board}
                        onPick={(id) =>
                            onChange({
                                type: 'project',
                                id,
                                fromList: view.status,
                            })
                        }
                    />
                )}
                {view?.type === 'project' && project && (
                    <ProgressView
                        key={project.id}
                        project={project}
                        onBack={
                            view.fromList !== null
                                ? () =>
                                      onChange({
                                          type: 'list',
                                          status: view.fromList ?? '',
                                      })
                                : null
                        }
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}

function ListView({
    status,
    board,
    onPick,
}: {
    readonly status: string;
    readonly board: BoardRow[];
    readonly onPick: (id: number) => void;
}) {
    const { t } = useTranslation();
    const [query, setQuery] = useState('');
    const rows = useMemo(() => {
        const needle = query.trim().toLowerCase();

        return board
            .filter((p) => status === '' || p.status === status)
            .filter(
                (p) =>
                    needle === '' ||
                    `${p.name} ${p.code} ${p.pic_name} ${p.category}`
                        .toLowerCase()
                        .includes(needle),
            )
            .sort((a, b) => a.name.localeCompare(b.name));
    }, [board, status, query]);

    return (
        <>
            <div className="space-y-3 border-b p-5 pr-12">
                <div>
                    <DialogTitle className="text-lg">
                        {status === ''
                            ? t('projects.dashboard.progress.all_projects')
                            : t('projects.dashboard.progress.status_projects', {
                                  status: projectStatusLabel(t, status),
                              })}{' '}
                        <span className="text-sm font-normal text-muted-foreground">
                            ({rows.length})
                        </span>
                    </DialogTitle>
                    <DialogDescription>
                        {t('projects.dashboard.progress.list_hint')}
                    </DialogDescription>
                </div>
                <div className="relative">
                    <Search className="absolute top-2.5 left-3 size-4 text-muted-foreground" />
                    <Input
                        className="pl-9"
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                        placeholder={t('projects.dashboard.progress.search')}
                        aria-label={t('projects.dashboard.progress.search')}
                    />
                </div>
            </div>
            <div className="min-h-0 flex-1 space-y-2 overflow-y-auto p-4">
                {rows.length === 0 && (
                    <p className="p-6 text-center text-sm text-muted-foreground">
                        {t('projects.dashboard.progress.empty')}
                    </p>
                )}
                {rows.map((p) => (
                    <button
                        key={p.id}
                        type="button"
                        onClick={() => onPick(p.id)}
                        className="group flex w-full items-center gap-3 rounded-xl border bg-card p-3 text-left transition hover:-translate-y-px hover:border-foreground/20 hover:shadow-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <span
                            className="size-2.5 shrink-0 rounded-full"
                            style={{
                                background: STATUS_COLOR[p.status] ?? '#94a3b8',
                            }}
                        />
                        <span className="min-w-0 flex-1">
                            <b className="block truncate text-sm">{p.name}</b>
                            <span className="block truncate text-xs text-muted-foreground">
                                {p.code} · {p.pic_name || '-'}
                                {p.completed_on && (
                                    <b className="ml-1 text-emerald-600 dark:text-emerald-400">
                                        ·{' '}
                                        {t(
                                            'projects.dashboard.board.completed_on',
                                            { date: p.completed_on },
                                        )}
                                    </b>
                                )}
                                {p.current_stage &&
                                    ` · ${t('projects.dashboard.progress.stage_label', { name: p.current_stage })}`}
                            </span>
                        </span>
                        <span className="flex shrink-0 items-center gap-3">
                            <span className="hidden w-28 items-center gap-2 sm:flex">
                                <span className="h-2 flex-1 overflow-hidden rounded-full bg-muted">
                                    <span
                                        className="block h-full rounded-full"
                                        style={{
                                            width: `${p.progress}%`,
                                            background:
                                                STATUS_COLOR[p.status] ??
                                                '#94a3b8',
                                        }}
                                    />
                                </span>
                                <b className="w-9 text-right text-xs tabular-nums">
                                    {p.progress}%
                                </b>
                            </span>
                            <Badge
                                variant="outline"
                                className={projectStatusClassName(p.status)}
                            >
                                {projectStatusLabel(t, p.status)}
                            </Badge>
                        </span>
                    </button>
                ))}
            </div>
        </>
    );
}

function Tile({
    icon,
    label,
    value,
    sub,
    children,
}: {
    readonly icon?: ReactNode;
    readonly label: string;
    readonly value: string;
    readonly sub?: string;
    readonly children?: ReactNode;
}) {
    return (
        <div className="rounded-xl border bg-muted/30 p-3">
            <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
                {icon}
                {label}
            </p>
            <p className="mt-1 text-sm leading-snug font-semibold">{value}</p>
            {sub && <p className="text-xs text-muted-foreground">{sub}</p>}
            {children}
        </div>
    );
}

function ProgressView({
    project: p,
    onBack,
}: {
    readonly project: BoardRow;
    readonly onBack: (() => void) | null;
}) {
    const { t, intlLocale } = useTranslation();
    const [openStage, setOpenStage] = useState<number | null>(null);
    const color = STATUS_COLOR[p.status] ?? '#94a3b8';
    const proc = p.procurement;
    const selected = proc?.quotations.find((q) => q.status === 'Terpilih');
    const docCount = p.stages.reduce((s, st) => s + st.files.length, 0);

    return (
        <>
            <div className="space-y-3 border-b p-5 pr-12">
                {onBack && (
                    <button
                        type="button"
                        onClick={onBack}
                        className="inline-flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground"
                    >
                        <ArrowLeft className="size-3.5" />
                        {t('projects.dashboard.progress.back')}
                    </button>
                )}
                <div className="flex flex-wrap items-start justify-between gap-2">
                    <div className="min-w-0">
                        <DialogTitle className="text-lg leading-snug">
                            <span className="text-muted-foreground">
                                {p.code} ·{' '}
                            </span>
                            {p.name}
                        </DialogTitle>
                        <DialogDescription>
                            {p.category || '-'} ·{' '}
                            {t('projects.dashboard.progress.owner')}:{' '}
                            <b>{p.pic_name || '-'}</b>
                        </DialogDescription>
                    </div>
                    <div className="flex gap-1.5">
                        {p.at_risk && (
                            <Badge className="bg-orange-500 text-white hover:bg-orange-500">
                                {t('projects.dashboard.board.at_risk')}
                            </Badge>
                        )}
                        <Badge
                            variant="outline"
                            className={projectStatusClassName(p.status)}
                        >
                            {projectStatusLabel(t, p.status)}
                        </Badge>
                    </div>
                </div>
                <div className="grid gap-2 sm:grid-cols-3">
                    <Tile
                        icon={<Flag className="size-3.5" />}
                        label={t('projects.dashboard.progress.actual')}
                        value={`${p.progress}%`}
                    >
                        <div className="mt-2 h-2 overflow-hidden rounded-full bg-muted">
                            <div
                                className="h-full rounded-full transition-all"
                                style={{
                                    width: `${p.progress}%`,
                                    background: color,
                                }}
                            />
                        </div>
                    </Tile>
                    <Tile
                        icon={<Flag className="size-3.5" />}
                        label={t('projects.dashboard.progress.current_stage')}
                        value={
                            p.stages_total === 0
                                ? t('projects.dashboard.progress.no_stage')
                                : (p.current_stage ??
                                  t('projects.dashboard.board.all_done'))
                        }
                        sub={
                            p.stages_total > 0
                                ? t('projects.dashboard.progress.stages_done', {
                                      done: p.stages_done,
                                      total: p.stages_total,
                                  })
                                : undefined
                        }
                    />
                    <Tile
                        icon={<CalendarDays className="size-3.5" />}
                        label={t('projects.dashboard.progress.schedule')}
                        value={`${p.start_date ?? '-'} → ${p.end_date ?? '-'}`}
                        sub={
                            p.completed_on
                                ? t('projects.dashboard.board.completed_on', {
                                      date: p.completed_on,
                                  })
                                : p.late_stages > 0
                                  ? t('projects.dashboard.board.late_stages', {
                                        count: p.late_stages,
                                    })
                                  : undefined
                        }
                    />
                </div>
            </div>

            <div className="min-h-0 flex-1 space-y-5 overflow-y-auto p-5">
                <section className="space-y-2">
                    <h4 className="flex items-center gap-2 text-sm font-semibold">
                        {t('projects.dashboard.progress.stages_title', {
                            count: p.stages.length,
                        })}
                        {docCount > 0 && (
                            <span className="inline-flex items-center gap-1 text-xs font-normal text-muted-foreground">
                                <Paperclip className="size-3" />
                                {docCount}
                            </span>
                        )}
                    </h4>
                    {p.stages.length === 0 && (
                        <p className="rounded-xl border border-dashed p-4 text-center text-sm text-muted-foreground">
                            {t('projects.dashboard.progress.no_stages')}
                        </p>
                    )}
                    {p.stages.map((st, i) => {
                        const expanded = openStage === st.id;
                        const hasDetail = !!st.note || st.files.length > 0;

                        return (
                            <article
                                key={st.id}
                                className={`rounded-xl border bg-card transition ${expanded ? 'shadow-md ring-1 ring-foreground/10' : ''}`}
                            >
                                <button
                                    type="button"
                                    aria-expanded={expanded}
                                    onClick={() =>
                                        setOpenStage(expanded ? null : st.id)
                                    }
                                    className="block w-full space-y-2 rounded-xl p-3 text-left hover:bg-muted/40 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                >
                                    <div className="flex items-center justify-between gap-3">
                                        <b className="min-w-0 truncate text-sm">
                                            {i + 1}. {st.name}
                                        </b>
                                        <span className="flex shrink-0 items-center gap-2">
                                            <Badge
                                                variant="outline"
                                                className={projectStatusClassName(
                                                    st.status,
                                                )}
                                            >
                                                {projectStatusLabel(
                                                    t,
                                                    st.status,
                                                )}
                                            </Badge>
                                            <ChevronDown
                                                className={`size-4 text-muted-foreground transition-transform ${expanded ? 'rotate-180' : ''}`}
                                            />
                                        </span>
                                    </div>
                                    <div className="h-1.5 overflow-hidden rounded-full bg-muted">
                                        <div
                                            className="h-full rounded-full transition-all"
                                            style={{
                                                width: `${st.progress}%`,
                                                background:
                                                    STATUS_COLOR[st.status] ??
                                                    '#94a3b8',
                                            }}
                                        />
                                    </div>
                                    <div className="flex flex-wrap gap-x-4 gap-y-0.5 text-xs text-muted-foreground">
                                        <span className="tabular-nums">
                                            {st.progress}%
                                        </span>
                                        <span>
                                            {t(
                                                'projects.dashboard.board.plan_dates',
                                                {
                                                    from: st.plan_start ?? '-',
                                                    to: st.plan_end ?? '-',
                                                },
                                            )}
                                        </span>
                                        {st.actual_start && (
                                            <span>
                                                {t(
                                                    'projects.dashboard.board.actual_dates',
                                                    {
                                                        from: st.actual_start,
                                                        to:
                                                            st.actual_end ??
                                                            '...',
                                                    },
                                                )}
                                            </span>
                                        )}
                                        {st.pic_name && (
                                            <span>PIC: {st.pic_name}</span>
                                        )}
                                        {st.files.length > 0 && (
                                            <span className="inline-flex items-center gap-1">
                                                <Paperclip className="size-3" />
                                                {st.files.length}
                                            </span>
                                        )}
                                    </div>
                                </button>
                                {expanded && (
                                    <div className="space-y-3 border-t p-3">
                                        {!hasDetail && (
                                            <p className="text-sm text-muted-foreground">
                                                {t(
                                                    'projects.dashboard.progress.no_detail',
                                                )}
                                            </p>
                                        )}
                                        {st.note && (
                                            <p className="flex gap-2 rounded-lg bg-amber-50 p-3 text-sm dark:bg-amber-950/30">
                                                <StickyNote className="mt-0.5 size-4 shrink-0 text-amber-600" />
                                                <span className="whitespace-pre-line">
                                                    {st.note}
                                                </span>
                                            </p>
                                        )}
                                        {st.files.length > 0 && (
                                            <div className="grid gap-2 sm:grid-cols-2">
                                                {st.files.map((f) => (
                                                    <StageFileCard
                                                        key={f.id}
                                                        projectId={p.id}
                                                        file={f}
                                                    />
                                                ))}
                                            </div>
                                        )}
                                    </div>
                                )}
                            </article>
                        );
                    })}
                </section>

                {(p.milestones_total > 0 ||
                    (proc &&
                        (proc.quotations.length > 0 ||
                            proc.pos.length > 0))) && (
                    <section className="space-y-3">
                        <h4 className="flex items-center gap-2 text-sm font-semibold">
                            <ShoppingCart className="size-4" />
                            {t('projects.dashboard.progress.procurement')}
                        </h4>
                        <div className="grid gap-2 sm:grid-cols-3">
                            {proc && (
                                <>
                                    <Tile
                                        label={t(
                                            'projects.dashboard.progress.quotations',
                                        )}
                                        value={t(
                                            'projects.dashboard.progress.vendors',
                                            { count: proc.quotations.length },
                                        )}
                                        sub={
                                            selected
                                                ? t(
                                                      'projects.dashboard.progress.selected',
                                                      {
                                                          vendor: selected.vendor,
                                                      },
                                                  )
                                                : t(
                                                      'projects.dashboard.progress.not_selected',
                                                  )
                                        }
                                    />
                                    <Tile
                                        label={t(
                                            'projects.dashboard.progress.pos',
                                        )}
                                        value={t(
                                            'projects.dashboard.progress.po_count',
                                            { count: proc.pos.length },
                                        )}
                                        sub={
                                            proc.pos.length > 0
                                                ? proc.pos
                                                      .map((o) => o.no)
                                                      .join(', ')
                                                : undefined
                                        }
                                    />
                                </>
                            )}
                            <Tile
                                label={t(
                                    'projects.dashboard.progress.milestones',
                                )}
                                value={t(
                                    'projects.dashboard.progress.milestones_done',
                                    {
                                        done: p.milestones_done,
                                        total: p.milestones_total,
                                    },
                                )}
                            />
                        </div>

                        {proc && proc.quotations.length > 0 && (
                            <div className="overflow-x-auto rounded-xl border">
                                <table className="w-full text-xs">
                                    <thead className="bg-muted/50 text-left text-muted-foreground">
                                        <tr>
                                            <th className="p-2 font-medium">
                                                {t(
                                                    'projects.dashboard.progress.vendor',
                                                )}
                                            </th>
                                            <th className="p-2 font-medium">
                                                {t(
                                                    'projects.dashboard.progress.quotation_no',
                                                )}
                                            </th>
                                            <th className="p-2 text-right font-medium">
                                                {t(
                                                    'projects.dashboard.progress.amount',
                                                )}
                                            </th>
                                            <th className="p-2 font-medium">
                                                {t(
                                                    'projects.dashboard.progress.valid_until',
                                                )}
                                            </th>
                                            <th className="p-2 font-medium">
                                                Status
                                            </th>
                                            <th className="p-2" />
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {proc.quotations.map((q) => (
                                            <tr
                                                key={q.id}
                                                className={
                                                    q.status === 'Terpilih'
                                                        ? 'bg-emerald-500/5 font-medium'
                                                        : ''
                                                }
                                            >
                                                <td className="p-2">
                                                    {q.vendor || '-'}
                                                </td>
                                                <td className="p-2">
                                                    {q.no || '-'}
                                                </td>
                                                <td className="p-2 text-right tabular-nums">
                                                    {formatMoney(
                                                        q.amount,
                                                        q.currency,
                                                        intlLocale,
                                                    )}
                                                </td>
                                                <td className="p-2">
                                                    {q.valid_until ?? '-'}
                                                </td>
                                                <td className="p-2">
                                                    <Badge
                                                        variant="outline"
                                                        className={quotationStatusClassName(
                                                            q.status,
                                                        )}
                                                    >
                                                        {quotationStatusLabel(
                                                            t,
                                                            q.status,
                                                        )}
                                                    </Badge>
                                                </td>
                                                <td className="p-2 text-right">
                                                    {q.file_id && (
                                                        <a
                                                            href={
                                                                fileShow({
                                                                    project:
                                                                        p.id,
                                                                    file: q.file_id,
                                                                }).url
                                                            }
                                                            target="_blank"
                                                            rel="noreferrer"
                                                            className="inline-flex items-center gap-1 text-brand hover:underline"
                                                        >
                                                            <FileText className="size-3.5" />
                                                            {t(
                                                                'projects.dashboard.progress.view_doc',
                                                            )}
                                                        </a>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}

                        {proc && proc.pos.length > 0 && (
                            <div className="flex flex-wrap gap-2">
                                {proc.pos.map((o) => (
                                    <Button
                                        key={o.id}
                                        asChild
                                        size="sm"
                                        variant="outline"
                                    >
                                        <Link
                                            href={purchaseOrderShow(o.id).url}
                                        >
                                            <ExternalLink className="size-3.5" />
                                            PO {o.no} · {o.vendor} ·{' '}
                                            {formatMoney(
                                                o.total,
                                                o.currency,
                                                intlLocale,
                                            )}
                                        </Link>
                                    </Button>
                                ))}
                            </div>
                        )}
                    </section>
                )}
            </div>

            <div className="flex justify-end gap-2 border-t p-4">
                <Button asChild>
                    <Link href={projectShow(p.id).url}>
                        {t('projects.dashboard.progress.open_project')}
                    </Link>
                </Button>
            </div>
        </>
    );
}

function StageFileCard({
    projectId,
    file,
}: {
    readonly projectId: number;
    readonly file: StageFile;
}) {
    const { t } = useTranslation();
    const url = fileShow({ project: projectId, file: file.id }).url;
    const isImage = file.mime.startsWith('image/');

    if (file.missing) {
        return (
            <div className="flex items-center gap-2 rounded-lg border border-dashed p-3 text-xs text-muted-foreground">
                <FileWarning className="size-4 shrink-0" />
                <span className="truncate">
                    {file.name} ·{' '}
                    {t('projects.dashboard.progress.file_missing')}
                </span>
            </div>
        );
    }

    return (
        <a
            href={url}
            target="_blank"
            rel="noreferrer"
            className="group flex items-center gap-3 overflow-hidden rounded-lg border bg-background p-2 transition hover:border-foreground/30 hover:shadow-sm"
        >
            {isImage ? (
                <img
                    src={url}
                    alt={file.name}
                    loading="lazy"
                    className="size-14 shrink-0 rounded-md object-cover"
                />
            ) : (
                <span className="flex size-14 shrink-0 items-center justify-center rounded-md bg-muted">
                    <FileText className="size-6 text-muted-foreground" />
                </span>
            )}
            <span className="min-w-0 flex-1 truncate text-xs font-medium">
                {file.name}
            </span>
            <ExternalLink className="size-3.5 shrink-0 text-muted-foreground opacity-0 transition group-hover:opacity-100" />
        </a>
    );
}
