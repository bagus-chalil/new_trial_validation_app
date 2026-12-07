import { Link } from '@inertiajs/react';
import { CategoryBarChart } from '@/components/dashboard/category-bar-chart';
import type { DrilldownTarget } from '@/components/dashboard/drilldown-dialog';
import { DrilldownHint } from '@/components/dashboard/drilldown-hint';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import { index as lineConfigIndex } from '@/routes/validation/line-configuration';

export type StatusBuckets = {
    total: number;
    in_review: number;
    awaiting_approval: number;
    done: number;
    revision_required: number;
    rejected: number;
};

export type ValidationOverviewData = {
    risk: { high: number; medium: number; low: number } | null;
    npd: StatusBuckets | null;
    improvement: StatusBuckets | null;
    npdProductTypes: { label: string; count: number }[];
    lineConfig:
        | (Omit<StatusBuckets, 'total' | 'rejected'> & {
              qty: number;
              draft: number;
              bottleneck: { department: string; count: number } | null;
          })
        | null;
    mixing: StatusBuckets & {
        machines: { label: string; count: number }[];
        risk: { label: string; count: number }[];
        types: { label: string; count: number }[];
        unrecorded: number;
    };
};

const BUCKETS = [
    { key: 'in_review', tone: 'bg-blue-500' },
    { key: 'awaiting_approval', tone: 'bg-orange-500' },
    { key: 'done', tone: 'bg-emerald-500' },
    { key: 'revision_required', tone: 'bg-amber-500' },
    { key: 'rejected', tone: 'bg-red-500' },
] as const;

function StatusCard({
    title,
    caption,
    data,
    skip = [],
    hrefFor,
    onSelect,
}: {
    title: string;
    caption?: string;
    data: Partial<StatusBuckets>;
    skip?: string[];
    hrefFor?: (key: string) => string;
    /** Opens the dashboard drill-down for a bucket (bucket key, shown label). */
    onSelect?: (key: string, label: string) => void;
}) {
    const { t } = useTranslation();
    const buckets = BUCKETS.filter((b) => !skip.includes(b.key));

    return (
        <Card className="h-full">
            <CardHeader className="pb-2">
                <CardTitle className="text-base">{title}</CardTitle>
                {caption && (
                    <p className="text-xs text-muted-foreground">{caption}</p>
                )}
            </CardHeader>
            <CardContent className="space-y-3">
                {data.total !== undefined && (
                    <p className="text-3xl font-semibold tabular-nums">
                        {data.total}
                    </p>
                )}
                <ul className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                    {buckets.map((b) => {
                        const inner = (
                            <>
                                <div className="flex items-center gap-1.5 text-[11px] text-muted-foreground">
                                    <span
                                        className={cn(
                                            'size-2 rounded-full',
                                            b.tone,
                                        )}
                                    />
                                    {t(`dashboard.overview.${b.key}`)}
                                </div>
                                <div className="text-lg font-semibold tabular-nums">
                                    {data[b.key] ?? 0}
                                </div>
                            </>
                        );

                        return (
                            <li key={b.key}>
                                {hrefFor ? (
                                    <Link
                                        href={hrefFor(b.key)}
                                        className="block rounded-lg border bg-muted/30 px-3 py-2 transition-colors hover:bg-muted"
                                    >
                                        {inner}
                                    </Link>
                                ) : onSelect ? (
                                    <button
                                        type="button"
                                        disabled={(data[b.key] ?? 0) === 0}
                                        onClick={() =>
                                            onSelect(
                                                b.key,
                                                t(
                                                    `dashboard.overview.${b.key}`,
                                                ),
                                            )
                                        }
                                        className="block w-full rounded-lg border bg-muted/30 px-3 py-2 text-left transition-colors hover:bg-muted disabled:cursor-default disabled:hover:bg-muted/30"
                                    >
                                        {inner}
                                    </button>
                                ) : (
                                    <div className="rounded-lg border bg-muted/30 px-3 py-2">
                                        {inner}
                                    </div>
                                )}
                            </li>
                        );
                    })}
                </ul>
                {onSelect && !hrefFor && <DrilldownHint />}
            </CardContent>
        </Card>
    );
}

