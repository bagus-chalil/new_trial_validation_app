import {
    AlertTriangle,
    CalendarRange,
    ChevronRight,
    ChevronsDownUp,
    ChevronsUpDown,
} from 'lucide-react';
import { useState } from 'react';
import { STATUS_COLOR } from '@/components/projects/project-progress-dialog';
import type { BoardRow } from '@/components/projects/project-progress-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import { projectStatusClassName, projectStatusLabel } from '@/lib/project';

const PAGE_SIZE = 8;

/** Progress bar coloured by status, with an optional "planned" marker. */
export function StatusProgressBar({
    value,
    status,
    planned,
    height = 'h-2.5',
}: {
    readonly value: number;
    readonly status: string;
    readonly planned?: number | null;
    readonly height?: string;
}) {
    const clamped = Math.max(0, Math.min(100, value));
    const color = STATUS_COLOR[status] ?? '#94a3b8';

    return (
        <div
            className={`relative w-full rounded-full bg-muted ${height}`}
            role="progressbar"
            aria-valuenow={clamped}
            aria-valuemin={0}
            aria-valuemax={100}
        >
            <div
                className="h-full rounded-full transition-all duration-500"
                style={{
                    width: `${clamped}%`,
                    background: `linear-gradient(90deg, ${color}cc, ${color})`,
                }}
            />
            {planned !== null && planned !== undefined && planned > 0 && (
                <span
                    className="absolute -top-0.5 -bottom-0.5 w-0.5 rounded bg-foreground/50"
                    style={{ left: `${Math.min(100, planned)}%` }}
                />
            )}
        </div>
    );
}

