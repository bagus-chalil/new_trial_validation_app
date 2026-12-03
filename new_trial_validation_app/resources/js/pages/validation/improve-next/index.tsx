import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { FilterBar, FilterField } from '@/components/filter-bar';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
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
import { journeyResultClassName, journeyResultLabel } from '@/lib/journey';
import { show as journeyShow } from '@/routes/journey';
import { index as improvementsIndex } from '@/routes/projects/improvements';
import { show as reportShow } from '@/routes/trials/report';
import { index as improveNextIndex } from '@/routes/validation/improve-next';

type Row = {
    trial_id: number;
    trial_code: string;
    product_name: string;
    finish_good_code: string | null;
    product_type: string | null;
    approved_at: string | null;
    case_id: number | null;
    case_no: string | null;
    client_note: string | null;
    result: string;
};

type Filters = { q: string; from: string; to: string; product_type: string };

export default function ImproveNextIndex({
    rows,
    filters,
    canCreateImprovement,
}: {
    rows: Row[];
    filters: Filters;
    canCreateImprovement: boolean;
}) {
    const { t, formatDateOnly } = useTranslation();
    const [form, setForm] = useState<Filters>(filters);

    function submit(e: FormEvent) {
        e.preventDefault();
        router.get(improveNextIndex().url, form, {
            preserveState: true,
            replace: true,
        });
    }

    return (
        <>
            <Head title={t('improve_next.title')} />

            <div className="space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title={t('improve_next.title')}
                        description={t('improve_next.description')}
                    />
                    {canCreateImprovement && (
                        <Button asChild variant="outline">
                            <Link href={improvementsIndex().url}>
                                {t('improve_next.create_improvement')}
                            </Link>
                        </Button>
                    )}
                </div>

                <FilterBar
                    searchValue={form.q}
                    onSearchChange={(q) => setForm({ ...form, q })}
                    searchPlaceholder={t('improve_next.search')}
                    onSubmit={submit}
                    onReset={() => router.get(improveNextIndex().url)}
                    hasActiveFilters={Object.values(filters).some(Boolean)}
                >
                    <FilterField label={t('improve_next.from')}>
                        <Input
                            type="date"
                            value={form.from}
                            onChange={(e) =>
                                setForm({ ...form, from: e.target.value })
                            }
                        />
                    </FilterField>
                    <FilterField label={t('improve_next.to')}>
                        <Input
                            type="date"
                            value={form.to}
                            onChange={(e) =>
                                setForm({ ...form, to: e.target.value })
                            }
                        />
                    </FilterField>
                </FilterBar>

                <Card>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>
                                        {t('improve_next.columns.trial')}
                                    </TableHead>
                                    <TableHead>
                                        {t('improve_next.columns.product')}
                                    </TableHead>
                                    <TableHead>
                                        {t('improve_next.columns.case')}
                                    </TableHead>
                                    <TableHead>
                                        {t('improve_next.columns.approved')}
                                    </TableHead>
                                    <TableHead>
                                        {t('improve_next.columns.result')}
                                    </TableHead>
                                    <TableHead>
                                        {t('improve_next.columns.client_note')}
                                    </TableHead>
                                    {canCreateImprovement && <TableHead />}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rows.map((row) => (
                                    <TableRow key={row.trial_id}>
                                        <TableCell className="font-medium">
                                            <Link
                                                href={
                                                    reportShow(row.trial_id).url
                                                }
                                                className="text-primary underline-offset-4 hover:underline"
                                            >
                                                {row.trial_code}
                                            </Link>
                                        </TableCell>
                                        <TableCell>
                                            <div>{row.product_name}</div>
                                            <div className="text-xs text-muted-foreground">
                                                {row.finish_good_code}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            {row.case_id ? (
                                                <Link
                                                    href={
                                                        journeyShow(row.case_id)
                                                            .url
                                                    }
                                                    className="text-primary underline-offset-4 hover:underline"
                                                >
                                                    {row.case_no}
                                                </Link>
                                            ) : (
                                                '-'
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            {row.approved_at
                                                ? formatDateOnly(
                                                      row.approved_at,
                                                  )
                                                : '-'}
                                        </TableCell>
                                        <TableCell>
                                            <Badge
                                                variant="secondary"
                                                className={journeyResultClassName(
                                                    row.result,
                                                )}
                                            >
                                                {journeyResultLabel(
                                                    t,
                                                    row.result,
                                                )}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="max-w-xs truncate text-xs">
                                            {row.client_note ?? '-'}
                                        </TableCell>
                                        {canCreateImprovement && (
                                            <TableCell className="text-right">
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    <Link
                                                        href={
                                                            improvementsIndex({
                                                                query: {
                                                                    from_trial:
                                                                        row.trial_id,
                                                                },
                                                            }).url
                                                        }
                                                    >
                                                        {t(
                                                            'improve_next.create_from_trial',
                                                        )}
                                                    </Link>
                                                </Button>
                                            </TableCell>
                                        )}
                                    </TableRow>
                                ))}
                                {rows.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={6}
                                            className="text-center text-muted-foreground"
                                        >
                                            {t('improve_next.empty')}
                                        </TableCell>
                                    </TableRow>
                                )}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

ImproveNextIndex.layout = {
    breadcrumbs: [{ title: 'Improve Next Batch', href: improveNextIndex() }],
};