function RiskCard({
    risk,
    onSelect,
}: {
    risk: NonNullable<ValidationOverviewData['risk']>;
    onSelect?: (value: string, label: string) => void;
}) {
    const { t } = useTranslation();
    const total = risk.high + risk.medium + risk.low;
    const rows = [
        { key: 'high', value: risk.high, tone: 'bg-red-500' },
        { key: 'medium', value: risk.medium, tone: 'bg-amber-500' },
        { key: 'low', value: risk.low, tone: 'bg-emerald-500' },
    ] as const;

    return (
        <Card className="h-full">
            <CardHeader className="pb-2">
                <CardTitle className="text-base">
                    {t('dashboard.overview.risk_title')}
                </CardTitle>
                <p className="text-xs text-muted-foreground">
                    {t('dashboard.overview.risk_caption')}
                </p>
            </CardHeader>
            <CardContent className="space-y-3">
                {rows.map((r) => (
                    <button
                        type="button"
                        key={r.key}
                        disabled={!onSelect || r.value === 0}
                        onClick={() =>
                            onSelect?.(
                                r.key.charAt(0).toUpperCase() + r.key.slice(1),
                                t(`dashboard.overview.risk_${r.key}`),
                            )
                        }
                        className="block w-full space-y-1 rounded-md text-left enabled:cursor-pointer enabled:hover:bg-muted/50"
                    >
                        <div className="flex justify-between text-sm">
                            <span>{t(`dashboard.overview.risk_${r.key}`)}</span>
                            <span className="font-semibold tabular-nums">
                                {r.value}
                            </span>
                        </div>
                        <div className="h-2 overflow-hidden rounded-full bg-muted">
                            <div
                                className={cn('h-full rounded-full', r.tone)}
                                style={{
                                    width: `${total ? (r.value / total) * 100 : 0}%`,
                                }}
                            />
                        </div>
                    </button>
                ))}
                {onSelect && <DrilldownHint />}
            </CardContent>
        </Card>
    );
}

