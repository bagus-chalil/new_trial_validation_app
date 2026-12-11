import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { Bar, BarChart, CartesianGrid, Legend, XAxis, YAxis } from 'recharts';
import Heading from '@/components/heading';
import { TrialMixingTabs } from '@/components/trial-mixing-tabs';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    ChartContainer,
    ChartTooltip,
    ChartTooltipContent,
} from '@/components/ui/chart';
import type { ChartConfig } from '@/components/ui/chart';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTranslation } from '@/hooks/use-translation';
import { mixingUrl } from '@/lib/validation-steps';

type Row = {
    id: number;
    mixing_code: string;
    product_name: string;
    batch_no: string;
    mixing_date: string | null;
    week: number | null;
    progress_status: string;
    first_batch_result: string | null;
    br_change: string | null;
    br_action_status: string | null;
    br_action_done_date: string | null;
    updated_by: string | null;
};

type Counts = {
    executed: number;
    pass: number;
    fail: number;
    remix: number;
    no_change: number;
    change: number;
    done: number;
    in_progress: number;
    percent_done: number;
};

type PageProps = {
    ready: boolean;
    year: number;
    years: number[];
    canUpdate: boolean;
    results: string[];
    brChanges: string[];
    brActions: string[];
    rows: Row[];
    weekly: (Counts & { week: string })[];
    yearly: (Counts & { year: number })[];
};

const NONE = '__none';

