import { Link } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { drilldown } from '@/actions/App/Http/Controllers/DashboardController';
import { Badge } from '@/components/ui/badge';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTranslation } from '@/hooks/use-translation';
import {
    trialStatusBadgeClassName,
    trialStatusLabel,
} from '@/lib/trial-status';

/**
 * Piloting feedback #2: a dashboard chart category clicked open. `chart` is a
 * key of DashboardDrilldown::CHARTS, `value` the stored (untranslated) value,
 * `label` what the chart showed for it.
 */
export type DrilldownTarget = {
    chart: string;
    chartTitle: string;
    value: string;
    label: string;
};

type DrilldownRow = {
    fg_code: string | null;
    name: string;
    packaging_type: string | null;
    count: number;
    latest: {
        kind: 'trial' | 'mixing' | 'assessment';
        code: string;
        url: string;
        status: string;
        date: string | null;
    };
};

type DrilldownResult = {
    records: number;
    skus: number;
    truncated: boolean;
    rows: DrilldownRow[];
};

const MAX_ROWS = 500;

type State =
    | { kind: 'loading' }
    | { kind: 'error' }
    | { kind: 'done'; data: DrilldownResult };

export function DrilldownDialog({
    target,
    period,
    onClose,
}: {
    target: DrilldownTarget | null;
    period: { from: string; to: string };
    onClose: () => void;
}) {
    const { t, formatDateOnly } = useTranslation();
    const [state, setState] = useState<State>({ kind: 'loading' });
    const [search, setSearch] = useState('');

    useEffect(() => {
        if (!target) {
            return;
        }

        const controller = new AbortController();
        const url = drilldown.url({
            query: {
                chart: target.chart,
                value: target.value,
                ...(period.from && period.to
                    ? { period_from: period.from, period_to: period.to }
                    : {}),
            },
        });

        fetch(url, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        })
            .then((response) => {
                if (!response.ok) {
                    throw new Error(String(response.status));
                }

                return response.json() as Promise<DrilldownResult>;
            })
            .then((data) => setState({ kind: 'done', data }))
            .catch((error: unknown) => {
                if (!controller.signal.aborted) {
                    console.error(error);
                    setState({ kind: 'error' });
                }
            });

        return () => controller.abort();
    }, [target, period.from, period.to]);

    const rows = useMemo(() => {
        if (state.kind !== 'done') {
            return [];
        }

        const needle = search.trim().toLowerCase();

        if (needle === '') {
            return state.data.rows;
        }

        return state.data.rows.filter((row) =>
            [row.fg_code, row.name, row.packaging_type, row.latest.code]
                .filter(Boolean)
                .some((v) => String(v).toLowerCase().includes(needle)),
        );
    }, [state, search]);

    const periodText =
        period.from && period.to
            ? t('dashboard.drilldown.period_range', {
                  from: formatDateOnly(period.from),
                  to: formatDateOnly(period.to),
              })
            : t('dashboard.drilldown.period_all');

    const statusCell = (row: DrilldownRow) => {
        if (row.latest.kind === 'assessment') {
            return (
                <Badge variant="outline">
                    {t(
                        `dashboard.overview.risk_${row.latest.status.toLowerCase()}`,
                    )}
                </Badge>
            );
        }

        return (
            <Badge
                variant="outline"
                className={trialStatusBadgeClassName(row.latest.status, null)}
            >
                {trialStatusLabel(t, row.latest.status)}
            </Badge>
        );
    };

    return (
        <Dialog
            open={target !== null}
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
        >
            <DialogContent className="flex max-h-[85vh] flex-col sm:max-w-6xl">
                <DialogHeader>
                    <DialogTitle>
                        {target &&
                            t('dashboard.drilldown.title', {
                                chart: target.chartTitle,
                                value: target.label,
                            })}
                    </DialogTitle>
                    <DialogDescription>
                        {state.kind === 'done'
                            ? `${t('dashboard.drilldown.summary', {
                                  records: state.data.records,
                                  skus: state.data.skus,
                              })} · ${periodText}`
                            : periodText}
                    </DialogDescription>
                </DialogHeader>

                {state.kind === 'loading' && (
                    <p className="flex items-center gap-2 py-8 text-sm text-muted-foreground">
                        <Loader2 className="size-4 animate-spin" />
                        {t('dashboard.drilldown.loading')}
                    </p>
                )}

                {state.kind === 'error' && (
                    <p className="py-8 text-sm text-destructive">
                        {t('dashboard.drilldown.error')}
                    </p>
                )}

                {state.kind === 'done' && state.data.rows.length === 0 && (
                    <p className="py-8 text-sm text-muted-foreground">
                        {t('dashboard.drilldown.empty')}
                    </p>
                )}

                {state.kind === 'done' && state.data.rows.length > 0 && (
                    <>
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder={t('dashboard.drilldown.search')}
                        />
                        <div className="min-h-0 flex-1 overflow-auto rounded-md border">
                            <Table>
                                <TableHeader className="sticky top-0 bg-background">
                                    <TableRow>
                                        <TableHead>
                                            {t('dashboard.drilldown.col_fg')}
                                        </TableHead>
                                        <TableHead>
                                            {t('dashboard.drilldown.col_sku')}
                                        </TableHead>
                                        <TableHead>
                                            {t(
                                                'dashboard.drilldown.col_packaging',
                                            )}
                                        </TableHead>
                                        <TableHead className="text-right">
                                            {t('dashboard.drilldown.col_count')}
                                        </TableHead>
                                        <TableHead>
                                            {t(
                                                'dashboard.drilldown.col_latest',
                                            )}
                                        </TableHead>
                                        <TableHead>
                                            {t(
                                                'dashboard.drilldown.col_status',
                                            )}
                                        </TableHead>
                                        <TableHead>
                                            {t('dashboard.drilldown.col_date')}
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {rows.map((row) => (
                                        <TableRow
                                            key={`${row.fg_code ?? ''}|${row.name}`}
                                        >
                                            <TableCell className="font-mono text-xs whitespace-nowrap">
                                                {row.fg_code ?? (
                                                    <span className="text-muted-foreground italic">
                                                        {t(
                                                            'dashboard.drilldown.no_fg',
                                                        )}
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell className="min-w-56 whitespace-normal">
                                                {row.name}
                                            </TableCell>
                                            <TableCell className="whitespace-normal">
                                                {row.packaging_type ?? '-'}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {row.count}
                                            </TableCell>
                                            <TableCell className="whitespace-nowrap">
                                                {row.latest.code ? (
                                                    <Link
                                                        href={row.latest.url}
                                                        className="font-medium underline-offset-4 hover:underline"
                                                    >
                                                        {row.latest.code}
                                                    </Link>
                                                ) : (
                                                    '-'
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                {statusCell(row)}
                                            </TableCell>
                                            <TableCell className="whitespace-nowrap">
                                                {row.latest.date
                                                    ? formatDateOnly(
                                                          row.latest.date,
                                                      )
                                                    : '-'}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                    {rows.length === 0 && (
                                        <TableRow>
                                            <TableCell
                                                colSpan={7}
                                                className="py-6 text-center text-muted-foreground"
                                            >
                                                {t(
                                                    'dashboard.drilldown.no_match',
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    )}
                                </TableBody>
                            </Table>
                        </div>
                        {state.data.truncated && (
                            <p className="text-xs text-muted-foreground">
                                {t('dashboard.drilldown.truncated', {
                                    max: MAX_ROWS,
                                })}
                            </p>
                        )}
                    </>
                )}
            </DialogContent>
        </Dialog>
    );
}