export function ValidationOverview({
    data,
    section,
    onDrill,
    canDrillRisk = false,
}: {
    data: ValidationOverviewData;
    section: 'fillpack' | 'mixing';
    /** Opens the dashboard drill-down (DashboardDrilldown::CHARTS key). */
    onDrill?: (target: DrilldownTarget) => void;
    /** Risk lists Assessments: only for users who may open the register. */
    canDrillRisk?: boolean;
}) {
    const { t } = useTranslation();
    const drill = (chart: string, chartTitle: string) =>
        onDrill
            ? (value: string, label: string) =>
                  onDrill({ chart, chartTitle, value, label })
            : undefined;

    return (
        <section className="space-y-4">
            {section === 'fillpack' ? (
                <div className="grid gap-4 lg:grid-cols-3">
                    {data.risk && (
                        <RiskCard
                            risk={data.risk}
                            onSelect={
                                canDrillRisk
                                    ? drill(
                                          'risk',
                                          t('dashboard.overview.risk_title'),
                                      )
                                    : undefined
                            }
                        />
                    )}
                    {data.npd && (
                        <StatusCard
                            title={t('dashboard.overview.npd_title')}
                            caption={t('dashboard.overview.trials_caption')}
                            data={data.npd}
                            onSelect={drill(
                                'npd_status',
                                t('dashboard.overview.npd_title'),
                            )}
                        />
                    )}
                    {data.improvement && (
                        <StatusCard
                            title={t('dashboard.overview.imp_title')}
                            caption={t('dashboard.overview.trials_caption')}
                            data={data.improvement}
                            onSelect={drill(
                                'imp_status',
                                t('dashboard.overview.imp_title'),
                            )}
                        />
                    )}

                    <Card className="h-full lg:col-span-2">
                        <CardHeader className="pb-2">
                            <CardTitle className="text-base">
                                {t('dashboard.overview.npd_types_title')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <CategoryBarChart
                                data={data.npdProductTypes}
                                emptyMessage={t('dashboard.overview.empty')}
                                onSelect={drill(
                                    'npd_packaging_type',
                                    t('dashboard.overview.npd_types_title'),
                                )}
                            />
                        </CardContent>
                    </Card>

                    <Card className="h-full">
                        <CardHeader className="pb-2">
                            <CardTitle className="text-base">
                                {t('dashboard.overview.sales_title')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <p className="text-sm text-muted-foreground">
                                {t('dashboard.overview.sales_pending')}
                            </p>
                        </CardContent>
                    </Card>

                    {data.lineConfig && (
                        <div className="lg:col-span-3">
                            <StatusCard
                                title={t('dashboard.overview.line_title')}
                                caption={`${t('dashboard.overview.line_caption')} · ${t('dashboard.overview.line_qty')}: ${data.lineConfig.qty} · ${t('dashboard.overview.line_draft')}: ${data.lineConfig.draft} · ${t('dashboard.overview.line_bottleneck')}: ${
                                    data.lineConfig.bottleneck
                                        ? `${data.lineConfig.bottleneck.department} (${data.lineConfig.bottleneck.count})`
                                        : t('dashboard.overview.line_none')
                                }`}
                                data={data.lineConfig}
                                skip={['rejected']}
                                hrefFor={(key) =>
                                    lineConfigIndex({ query: { status: key } })
                                        .url
                                }
                            />
                        </div>
                    )}
                </div>
            ) : (
                <div className="grid gap-4 lg:grid-cols-2">
                    <StatusCard
                        title={t('dashboard.overview.mixing_title')}
                        caption={t('dashboard.overview.mixing_note')}
                        data={data.mixing}
                        onSelect={drill(
                            'mixing_status',
                            t('dashboard.overview.mixing_title'),
                        )}
                    />
                    <Card className="h-full">
                        <CardHeader className="pb-2">
                            <CardTitle className="text-base">
                                {t('dashboard.overview.mixing_machines')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <CategoryBarChart
                                data={data.mixing.machines}
                                emptyMessage={t('dashboard.overview.empty')}
                                onSelect={drill(
                                    'mixing_machine',
                                    t('dashboard.overview.mixing_machines'),
                                )}
                            />
                        </CardContent>
                    </Card>
                    <Card className="h-full">
                        <CardHeader className="pb-2">
                            <CardTitle className="text-base">
                                {t('dashboard.overview.mixing_risk')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <CategoryBarChart
                                data={data.mixing.risk.map((r) => ({
                                    ...r,
                                    value: r.label,
                                    label: t(`mixing.risks.${r.label}`),
                                }))}
                                emptyMessage={t('dashboard.overview.empty')}
                                onSelect={drill(
                                    'mixing_risk',
                                    t('dashboard.overview.mixing_risk'),
                                )}
                            />
                            {data.mixing.unrecorded > 0 && (
                                <p className="mt-2 text-xs text-muted-foreground">
                                    {t('dashboard.overview.mixing_unrecorded', {
                                        count: data.mixing.unrecorded,
                                    })}
                                </p>
                            )}
                        </CardContent>
                    </Card>
                    <Card className="h-full">
                        <CardHeader className="pb-2">
                            <CardTitle className="text-base">
                                {t('dashboard.overview.mixing_types')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <CategoryBarChart
                                data={data.mixing.types.map((r) => ({
                                    ...r,
                                    value: r.label,
                                    label: t(`mixing.types.${r.label}`),
                                }))}
                                emptyMessage={t('dashboard.overview.empty')}
                                onSelect={drill(
                                    'mixing_type',
                                    t('dashboard.overview.mixing_types'),
                                )}
                            />
                        </CardContent>
                    </Card>
                </div>
            )}
        </section>
    );
}