export default function MixingMonitoring({
    ready,
    year,
    years,
    canUpdate,
    results,
    brChanges,
    brActions,
    rows,
    weekly,
    yearly,
}: PageProps) {
    const { t } = useTranslation();
    const [editing, setEditing] = useState<Row | null>(null);
    const [form, setForm] = useState({
        first_batch_result: NONE,
        br_change: NONE,
        br_action_status: NONE,
        br_action_done_date: '',
    });
    const [saving, setSaving] = useState(false);

    const val = (v: string | null) =>
        v ? t(`mixing.monitoring.values.${v}`) : t('mixing.monitoring.none');

    const resultsConfig = {
        executed: {
            label: t('mixing.monitoring.series.executed'),
            color: 'var(--chart-1)',
        },
        pass: {
            label: t('mixing.monitoring.series.pass'),
            color: 'var(--chart-2)',
        },
        fail: {
            label: t('mixing.monitoring.series.fail'),
            color: 'var(--chart-3)',
        },
        remix: {
            label: t('mixing.monitoring.series.remix'),
            color: 'var(--chart-4)',
        },
    } satisfies ChartConfig;

    const brConfig = {
        done: {
            label: t('mixing.monitoring.series.done'),
            color: 'var(--chart-2)',
        },
        no_change: {
            label: t('mixing.monitoring.series.no_change'),
            color: 'var(--chart-1)',
        },
        in_progress: {
            label: t('mixing.monitoring.series.in_progress'),
            color: 'var(--chart-4)',
        },
    } satisfies ChartConfig;

    function open(row: Row) {
        setEditing(row);
        setForm({
            first_batch_result: row.first_batch_result ?? NONE,
            br_change: row.br_change ?? NONE,
            br_action_status: row.br_action_status ?? NONE,
            br_action_done_date: row.br_action_done_date ?? '',
        });
    }

    function save() {
        if (!editing) {
            return;
        }

        const clean = (v: string) => (v === NONE || v === '' ? null : v);
        setSaving(true);
        router.put(
            `/mixings/${editing.id}/monitoring`,
            {
                first_batch_result: clean(form.first_batch_result),
                br_change: clean(form.br_change),
                br_action_status: clean(form.br_action_status),
                br_action_done_date: clean(form.br_action_done_date),
            },
            {
                preserveScroll: true,
                onSuccess: () => setEditing(null),
                onFinish: () => setSaving(false),
            },
        );
    }

    function chooser(
        value: string,
        onChange: (v: string) => void,
        options: string[],
    ) {
        return (
            <Select value={value} onValueChange={onChange}>
                <SelectTrigger>
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value={NONE}>
                        {t('mixing.monitoring.none')}
                    </SelectItem>
                    {options.map((o) => (
                        <SelectItem key={o} value={o}>
                            {t(`mixing.monitoring.values.${o}`)}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        );
    }

    return (
        <>
            <Head title={t('mixing.monitoring.title')} />
            <div className="space-y-6 p-4">
                <TrialMixingTabs active="first_batch" />
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        title={t('mixing.monitoring.title')}
                        description={t('mixing.monitoring.subtitle')}
                    />
                    <div className="w-32">
                        <Label className="mb-1 block text-xs text-muted-foreground">
                            {t('mixing.monitoring.year')}
                        </Label>
                        <Select
                            value={String(year)}
                            onValueChange={(y) =>
                                router.get(
                                    '/mixings/monitoring',
                                    { year: y },
                                    { preserveState: true },
                                )
                            }
                        >
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {years.map((y) => (
                                    <SelectItem key={y} value={String(y)}>
                                        {y}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                {!ready && (
                    <Alert>
                        <AlertDescription>
                            {t('mixing.monitoring.not_ready')}
                        </AlertDescription>
                    </Alert>
                )}
                {ready && !canUpdate && (
                    <p className="text-sm text-muted-foreground">
                        {t('mixing.monitoring.read_only')}
                    </p>
                )}

                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                {t('mixing.monitoring.chart_results')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {weekly.length === 0 ? (
                                <p className="py-8 text-center text-sm text-muted-foreground">
                                    {t('mixing.monitoring.empty')}
                                </p>
                            ) : (
                                <ChartContainer
                                    config={resultsConfig}
                                    className="h-64 w-full"
                                >
                                    <BarChart data={weekly}>
                                        <CartesianGrid vertical={false} />
                                        <XAxis dataKey="week" />
                                        <YAxis allowDecimals={false} />
                                        <ChartTooltip
                                            content={<ChartTooltipContent />}
                                        />
                                        <Legend />
                                        <Bar
                                            dataKey="executed"
                                            fill="var(--color-executed)"
                                        />
                                        <Bar
                                            dataKey="pass"
                                            fill="var(--color-pass)"
                                        />
                                        <Bar
                                            dataKey="fail"
                                            fill="var(--color-fail)"
                                        />
                                        <Bar
                                            dataKey="remix"
                                            fill="var(--color-remix)"
                                        />
                                    </BarChart>
                                </ChartContainer>
                            )}
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                {t('mixing.monitoring.chart_br')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {weekly.length === 0 ? (
                                <p className="py-8 text-center text-sm text-muted-foreground">
                                    {t('mixing.monitoring.empty')}
                                </p>
                            ) : (
                                <ChartContainer
                                    config={brConfig}
                                    className="h-64 w-full"
                                >
                                    <BarChart data={weekly}>
                                        <CartesianGrid vertical={false} />
                                        <XAxis dataKey="week" />
                                        <YAxis allowDecimals={false} />
                                        <ChartTooltip
                                            content={<ChartTooltipContent />}
                                        />
                                        <Legend />
                                        <Bar
                                            dataKey="done"
                                            stackId="br"
                                            fill="var(--color-done)"
                                        />
                                        <Bar
                                            dataKey="no_change"
                                            stackId="br"
                                            fill="var(--color-no_change)"
                                        />
                                        <Bar
                                            dataKey="in_progress"
                                            stackId="br"
                                            fill="var(--color-in_progress)"
                                        />
                                    </BarChart>
                                </ChartContainer>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardContent className="pt-6">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>
                                        {t('mixing.monitoring.week')}
                                    </TableHead>
                                    <TableHead>
                                        {t('mixing.list.code')}
                                    </TableHead>
                                    <TableHead>
                                        {t('mixing.list.product')}
                                    </TableHead>
                                    <TableHead>
                                        {t('mixing.list.batch')}
                                    </TableHead>
                                    <TableHead>
                                        {t('mixing.list.date')}
                                    </TableHead>
                                    <TableHead>
                                        {t('mixing.monitoring.result')}
                                    </TableHead>
                                    <TableHead>
                                        {t('mixing.monitoring.br')}
                                    </TableHead>
                                    <TableHead>
                                        {t('mixing.monitoring.br_action')}
                                    </TableHead>
                                    <TableHead>
                                        {t('mixing.monitoring.done_date')}
                                    </TableHead>
                                    {canUpdate && <TableHead />}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rows.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={10}
                                            className="text-center text-muted-foreground"
                                        >
                                            {t('mixing.monitoring.empty')}
                                        </TableCell>
                                    </TableRow>
                                )}
                                {rows.map((r) => (
                                    <TableRow key={r.id}>
                                        <TableCell>
                                            {r.week ? `W${r.week}` : '-'}
                                        </TableCell>
                                        <TableCell className="font-medium">
                                            <a
                                                href={mixingUrl.show(r.id)}
                                                className="hover:underline"
                                            >
                                                {r.mixing_code}
                                            </a>
                                        </TableCell>
                                        <TableCell>{r.product_name}</TableCell>
                                        <TableCell>{r.batch_no}</TableCell>
                                        <TableCell>
                                            {r.mixing_date ?? '-'}
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="outline">
                                                {val(r.first_batch_result)}
                                            </Badge>
                                        </TableCell>
                                        <TableCell>
                                            {val(r.br_change)}
                                        </TableCell>
                                        <TableCell>
                                            {r.br_change === 'Change'
                                                ? val(r.br_action_status)
                                                : '-'}
                                        </TableCell>
                                        <TableCell>
                                            {r.br_action_done_date ?? '-'}
                                        </TableCell>
                                        {canUpdate && (
                                            <TableCell>
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() => open(r)}
                                                >
                                                    {t(
                                                        'mixing.monitoring.update',
                                                    )}
                                                </Button>
                                            </TableCell>
                                        )}
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">
                            {t('mixing.monitoring.table_title')}
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>
                                        {t('mixing.monitoring.cols.year')}
                                    </TableHead>
                                    <TableHead>
                                        {t('mixing.monitoring.series.executed')}
                                    </TableHead>
                                    <TableHead>
                                        {t('mixing.monitoring.cols.change')}
                                    </TableHead>
                                    <TableHead>
                                        {t(
                                            'mixing.monitoring.series.no_change',
                                        )}
                                    </TableHead>
                                    <TableHead>
                                        {t('mixing.monitoring.series.done')}
                                    </TableHead>
                                    <TableHead>
                                        {t(
                                            'mixing.monitoring.series.in_progress',
                                        )}
                                    </TableHead>
                                    <TableHead>
                                        {t(
                                            'mixing.monitoring.cols.percent_done',
                                        )}
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {yearly.map((y) => (
                                    <TableRow key={y.year}>
                                        <TableCell className="font-medium">
                                            {y.year}
                                        </TableCell>
                                        <TableCell>{y.executed}</TableCell>
                                        <TableCell>{y.change}</TableCell>
                                        <TableCell>{y.no_change}</TableCell>
                                        <TableCell>{y.done}</TableCell>
                                        <TableCell>{y.in_progress}</TableCell>
                                        <TableCell>{y.percent_done}%</TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            </div>

            <Dialog
                open={editing !== null}
                onOpenChange={(o) => !o && setEditing(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {t('mixing.monitoring.update_title')}
                            {editing ? ` · ${editing.mixing_code}` : ''}
                        </DialogTitle>
                    </DialogHeader>
                    <div className="space-y-4">
                        <div className="space-y-1.5">
                            <Label>{t('mixing.monitoring.result')}</Label>
                            {chooser(
                                form.first_batch_result,
                                (v) =>
                                    setForm({ ...form, first_batch_result: v }),
                                results,
                            )}
                        </div>
                        <div className="space-y-1.5">
                            <Label>{t('mixing.monitoring.br')}</Label>
                            {chooser(
                                form.br_change,
                                (v) => setForm({ ...form, br_change: v }),
                                brChanges,
                            )}
                        </div>
                        {form.br_change === 'Change' && (
                            <>
                                <div className="space-y-1.5">
                                    <Label>
                                        {t('mixing.monitoring.br_action')}
                                    </Label>
                                    {chooser(
                                        form.br_action_status,
                                        (v) =>
                                            setForm({
                                                ...form,
                                                br_action_status: v,
                                            }),
                                        brActions,
                                    )}
                                </div>
                                {form.br_action_status === 'Done' && (
                                    <div className="space-y-1.5">
                                        <Label>
                                            {t('mixing.monitoring.done_date')}
                                        </Label>
                                        <Input
                                            type="date"
                                            value={form.br_action_done_date}
                                            onChange={(e) =>
                                                setForm({
                                                    ...form,
                                                    br_action_done_date:
                                                        e.target.value,
                                                })
                                            }
                                        />
                                    </div>
                                )}
                            </>
                        )}
                    </div>
                    <DialogFooter>
                        <Button onClick={save} disabled={saving}>
                            {t('mixing.monitoring.save')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
