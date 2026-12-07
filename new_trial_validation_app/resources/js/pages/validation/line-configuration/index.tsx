import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { LINE_CONFIGURATION_ANCHOR } from '@/components/trials/line-configuration-report-section';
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
import { show as reportShow } from '@/routes/trials/report';
import { index as lineConfigIndex } from '@/routes/validation/line-configuration';

const STATUSES = [
    'draft',
    'in_review',
    'awaiting_approval',
    'done',
    'revision_required',
] as const;

type Status = (typeof STATUSES)[number];

type WaitingOn = 'maker' | 'checked_prod' | 'approved_pie';

type Row = {
    trial_id: number;
    trial_code: string;
    product_name: string;
    fg_code: string | null;
    status: Status;
    version: number;
    report_date: string | null;
    tooling_codes: string[];
    waiting_on: WaitingOn | null;
    waiting_on_me: boolean;
};

export default function LineConfigurationIndex({
    rows,
    counts,
    status,
    lanes,
}: {
    rows: Row[];
    counts: Record<Status | 'waiting_on_me', number>;
    status: Status | 'waiting_on_me' | null;
    lanes: { approved_pie: string; checked_prod: string };
}) {
    const { t, formatDateOnly } = useTranslation();
    const label = (s: Status) =>
        s === 'draft'
            ? t('dashboard.overview.line_draft')
            : t(`dashboard.overview.${s}`);
    const waitingLabel = (w: WaitingOn) =>
        w === 'maker' ? t('dashboard.line_list.waiting_maker') : lanes[w];

    return (
        <>
            <Head title={t('dashboard.line_list.title')} />

            <div className="space-y-6 p-4">
                <Heading
                    title={t('dashboard.line_list.title')}
                    description={t('dashboard.line_list.description')}
                />

                <div className="flex flex-wrap gap-2">
                    <Button
                        asChild
                        size="sm"
                        variant={status === null ? 'default' : 'outline'}
                    >
                        <Link href={lineConfigIndex().url}>
                            {t('dashboard.line_list.all')}
                        </Link>
                    </Button>
                    <Button
                        asChild
                        size="sm"
                        variant={
                            status === 'waiting_on_me' ? 'default' : 'outline'
                        }
                    >
                        <Link
                            href={
                                lineConfigIndex({
                                    query: { status: 'waiting_on_me' },
                                }).url
                            }
                        >
                            {t('dashboard.line_list.waiting_on_me')} (
                            {counts.waiting_on_me ?? 0})
                        </Link>
                    </Button>
                    {STATUSES.map((s) => (
                        <Button
                            key={s}
                            asChild
                            size="sm"
                            variant={status === s ? 'default' : 'outline'}
                        >
                            <Link
                                href={
                                    lineConfigIndex({ query: { status: s } })
                                        .url
                                }
                            >
                                {label(s)} ({counts[s] ?? 0})
                            </Link>
                        </Button>
                    ))}
                </div>

                <Card>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>
                                        {t('dashboard.line_list.col_trial')}
                                    </TableHead>
                                    <TableHead>
                                        {t('dashboard.line_list.col_product')}
                                    </TableHead>
                                    <TableHead>
                                        {t('dashboard.line_list.col_tooling')}
                                    </TableHead>
                                    <TableHead>
                                        {t('dashboard.line_list.col_status')}
                                    </TableHead>
                                    <TableHead>
                                        {t('dashboard.line_list.col_waiting')}
                                    </TableHead>
                                    <TableHead>
                                        {t('dashboard.line_list.col_date')}
                                    </TableHead>
                                    <TableHead />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rows.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={7}
                                            className="text-center text-muted-foreground"
                                        >
                                            {t('dashboard.line_list.empty')}
                                        </TableCell>
                                    </TableRow>
                                )}
                                {rows.map((r) => (
                                    <TableRow
                                        key={`${r.trial_id}-${r.version}`}
                                    >
                                        <TableCell className="font-medium">
                                            {r.trial_code}
                                        </TableCell>
                                        <TableCell className="min-w-64 whitespace-normal">
                                            {r.product_name}
                                            {r.fg_code && (
                                                <div className="text-xs text-muted-foreground">
                                                    {r.fg_code}
                                                </div>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            {r.tooling_codes.length > 0
                                                ? r.tooling_codes.join(', ')
                                                : '-'}
                                        </TableCell>
                                        <TableCell>
                                            <Badge
                                                variant="outline"
                                                className="whitespace-nowrap"
                                            >
                                                {label(r.status)}
                                                {r.version > 1 &&
                                                    ` · ${t('dashboard.line_list.version')}${r.version}`}
                                            </Badge>
                                        </TableCell>
                                        <TableCell>
                                            {r.waiting_on ? (
                                                <div className="flex flex-wrap items-center gap-1">
                                                    <span className="text-sm">
                                                        {waitingLabel(
                                                            r.waiting_on,
                                                        )}
                                                    </span>
                                                    {r.waiting_on_me && (
                                                        <Badge className="bg-brand text-white">
                                                            {t(
                                                                'dashboard.line_list.waiting_you',
                                                            )}
                                                        </Badge>
                                                    )}
                                                </div>
                                            ) : (
                                                '-'
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            {formatDateOnly(r.report_date)}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="outline"
                                            >
                                                <Link
                                                    href={`${reportShow(r.trial_id).url}#${LINE_CONFIGURATION_ANCHOR}`}
                                                >
                                                    {t(
                                                        'dashboard.line_list.open',
                                                    )}
                                                </Link>
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

LineConfigurationIndex.layout = {
    breadcrumbs: [{ title: 'Line Configuration', href: lineConfigIndex() }],
};
