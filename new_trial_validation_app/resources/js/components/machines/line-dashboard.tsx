import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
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
import { index as machinesIndex } from '@/routes/admin/machines';

type Row = {
    label: string;
    category?: string;
    equipment: number | null;
    total: number;
    active: number;
    idle: number;
    maintenance: number;
    installation: number;
    to_verify: number;
    complete: number;
};

type Totals = Record<
    | 'equipment'
    | 'total'
    | 'active'
    | 'idle'
    | 'maintenance'
    | 'installation'
    | 'to_verify'
    | 'complete',
    number
>;

export type DashboardData = {
    kpi: {
        total: number;
        active: number;
        idle_maintenance: number;
        to_verify: number;
        equipment: number;
        complete: number;
    };
    categoryCards: { category: string; total: number }[];
    links: { layout: number; tooling: number; total: number };
    byCategory: Row[];
    byCategoryTotal: Totals;
    categoryMissing: number;
    byType: Row[];
    byTypeTotal: Totals;
    typeMissing: number;
};

const NAVY = 'bg-[#1f3a5f] text-white hover:bg-[#1f3a5f]';

function Kpi({
    label,
    value,
    href,
    tone = 'bg-[#2a7f8f]',
}: {
    label: string;
    value: number;
    href?: string;
    tone?: string;
}) {
    const body = (
        <div
            className={`rounded-md px-4 py-3 text-white ${tone} ${href ? 'transition-opacity hover:opacity-90' : ''}`}
        >
            <div className="text-xs font-medium tracking-wide uppercase opacity-90">
                {label}
            </div>
            <div className="text-3xl font-semibold tabular-nums">{value}</div>
        </div>
    );

    return href ? <Link href={href}>{body}</Link> : body;
}

function Breakdown({
    title,
    firstHeader,
    showCategory,
    showEquipment,
    rows,
    totals,
    note,
    warn,
    categoryHref,
}: {
    title: string;
    firstHeader: string;
    showCategory?: boolean;
    showEquipment?: boolean;
    rows: Row[];
    totals: Totals;
    note: ReactNode;
    warn: boolean;
    categoryHref: (row: Row) => string;
}) {
    const { t } = useTranslation();
    const num = (n: number) => (
        <TableCell className="text-right tabular-nums">{n}</TableCell>
    );
    const head = (label: string, right = true) => (
        <TableHead className={`${right ? 'text-right' : ''} text-white`}>
            {label}
        </TableHead>
    );

    return (
        <Card>
            <CardContent className="space-y-3 pt-6">
                <h3 className="text-base font-semibold">{title}</h3>
                <Table>
                    <TableHeader>
                        <TableRow className={NAVY}>
                            {head(firstHeader, false)}
                            {showCategory &&
                                head(t('machines.dash.category'), false)}
                            {showEquipment &&
                                head(t('machines.dash.equipment'))}
                            {head(t('machines.dash.total'))}
                            {head(t('machines.dash.active'))}
                            {head(t('machines.dash.idle'))}
                            {head(t('machines.dash.under_maint'))}
                            {head(t('machines.dash.under_install'))}
                            {head(t('machines.dash.to_verify'))}
                            {head(t('machines.dash.complete'))}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.map((r) => (
                            <TableRow key={r.label}>
                                <TableCell className="font-medium">
                                    <Link
                                        href={categoryHref(r)}
                                        className="hover:underline"
                                    >
                                        {r.label}
                                    </Link>
                                </TableCell>
                                {showCategory && (
                                    <TableCell className="text-muted-foreground">
                                        {r.category}
                                    </TableCell>
                                )}
                                {showEquipment && num(r.equipment ?? 0)}
                                {num(r.total)}
                                {num(r.active)}
                                {num(r.idle)}
                                {num(r.maintenance)}
                                {num(r.installation)}
                                {num(r.to_verify)}
                                {num(r.complete)}
                            </TableRow>
                        ))}
                        <TableRow className="bg-muted/60 font-semibold">
                            <TableCell>
                                {t('machines.dash.grand_total')}
                            </TableCell>
                            {showCategory && <TableCell />}
                            {showEquipment && num(totals.equipment)}
                            {num(totals.total)}
                            {num(totals.active)}
                            {num(totals.idle)}
                            {num(totals.maintenance)}
                            {num(totals.installation)}
                            {num(totals.to_verify)}
                            {num(totals.complete)}
                        </TableRow>
                    </TableBody>
                </Table>
                <p
                    className={`text-xs ${warn ? 'font-medium text-amber-700 dark:text-amber-400' : 'text-muted-foreground'}`}
                >
                    {note}
                </p>
            </CardContent>
        </Card>
    );
}