export function ProgressBoard({
    board,
    onOpen,
}: {
    readonly board: BoardRow[];
    readonly onOpen: (id: number) => void;
}) {
    const { t } = useTranslation();
    const [expanded, setExpanded] = useState<Record<number, boolean>>({});
    const rows = board;
    const [page, setPage] = useState(1);
    const lastPage = Math.max(1, Math.ceil(rows.length / PAGE_SIZE));
    const current = Math.min(page, lastPage);
    const pageRows = rows.slice((current - 1) * PAGE_SIZE, current * PAGE_SIZE);
    const expandable = pageRows.filter((p) => p.stages_total > 0);
    const allExpanded =
        expandable.length > 0 && expandable.every((p) => expanded[p.id]);

    return (
        <Card>
            <CardHeader className="space-y-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 className="font-semibold">
                            {t('projects.dashboard.board.title')}
                        </h3>
                        <p className="text-sm text-muted-foreground">
                            {t('projects.dashboard.board.description')}
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <span className="rounded-full bg-muted px-3 py-1 text-xs font-medium tabular-nums">
                            {t('projects.dashboard.board.count', {
                                count: rows.length,
                            })}
                        </span>
                        {expandable.length > 0 && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    setExpanded(
                                        allExpanded
                                            ? {}
                                            : Object.fromEntries(
                                                  expandable.map((p) => [
                                                      p.id,
                                                      true,
                                                  ]),
                                              ),
                                    )
                                }
                            >
                                {allExpanded ? (
                                    <ChevronsDownUp className="size-4" />
                                ) : (
                                    <ChevronsUpDown className="size-4" />
                                )}
                                {allExpanded
                                    ? t('projects.dashboard.board.collapse_all')
                                    : t('projects.dashboard.board.expand_all')}
                            </Button>
                        )}
                    </div>
                </div>
            </CardHeader>

            <CardContent>
                {rows.length === 0 ? (
                    <p className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">
                        {t('projects.dashboard.board.empty')}
                    </p>
                ) : (
                    <ul className="space-y-3">
                        {pageRows.map((p) => {
                            const color = STATUS_COLOR[p.status] ?? '#94a3b8';
                            const open = !!expanded[p.id];

                            return (
                                <li
                                    key={p.id}
                                    className="overflow-hidden rounded-xl border bg-card transition hover:shadow-md"
                                    style={{ borderLeft: `4px solid ${color}` }}
                                >
                                    <div className="flex items-stretch">
                                        <button
                                            type="button"
                                            onClick={() => onOpen(p.id)}
                                            className="grid min-w-0 flex-1 gap-4 p-4 text-left hover:bg-muted/30 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:grid-cols-[minmax(0,1.1fr)_minmax(0,2fr)_auto] lg:items-center"
                                        >
                                            <div className="min-w-0 space-y-1.5">
                                                <b className="block truncate text-sm">
                                                    {p.name}
                                                </b>
                                                <div className="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground">
                                                    <span className="font-mono">
                                                        {p.code}
                                                    </span>
                                                    <span>
                                                        · {p.pic_name || '-'}
                                                    </span>
                                                    {p.category && (
                                                        <span className="rounded bg-muted px-1.5 py-0.5 text-[11px] font-medium text-foreground/80">
                                                            {p.category}
                                                        </span>
                                                    )}
                                                </div>
                                            </div>

                                            <div className="min-w-0 space-y-2">
                                                <div className="flex items-center gap-3">
                                                    <StatusProgressBar
                                                        value={p.progress}
                                                        status={p.status}
                                                        planned={
                                                            p.status ===
                                                            'Completed'
                                                                ? null
                                                                : p.planned
                                                        }
                                                    />
                                                    <b
                                                        className="w-11 shrink-0 text-right text-sm tabular-nums"
                                                        style={{ color }}
                                                    >
                                                        {p.progress}%
                                                    </b>
                                                </div>
                                                {p.stage_strip.length > 0 && (
                                                    <div
                                                        className="flex gap-0.5"
                                                        aria-hidden
                                                    >
                                                        {p.stage_strip.map(
                                                            (s, i) => (
                                                                <span
                                                                    key={i}
                                                                    className="h-1.5 flex-1 rounded-full"
                                                                    style={{
                                                                        background:
                                                                            s.status ===
                                                                            'Not Started'
                                                                                ? 'var(--border)'
                                                                                : STATUS_COLOR[
                                                                                      s
                                                                                          .status
                                                                                  ],
                                                                    }}
                                                                    title={`${i + 1}. ${s.name} · ${projectStatusLabel(t, s.status)}`}
                                                                />
                                                            ),
                                                        )}
                                                    </div>
                                                )}
                                                <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
                                                    <span className="inline-flex items-center gap-1">
                                                        <CalendarRange className="size-3" />
                                                        {p.start_date ?? '-'} →{' '}
                                                        {p.end_date ?? '-'}
                                                    </span>
                                                    {p.completed_on && (
                                                        <b className="text-emerald-600 dark:text-emerald-400">
                                                            {t(
                                                                'projects.dashboard.board.completed_on',
                                                                {
                                                                    date: p.completed_on,
                                                                },
                                                            )}
                                                        </b>
                                                    )}
                                                    {p.stages_total > 0 && (
                                                        <span className="min-w-0 truncate">
                                                            {p.current_stage
                                                                ? t(
                                                                      'projects.dashboard.board.stage_current',
                                                                      {
                                                                          name: p.current_stage,
                                                                          done: p.stages_done,
                                                                          total: p.stages_total,
                                                                      },
                                                                  )
                                                                : t(
                                                                      'projects.dashboard.board.all_done',
                                                                  )}
                                                        </span>
                                                    )}
                                                    {p.late_stages > 0 &&
                                                        p.status !==
                                                            'Completed' && (
                                                            <b className="inline-flex items-center gap-1 text-red-600 dark:text-red-400">
                                                                <AlertTriangle className="size-3" />
                                                                {t(
                                                                    'projects.dashboard.board.late_stages',
                                                                    {
                                                                        count: p.late_stages,
                                                                    },
                                                                )}
                                                            </b>
                                                        )}
                                                </div>
                                            </div>

                                            <div className="flex items-center gap-2 lg:flex-col lg:items-end">
                                                <Badge
                                                    variant="outline"
                                                    className={projectStatusClassName(
                                                        p.status,
                                                    )}
                                                >
                                                    {projectStatusLabel(
                                                        t,
                                                        p.status,
                                                    )}
                                                </Badge>
                                                {p.at_risk && (
                                                    <Badge className="bg-orange-500 text-white hover:bg-orange-500">
                                                        {t(
                                                            'projects.dashboard.board.at_risk',
                                                        )}
                                                    </Badge>
                                                )}
                                            </div>
                                        </button>

                                        {p.stages_total > 0 && (
                                            <button
                                                type="button"
                                                aria-expanded={open}
                                                aria-label={t(
                                                    'projects.dashboard.board.toggle_stages',
                                                    { name: p.name },
                                                )}
                                                onClick={() =>
                                                    setExpanded((prev) => ({
                                                        ...prev,
                                                        [p.id]: !prev[p.id],
                                                    }))
                                                }
                                                className="flex w-10 shrink-0 items-center justify-center border-l text-muted-foreground hover:bg-muted hover:text-foreground"
                                            >
                                                <ChevronRight
                                                    className={`size-4 transition-transform ${open ? 'rotate-90' : ''}`}
                                                />
                                            </button>
                                        )}
                                    </div>

                                    {open && (
                                        <ul className="divide-y border-t bg-muted/20 text-sm">
                                            {p.stages.map((st, i) => (
                                                <li
                                                    key={st.id}
                                                    className="grid gap-2 px-4 py-2.5 sm:grid-cols-[minmax(0,1.4fr)_minmax(0,1.6fr)_minmax(0,9rem)_auto] sm:items-center"
                                                >
                                                    <span className="min-w-0">
                                                        <b className="block truncate">
                                                            {i + 1}. {st.name}
                                                        </b>
                                                        {st.pic_name && (
                                                            <span className="text-xs text-muted-foreground">
                                                                {st.pic_name}
                                                            </span>
                                                        )}
                                                    </span>
                                                    <span className="text-xs text-muted-foreground">
                                                        {t(
                                                            'projects.dashboard.board.plan_dates',
                                                            {
                                                                from:
                                                                    st.plan_start ??
                                                                    '-',
                                                                to:
                                                                    st.plan_end ??
                                                                    '-',
                                                            },
                                                        )}
                                                        {(st.actual_start ||
                                                            st.actual_end) &&
                                                            ` · ${t(
                                                                'projects.dashboard.board.actual_dates',
                                                                {
                                                                    from:
                                                                        st.actual_start ??
                                                                        '-',
                                                                    to:
                                                                        st.actual_end ??
                                                                        '...',
                                                                },
                                                            )}`}
                                                    </span>
                                                    <span className="flex items-center gap-2">
                                                        <StatusProgressBar
                                                            value={st.progress}
                                                            status={st.status}
                                                            height="h-1.5"
                                                        />
                                                        <span className="w-9 text-right text-xs tabular-nums">
                                                            {st.progress}%
                                                        </span>
                                                    </span>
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
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                )}
                {rows.length > PAGE_SIZE && (
                    <div className="mt-4 flex flex-wrap items-center justify-between gap-2 border-t pt-4 text-sm">
                        <span className="text-muted-foreground tabular-nums">
                            {(current - 1) * PAGE_SIZE + 1}–
                            {Math.min(current * PAGE_SIZE, rows.length)} /{' '}
                            {rows.length}
                        </span>
                        <div className="flex items-center gap-1">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={current === 1}
                                onClick={() => setPage(current - 1)}
                            >
                                ‹
                            </Button>
                            {Array.from({ length: lastPage }, (_, i) => i + 1)
                                .filter(
                                    (n) =>
                                        n === 1 ||
                                        n === lastPage ||
                                        Math.abs(n - current) <= 1,
                                )
                                .map((n, i, arr) => (
                                    <span
                                        key={n}
                                        className="flex items-center gap-1"
                                    >
                                        {i > 0 && n - arr[i - 1] > 1 && (
                                            <span className="px-1 text-muted-foreground">
                                                …
                                            </span>
                                        )}
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant={
                                                n === current
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                            onClick={() => setPage(n)}
                                        >
                                            {n}
                                        </Button>
                                    </span>
                                ))}
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={current === lastPage}
                                onClick={() => setPage(current + 1)}
                            >
                                ›
                            </Button>
                        </div>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
