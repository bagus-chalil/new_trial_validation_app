import { Head, Link, router } from '@inertiajs/react';
import { ChevronDown, ChevronRight } from 'lucide-react';
import { Fragment, useState } from 'react';
import type { FormEvent } from 'react';
import { FilterBar, FilterSelect } from '@/components/filter-bar';
import Heading from '@/components/heading';
import { PaginationFooter } from '@/components/pagination-footer';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTranslation } from '@/hooks/use-translation';
import { show as journeyShow } from '@/routes/journey';
import { show as reportShow } from '@/routes/trials/report';
import { show as imMasterShow } from '@/routes/validation/im-masters';
import { show as imRevisionShow } from '@/routes/validation/im-revisions';
import { index as readinessIndex } from '@/routes/validation/readiness';

type CaseRef = { id: number; case_no: string };
type TrialRef = {
    id: number;
    trial_code: string;
    status: string;
    state: string;
};
type ImRef = {
    master_id: number;
    revision_id: number;
    im_number: string;
    revision_no: number;
    status: string;
    state: string;
};

type Row = {
    fg_code: string;
    name: string;
    risk: string | null;
    cohort: string | null;
    pie: { state: string; cases: CaseRef[] };
    trial: {
        state: string;
        attempts: number;
        latest: { id: number; trial_code: string; status: string } | null;
        items: TrialRef[];
    };
    im: {
        state: string;
        best: {
            master_id: number;
            revision_id: number;
            im_number: string;
            revision_no: number;
        } | null;
        items: ImRef[];
    };
    loops_open: number;
    ipc: {
        state: string;
        total: number;
        active: number;
        last_batch_no: string | null;
        last_run_id: string | null;
        last_stage: string | null;
        fail: number;
        review: number;
    };
};

type Filters = {
    q: string;
    pie: string;
    trial: string;
    im: string;
    ipc: string;
    risk: string;
    cohort: string;
};