/** The Excel "Dashboard" sheet. Every number is computed on the server. */
export function LineDashboardPane({ data }: { data: DashboardData }) {
    const { t } = useTranslation();
    const lines = (query: Record<string, string>) =>
        machinesIndex({ query: { tab: 'lines', ...query } }).url;

    if (data.kpi.total === 0) {
        return (
            <p className="p-6 text-center text-muted-foreground">
                {t('machines.dash.empty')}
            </p>
        );
    }

    return (
        <div className="space-y-6">
            <div>
                <h2 className="text-lg font-semibold tracking-wide">
                    {t('machines.dash.title')}
                </h2>
                <p className="text-sm text-muted-foreground">
                    {t('machines.dash.subtitle')}
                </p>
            </div>

            <div className="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
                <Kpi
                    label={t('machines.dash.total_lines')}
                    value={data.kpi.total}
                    href={lines({})}
                    tone="bg-[#1f3a5f]"
                />
                <Kpi
                    label={t('machines.dash.active')}
                    value={data.kpi.active}
                    href={lines({ status: 'Active' })}
                    tone="bg-emerald-700"
                />
                <Kpi
                    label={t('machines.dash.idle_maint')}
                    value={data.kpi.idle_maintenance}
                    tone="bg-sky-700"
                />
                <Kpi
                    label={t('machines.dash.to_verify')}
                    value={data.kpi.to_verify}
                    href={lines({ status: 'To be verified' })}
                    tone="bg-amber-600"
                />
                <Kpi
                    label={t('machines.dash.equipment_registered')}
                    value={data.kpi.equipment}
                />
                <Kpi
                    label={t('machines.dash.data_complete')}
                    value={data.kpi.complete}
                />
            </div>

            <div className="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
                {data.categoryCards.map((c) => (
                    <Kpi
                        key={c.category}
                        label={
                            c.category === 'Other Categories'
                                ? t('machines.dash.other_categories')
                                : c.category
                        }
                        value={c.total}
                        href={
                            c.category === 'Other Categories'
                                ? undefined
                                : lines({ category: c.category })
                        }
                    />
                ))}
            </div>

            <p className="text-sm text-muted-foreground">
                {t('machines.dash.links', {
                    layout: data.links.layout,
                    tooling: data.links.tooling,
                    total: data.links.total,
                })}
            </p>

            <Breakdown
                title={t('machines.dash.by_category')}
                firstHeader={t('machines.dash.category')}
                showEquipment
                rows={data.byCategory}
                totals={data.byCategoryTotal}
                warn={data.categoryMissing !== 0}
                note={
                    data.categoryMissing === 0
                        ? t('machines.dash.check_ok_category', {
                              n: data.kpi.total,
                          })
                        : t('machines.dash.check_warn_category', {
                              n: data.categoryMissing,
                          })
                }
                categoryHref={(r) => lines({ category: r.label })}
            />

            <Breakdown
                title={t('machines.dash.by_type')}
                firstHeader={t('machines.dash.line_type')}
                showCategory
                rows={data.byType}
                totals={data.byTypeTotal}
                warn={data.typeMissing !== 0}
                note={
                    <>
                        {data.typeMissing === 0
                            ? t('machines.dash.check_ok_type', {
                                  n: data.kpi.total,
                              })
                            : t('machines.dash.check_warn_type', {
                                  n: data.typeMissing,
                              })}{' '}
                        {t('machines.dash.complete_note')}
                    </>
                }
                categoryHref={(r) => lines({ q: r.label })}
            />
        </div>
    );
}