type Props = {
    cards: Record<
        'tracked' | 'trial_in_review' | 'im_effective' | 'ipc_active',
        number
    >;
    lowRisk: { total: number; no_trial: number; avoided: number };
    ipcAvailable: boolean;
    rows: {
        data: Row[];
        current_page: number;
        last_page: number;
        total: number;
    };
    filters: Filters;
    options: Record<'pie' | 'trial' | 'im' | 'ipc', string[]>;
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

function stateClassName(state: string): string {
    if (GOOD.has(state)) {
        return 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-200';
    }

    if (BAD.has(state)) {
        return 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-200';
    }

    if (WARN.has(state)) {
        return 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200';
    }

    return 'bg-muted text-muted-foreground';
}

function StateBadge({ column, state }: { column: string; state: string }) {
    const { t } = useTranslation();

    return (
        <Badge variant="secondary" className={stateClassName(state)}>
            {t(`readiness.state.${column}.${state}`)}
        </Badge>
    );
}

function CellLink({
    href,
    children,
}: {
    href: string | null;
    children: React.ReactNode;
}) {
    return href ? (
        <Link href={href} className="hover:underline">
            {children}
        </Link>
    ) : (
        <>{children}</>
    );
}

export default function ReadinessIndex({
    cards,
    lowRisk,
    ipcAvailable,
    rows,
    filters,
    options,
}: Props) {
    const { t } = useTranslation();
    const [form, setForm] = useState<Filters>(filters);
    const [open, setOpen] = useState<string | null>(null);

    function apply(next: Filters) {
        router.get(readinessIndex().url, next, {
            preserveState: true,
            replace: true,
        });
    }

    function submit(e: FormEvent) {
        e.preventDefault();
        apply(form);
    }

    function change(key: keyof Filters, value: string) {
        const next = { ...form, [key]: value };
        setForm(next);
        apply(next);
    }

    const stateOptions = (column: 'pie' | 'trial' | 'im' | 'ipc') =>
        options[column].map((value) => ({
            value,
            label: t(`readiness.state.${column}.${value}`),
        }));

    return (
        <>
            <Head title={t('readiness.title')} />

            <div className="space-y-6 p-4">
                <Heading
                    title={t('readiness.title')}
                    description={t('readiness.description')}
                />

                {!ipcAvailable && (
                    <Alert>
                        <AlertDescription>
                            {t('readiness.ipc_unavailable')}
                        </AlertDescription>
                    </Alert>
                )}

                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {(
                        [
                            'tracked',
                            'trial_in_review',
                            'im_effective',
                            'ipc_active',
                        ] as const
                    ).map((key) => (
                        <Card key={key}>
                            <CardContent className="p-4">
                                <div className="text-xs text-muted-foreground">
                                    {t(`readiness.cards.${key}`)}
                                </div>
                                <div className="text-2xl font-semibold">
                                    {cards[key]}
                                </div>
                            </CardContent>
                        </Card>
                    ))}
                </div>

                <Card>
                    <CardContent className="flex flex-wrap items-center gap-x-6 gap-y-2 p-4 text-sm">
                        <span className="font-medium">
                            {t('readiness.low_risk.title')}
                        </span>
                        <span>
                            {t('readiness.low_risk.total')}:{' '}
                            <strong>{lowRisk.total}</strong>
                        </span>
                        <span>
                            {t('readiness.low_risk.no_trial')}:{' '}
                            <strong>{lowRisk.no_trial}</strong>
                        </span>
                        <span>
                            {t('readiness.low_risk.avoided')}:{' '}
                            <strong>{lowRisk.avoided}</strong>
                        </span>
                        <span className="text-xs text-muted-foreground">
                            {t('readiness.low_risk.hint')}
                        </span>
                    </CardContent>
                </Card>

                <FilterBar
                    searchValue={form.q}
                    onSearchChange={(q) => setForm({ ...form, q })}
                    searchPlaceholder={t('readiness.search')}
                    onSubmit={submit}
                    onReset={() => router.get(readinessIndex().url)}
                    hasActiveFilters={Object.values(filters).some(Boolean)}
                >
                    <FilterSelect
                        label={t('readiness.columns.pie')}
                        value={form.pie}
                        onChange={(v) => change('pie', v)}
                        options={stateOptions('pie')}
                    />
                    <FilterSelect
                        label={t('readiness.columns.trial')}
                        value={form.trial}
                        onChange={(v) => change('trial', v)}
                        options={stateOptions('trial')}
                    />
                    <FilterSelect
                        label={t('readiness.columns.im')}
                        value={form.im}
                        onChange={(v) => change('im', v)}
                        options={stateOptions('im')}
                    />
                    <FilterSelect
                        label={t('readiness.columns.ipc')}
                        value={form.ipc}
                        onChange={(v) => change('ipc', v)}
                        options={stateOptions('ipc')}
                    />
                    <FilterSelect
                        label={t('readiness.filters.risk')}
                        value={form.risk}
                        onChange={(v) => change('risk', v)}
                        options={['High', 'Medium', 'Low']}
                    />
                    <FilterSelect
                        label={t('readiness.filters.cohort')}
                        value={form.cohort}
                        onChange={(v) => change('cohort', v)}
                        options={['eligible', 'historical'].map((value) => ({
                            value,
                            label: t(`readiness.cohort.${value}`),
                        }))}
                    />
                </FilterBar>

                <Card>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead className="w-8" />
                                    <TableHead>
                                        {t('readiness.columns.fg')}
                                    </TableHead>
                                    <TableHead>
                                        {t('readiness.columns.pie')}
                                    </TableHead>
                                    <TableHead>
                                        {t('readiness.columns.trial')}
                                    </TableHead>
                                    <TableHead>
                                        {t('readiness.columns.im')}
                                    </TableHead>
                                    <TableHead>
                                        {t('readiness.columns.ipc')}
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rows.data.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={6}
                                            className="py-8 text-center text-muted-foreground"
                                        >
                                            {t('readiness.empty')}
                                        </TableCell>
                                    </TableRow>
                                )}
                                {rows.data.map((row) => {
                                    const expanded = open === row.fg_code;

                                    return (
                                        <Fragment key={row.fg_code}>
                                            <TableRow>
                                                <TableCell>
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        className="size-6"
                                                        onClick={() =>
                                                            setOpen(
                                                                expanded
                                                                    ? null
                                                                    : row.fg_code,
                                                            )
                                                        }
                                                    >
                                                        {expanded ? (
                                                            <ChevronDown className="size-4" />
                                                        ) : (
                                                            <ChevronRight className="size-4" />
                                                        )}
                                                    </Button>
                                                </TableCell>
                                                <TableCell>
                                                    <div className="font-medium">
                                                        {row.fg_code}
                                                    </div>
                                                    <div className="text-xs text-muted-foreground">
                                                        {row.name}
                                                        {row.risk
                                                            ? ` · ${row.risk}`
                                                            : ''}
                                                    </div>
                                                    {row.loops_open > 0 && (
                                                        <Badge
                                                            variant="secondary"
                                                            className="mt-1 bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200"
                                                        >
                                                            {t(
                                                                'readiness.loops_open',
                                                                {
                                                                    count: row.loops_open,
                                                                },
                                                            )}
                                                        </Badge>
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    <CellLink
                                                        href={
                                                            row.pie.cases[0]
                                                                ? journeyShow(
                                                                      row.pie
                                                                          .cases[0]
                                                                          .id,
                                                                  ).url
                                                                : null
                                                        }
                                                    >
                                                        <StateBadge
                                                            column="pie"
                                                            state={
                                                                row.pie.state
                                                            }
                                                        />
                                                    </CellLink>
                                                </TableCell>
                                                <TableCell>
                                                    <CellLink
                                                        href={
                                                            row.trial.latest
                                                                ? reportShow(
                                                                      row.trial
                                                                          .latest
                                                                          .id,
                                                                  ).url
                                                                : null
                                                        }
                                                    >
                                                        <StateBadge
                                                            column="trial"
                                                            state={
                                                                row.trial.state
                                                            }
                                                        />
                                                    </CellLink>
                                                    {row.trial.attempts > 0 && (
                                                        <div className="text-xs text-muted-foreground">
                                                            {t(
                                                                'readiness.detail.attempts',
                                                                {
                                                                    count: row
                                                                        .trial
                                                                        .attempts,
                                                                },
                                                            )}
                                                        </div>
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    <CellLink
                                                        href={
                                                            row.im.best
                                                                ? imRevisionShow(
                                                                      row.im
                                                                          .best
                                                                          .revision_id,
                                                                  ).url
                                                                : null
                                                        }
                                                    >
                                                        <StateBadge
                                                            column="im"
                                                            state={row.im.state}
                                                        />
                                                    </CellLink>
                                                    {row.im.best && (
                                                        <div className="text-xs text-muted-foreground">
                                                            {
                                                                row.im.best
                                                                    .im_number
                                                            }
                                                        </div>
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    <CellLink
                                                        href={
                                                            row.pie.cases[0]
                                                                ? journeyShow(
                                                                      row.pie
                                                                          .cases[0]
                                                                          .id,
                                                                  ).url
                                                                : null
                                                        }
                                                    >
                                                        <StateBadge
                                                            column="ipc"
                                                            state={
                                                                row.ipc.state
                                                            }
                                                        />
                                                    </CellLink>
                                                    {row.ipc.total > 0 && (
                                                        <div className="text-xs text-muted-foreground">
                                                            {t(
                                                                'readiness.detail.ipc_summary',
                                                                {
                                                                    total: row
                                                                        .ipc
                                                                        .total,
                                                                    active: row
                                                                        .ipc
                                                                        .active,
                                                                },
                                                            )}
                                                        </div>
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                            {expanded && (
                                                <TableRow className="bg-muted/30">
                                                    <TableCell />
                                                    <TableCell colSpan={5}>
                                                        <Detail row={row} />
                                                    </TableCell>
                                                </TableRow>
                                            )}
                                        </Fragment>
                                    );
                                })}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>

                <PaginationFooter
                    url={readinessIndex().url}
                    query={filters}
                    currentPage={rows.current_page}
                    lastPage={rows.last_page}
                    total={rows.total}
                    itemLabel="FG"
                />
            </div>
        </>
    );
}

function Detail({ row }: { row: Row }) {
    const { t } = useTranslation();
    const linkClass = 'text-primary underline-offset-4 hover:underline';

    return (
        <div className="grid gap-4 py-2 text-sm md:grid-cols-4">
            <div>
                <div className="mb-1 font-medium">
                    {t('readiness.detail.cases')}
                </div>
                {row.pie.cases.length === 0 && (
                    <div className="text-muted-foreground">
                        {t('readiness.detail.none')}
                    </div>
                )}
                {row.pie.cases.map((c) => (
                    <div key={c.id}>
                        <Link
                            href={journeyShow(c.id).url}
                            className={linkClass}
                        >
                            {c.case_no}
                        </Link>
                    </div>
                ))}
            </div>
            <div>
                <div className="mb-1 font-medium">
                    {t('readiness.detail.trials')}
                </div>
                {row.trial.items.length === 0 && (
                    <div className="text-muted-foreground">
                        {t('readiness.detail.none')}
                    </div>
                )}
                {row.trial.items.map((tr) => (
                    <div key={tr.id}>
                        <Link
                            href={reportShow(tr.id).url}
                            className={linkClass}
                        >
                            {tr.trial_code}
                        </Link>{' '}
                        <span className="text-xs text-muted-foreground">
                            {t(`readiness.state.trial.${tr.state}`)}
                        </span>
                    </div>
                ))}
            </div>
            <div>
                <div className="mb-1 font-medium">
                    {t('readiness.detail.im_revisions')}
                </div>
                {row.im.items.length === 0 && (
                    <div className="text-muted-foreground">
                        {t('readiness.detail.none')}
                    </div>
                )}
                {row.im.items.map((im) => (
                    <div key={im.revision_id}>
                        <Link
                            href={imMasterShow(im.master_id).url}
                            className={linkClass}
                        >
                            {im.im_number}
                        </Link>{' '}
                        <span className="text-xs text-muted-foreground">
                            {t(`readiness.state.im.${im.state}`)}
                        </span>
                    </div>
                ))}
            </div>
            <div>
                <div className="mb-1 font-medium">
                    {t('readiness.detail.ipc_batches')}
                </div>
                {row.ipc.total === 0 ? (
                    <div className="text-muted-foreground">
                        {t('readiness.detail.none')}
                    </div>
                ) : (
                    <>
                        <div>
                            {t('readiness.detail.ipc_summary', {
                                total: row.ipc.total,
                                active: row.ipc.active,
                            })}
                        </div>
                        <div className="text-xs text-muted-foreground">
                            {t('readiness.detail.ipc_last', {
                                batch: [
                                    row.ipc.last_batch_no,
                                    row.ipc.last_run_id,
                                ]
                                    .filter(Boolean)
                                    .join(' / '),
                                stage: row.ipc.last_stage ?? '-',
                            })}
                        </div>
                        {(row.ipc.fail > 0 || row.ipc.review > 0) && (
                            <div className="text-xs text-amber-700 dark:text-amber-300">
                                {t('readiness.detail.ipc_issues', {
                                    fail: row.ipc.fail,
                                    review: row.ipc.review,
                                })}
                            </div>
                        )}
                        <div className="text-xs text-muted-foreground">
                            {t('readiness.detail.ipc_note')}
                        </div>
                    </>
                )}
            </div>
        </div>
    );
}
