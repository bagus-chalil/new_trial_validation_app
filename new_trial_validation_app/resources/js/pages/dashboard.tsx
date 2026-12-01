import { Head, router } from '@inertiajs/react';
import {
    Activity,
    AlertTriangle,
    Building2,
    CheckCircle2,
    Clock,
    FileEdit,
    FlaskConical,
    FolderKanban,
    ListChecks,
    PackageCheck,
    Percent,
    Search,
    XCircle,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { CategoryBarChart } from '@/components/dashboard/category-bar-chart';
import { KpiTile } from '@/components/dashboard/kpi-tile';
import { DashboardPeriodFilter } from '@/components/dashboard/period-filter';
import type { DashboardPeriod } from '@/components/dashboard/period-filter';
import { ProductTypePieChart } from '@/components/dashboard/product-type-pie-chart';
import type { ProjectOverviewData } from '@/components/dashboard/project-overview';
import { ProjectOverview } from '@/components/dashboard/project-overview';
import type { SkuTrendData } from '@/components/dashboard/sku-trend-chart';
import { SkuTrendChart } from '@/components/dashboard/sku-trend-chart';
import { StatusDistributionChart } from '@/components/dashboard/status-distribution-chart';
import type { StatusDatum } from '@/components/dashboard/status-distribution-chart';
import { TrendChart } from '@/components/dashboard/trend-chart';
import type { TrendDatum } from '@/components/dashboard/trend-chart';
import { ValidationOverview } from '@/components/dashboard/validation-overview';
import type { ValidationOverviewData } from '@/components/dashboard/validation-overview';
import type { ActiveFilterChip } from '@/components/filter-bar';
import { FilterBar, FilterField, FilterSelect } from '@/components/filter-bar';
import Heading from '@/components/heading';
import { TrialsTable } from '@/components/trials-table';
import type { TrialRow } from '@/components/trials-table';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/hooks/use-translation';
import { TRIAL_STATUSES, trialStatusLabel } from '@/lib/trial-status';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as trialsIndex } from '@/routes/trials';
import type { Paginated } from '@/types';

type Summary = {
    total: number;
    total_mixing: number;
    total_filling: number;
    draft: number;
    in_review: number;
    ready: number;
    approved: number;
    need_revision: number;
    rejected: number;
};

type Filters = {
    q: string;
    product_type: string;
    validation_scope: string;
    date_from: string;
    date_to: string;
    status: string;
};

type Headline = {
    approvalRate: number | null;
    avgApprovalDays: number | null;
    activeTrials: number;
    bottleneckDepartment: { department: string; count: number } | null;
};

type Overview = {
    headline: Headline;
    trend: TrendDatum[];
    skuTrend: SkuTrendData;
    statusBreakdown: StatusDatum[];
    productTypeBreakdown: { label: string; count: number }[];
    productTypePie: { label: string; count: number }[];
    departmentPending: { department: string; count: number }[];
};

type PageProps = {
    projectOverview: ProjectOverviewData | null;
    trials: Paginated<TrialRow>;
    filters: Filters;
    productTypes: string[];
    validationScopes: string[];
    summary: Summary;
    overview: Overview;
    period: DashboardPeriod;
    validationOverview: ValidationOverviewData;
    leadTime: {
        avg_days: number | null;
        samples: number;
        defaulted: number;
        total: number;
    } | null;
};

type DashboardTab = 'project' | 'fillpack' | 'mixing';

const TAB_STORAGE_KEY = 'dashboard.tab';
const DASHBOARD_TABS: { key: DashboardTab; icon: typeof ListChecks }[] = [
    { key: 'project', icon: FolderKanban },
    { key: 'fillpack', icon: PackageCheck },
    { key: 'mixing', icon: FlaskConical },
];

function isDashboardTab(value: unknown): value is DashboardTab {
    return DASHBOARD_TABS.some((tab) => tab.key === value);
}

function initialTab(): DashboardTab {
    try {
        const fromUrl = new URLSearchParams(window.location.search).get('tab');

        if (isDashboardTab(fromUrl)) {
            return fromUrl;
        }

        const stored = window.localStorage.getItem(TAB_STORAGE_KEY);

        if (isDashboardTab(stored)) {
            return stored;
        }
    } catch {
        // storage can be blocked; fall through to the default tab
    }

    return 'fillpack';
}

const summaryCards: {
    key: keyof Summary;
    /** Stored trial status this card counts; null for the overall total. */
    status: string | null;
    href: () => string;
    icon: typeof ListChecks;
}[] = [
    {
        key: 'total',
        status: null,
        href: () => dashboard().url,
        icon: ListChecks,
    },
    {
        key: 'draft',
        status: 'Draft',
        href: () => dashboard({ query: { status: 'Draft' } }).url,
        icon: FileEdit,
    },
    {
        key: 'in_review',
        status: 'In Review',
        href: () =>
            trialsIndex('tracking', { query: { status: 'In Review' } }).url,
        icon: Search,
    },
    {
        key: 'ready',
        status: 'Ready for Approval',
        href: () =>
            trialsIndex('tracking', { query: { status: 'Ready for Approval' } })
                .url,
        icon: Clock,
    },
    {
        key: 'approved',
        status: 'Approved',
        href: () => trialsIndex('approved').url,
        icon: CheckCircle2,
    },
    {
        key: 'need_revision',
        status: 'Need Revision',
        href: () => trialsIndex('need-revision').url,
        icon: AlertTriangle,
    },
    {
        key: 'rejected',
        status: 'Rejected',
        href: () => trialsIndex('rejected').url,
        icon: XCircle,
    },
];

export default function Dashboard({
    trials,
    filters,
    productTypes,
    validationScopes,
    summary,
    overview,
    projectOverview,
    period,
    validationOverview,
    leadTime,
}: PageProps) {
    const { t, intlLocale } = useTranslation();
    const [form, setForm] = useState<Filters>(filters);
    const [tab, setTab] = useState<DashboardTab>(initialTab);

    function changeTab(next: DashboardTab) {
        setTab(next);

        try {
            window.localStorage.setItem(TAB_STORAGE_KEY, next);
        } catch {
            // remembering the tab is a convenience only
        }
    }

    // The overview period (KPIs/cards/charts) and the trial-list filters
    // below are independent, but each request must carry the other along
    // so changing one never silently resets the other.
    const periodQuery: Record<string, string> = period.from
        ? { period_from: period.from, period_to: period.to }
        : {};

    function visit(
        listFilters: Partial<Filters>,
        nextPeriod: Record<string, string> = periodQuery,
    ) {
        router.get(
            dashboard().url,
            { ...listFilters, ...nextPeriod },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    function submit(e: FormEvent) {
        e.preventDefault();
        visit(form);
    }

    function reset() {
        router.get(dashboard().url, periodQuery);
    }

    function clearFilter(key: keyof Filters) {
        const next = { ...form, [key]: '' };
        setForm(next);
        visit(next);
    }

    function changePeriod(next: DashboardPeriod) {
        visit(
            filters,
            next.from && next.to
                ? { period_from: next.from, period_to: next.to }
                : {},
        );
    }

    const chip = (label: string, value: string) =>
        t('dashboard.filters.chip', { label, value });
    // Trial::productTypeBreakdown() buckets the tail into a fixed 'Lainnya'
    // label; translate it for display only.
    const otherBucket = (label: string) =>
        label === 'Lainnya' ? t('dashboard.charts.other') : label;
    const headline = overview.headline;

    const hasActiveFilters = Object.values(filters).some(Boolean);
    const activeChips: ActiveFilterChip[] = [
        filters.q && {
            key: 'q',
            label: chip(t('dashboard.filters.search'), filters.q),
            onClear: () => clearFilter('q'),
        },
        filters.status && {
            key: 'status',
            label: chip(
                t('dashboard.filters.status'),
                trialStatusLabel(t, filters.status),
            ),
            onClear: () => clearFilter('status'),
        },
        filters.product_type && {
            key: 'product_type',
            label: chip(
                t('dashboard.filters.product_type'),
                filters.product_type,
            ),
            onClear: () => clearFilter('product_type'),
        },
        filters.validation_scope && {
            key: 'validation_scope',
            label: chip(
                t('dashboard.filters.trial_type'),
                filters.validation_scope,
            ),
            onClear: () => clearFilter('validation_scope'),
        },
        filters.date_from && {
            key: 'date_from',
            label: chip(t('dashboard.filters.date_from'), filters.date_from),
            onClear: () => clearFilter('date_from'),
        },
        filters.date_to && {
            key: 'date_to',
            label: chip(t('dashboard.filters.date_to'), filters.date_to),
            onClear: () => clearFilter('date_to'),
        },
    ].filter(Boolean) as ActiveFilterChip[];

    return (
        <>
            <Head title={t('common.nav.dashboard')} />

            <div className="space-y-6 p-4">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <Heading
                        title={t('dashboard.title')}
                        description={t('dashboard.description')}
                    />
                    <DashboardPeriodFilter
                        period={period}
                        onChange={changePeriod}
                    />
                </div>

                <div
                    role="tablist"
                    className="inline-flex rounded-xl border bg-muted/40 p-1"
                >
                    {DASHBOARD_TABS.map(({ key, icon: Icon }) => (
                        <button
                            key={key}
                            type="button"
                            role="tab"
                            aria-selected={tab === key}
                            onClick={() => changeTab(key)}
                            className={cn(
                                'flex items-center gap-2 rounded-lg px-4 py-1.5 text-sm font-medium transition-colors',
                                tab === key
                                    ? 'bg-background text-foreground shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            <Icon className="size-4" />
                            {t(`dashboard.tabs.${key}`)}
                        </button>
                    ))}
                </div>

                <p className="-mt-2 text-sm text-muted-foreground">
                    {t(`dashboard.tabs.${tab}_source`)}
                </p>

                {tab === 'project' &&
                    (projectOverview ? (
                        <ProjectOverview data={projectOverview} />
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            {t('dashboard.tabs.project_empty')}
                        </p>
                    ))}

                {tab === 'mixing' && (
                    <ValidationOverview
                        data={validationOverview}
                        section="mixing"
                    />
                )}

                {tab === 'fillpack' && (
                    <>
                        <section className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            <KpiTile
                                label={t('dashboard.kpi.approval_rate')}
                                value={
                                    headline.approvalRate === null
                                        ? t('dashboard.kpi.no_data')
                                        : `${headline.approvalRate.toLocaleString(intlLocale)}%`
                                }
                                caption={t(
                                    'dashboard.kpi.approval_rate_caption',
                                )}
                                icon={Percent}
                                accent
                            />
                            <KpiTile
                                label={t('dashboard.kpi.avg_approval_time')}
                                value={
                                    headline.avgApprovalDays === null
                                        ? t('dashboard.kpi.no_data')
                                        : t('dashboard.kpi.days', {
                                              count: headline.avgApprovalDays.toLocaleString(
                                                  intlLocale,
                                              ),
                                          })
                                }
                                caption={t(
                                    'dashboard.kpi.avg_approval_time_caption',
                                )}
                                icon={Clock}
                            />
                            <KpiTile
                                label={t('dashboard.kpi.active_trials')}
                                value={headline.activeTrials}
                                caption={t(
                                    'dashboard.kpi.active_trials_caption',
                                )}
                                icon={Activity}
                            />
                            <KpiTile
                                label={t('dashboard.kpi.bottleneck')}
                                value={
                                    headline.bottleneckDepartment?.department ??
                                    t('dashboard.kpi.bottleneck_none')
                                }
                                caption={
                                    headline.bottleneckDepartment
                                        ? t(
                                              'dashboard.kpi.bottleneck_caption',
                                              {
                                                  count: headline
                                                      .bottleneckDepartment
                                                      .count,
                                              },
                                          )
                                        : t(
                                              'dashboard.kpi.bottleneck_none_caption',
                                          )
                                }
                                icon={Building2}
                            />
                        </section>

                        <section className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7">
                            {summaryCards.map((card) => (
                                <a
                                    key={card.key}
                                    href={card.href()}
                                    className="block"
                                >
                                    <Card
                                        className={
                                            'h-full gap-2 py-4 transition-colors hover:bg-muted' +
                                            (card.key === 'total'
                                                ? ' border-l-4 border-l-brand'
                                                : '')
                                        }
                                    >
                                        <CardContent className="flex h-full items-center justify-between px-4">
                                            <div>
                                                <span className="text-sm text-muted-foreground">
                                                    {card.status === null
                                                        ? t(
                                                              'dashboard.summary.total',
                                                          )
                                                        : trialStatusLabel(
                                                              t,
                                                              card.status,
                                                          )}
                                                </span>
                                                <div className="text-2xl font-semibold">
                                                    {summary[card.key]}
                                                </div>
                                                <div className="mt-1 text-xs text-muted-foreground">
                                                    {card.key === 'total'
                                                        ? t(
                                                              'dashboard.summary.total_breakdown',
                                                              {
                                                                  mixing: summary.total_mixing,
                                                                  filling:
                                                                      summary.total_filling,
                                                              },
                                                          )
                                                        : ' '}
                                                </div>
                                            </div>
                                            <card.icon className="size-5 shrink-0 text-muted-foreground" />
                                        </CardContent>
                                    </Card>
                                </a>
                            ))}
                        </section>

                        <ValidationOverview
                            data={validationOverview}
                            section="fillpack"
                        />

                        <section className="grid items-stretch gap-4 lg:grid-cols-2">
                            <Card className="flex h-full flex-col lg:col-span-2">
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        {t('dashboard.charts.trend_title')}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="flex flex-1 items-center">
                                    <TrendChart data={overview.trend} />
                                </CardContent>
                            </Card>

                            <Card className="flex h-full flex-col lg:col-span-2">
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        {t('dashboard.charts.sku_trend_title')}
                                    </CardTitle>
                                    <p className="text-xs text-muted-foreground">
                                        {t(
                                            'dashboard.charts.sku_trend_caption',
                                        )}
                                    </p>
                                </CardHeader>
                                <CardContent className="flex flex-1 items-center">
                                    <SkuTrendChart
                                        data={overview.skuTrend}
                                        emptyMessage={t(
                                            'dashboard.charts.empty_trials',
                                        )}
                                    />
                                </CardContent>
                            </Card>

                            <Card className="flex h-full flex-col">
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        {t('dashboard.charts.status_title')}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="flex flex-1 items-center">
                                    <StatusDistributionChart
                                        data={overview.statusBreakdown}
                                    />
                                </CardContent>
                            </Card>

                            <Card className="flex h-full flex-col">
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        {t(
                                            'dashboard.charts.product_type_title',
                                        )}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="flex flex-1 items-center">
                                    <CategoryBarChart
                                        data={overview.productTypeBreakdown.map(
                                            (row) => ({
                                                label: otherBucket(row.label),
                                                count: row.count,
                                            }),
                                        )}
                                        emptyMessage={t(
                                            'dashboard.charts.empty_trials',
                                        )}
                                    />
                                </CardContent>
                            </Card>

                            <Card className="flex h-full flex-col">
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        {t(
                                            'dashboard.charts.product_type_share_title',
                                        )}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="flex flex-1 items-center">
                                    <ProductTypePieChart
                                        data={overview.productTypePie}
                                        emptyMessage={t(
                                            'dashboard.charts.empty_trials',
                                        )}
                                    />
                                </CardContent>
                            </Card>

                            <Card className="flex h-full flex-col">
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        {t('journey.kpi.title')}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-1">
                                    <p className="text-3xl font-semibold">
                                        {leadTime && leadTime.avg_days !== null
                                            ? t('journey.kpi.value', {
                                                  days: leadTime.avg_days,
                                              })
                                            : t('journey.kpi.none')}
                                    </p>
                                    {leadTime && leadTime.samples > 0 && (
                                        <p className="text-xs text-muted-foreground">
                                            {t('journey.kpi.note', {
                                                samples: leadTime.samples,
                                            })}
                                        </p>
                                    )}
                                    {leadTime && leadTime.defaulted > 0 && (
                                        <p className="text-xs text-muted-foreground">
                                            {t('journey.kpi.excluded', {
                                                count: leadTime.defaulted,
                                            })}
                                        </p>
                                    )}
                                </CardContent>
                            </Card>

                            <Card className="flex h-full flex-col">
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        {t(
                                            'dashboard.charts.department_pending_title',
                                        )}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="flex flex-1 items-center">
                                    <CategoryBarChart
                                        data={overview.departmentPending.map(
                                            (row) => ({
                                                label: row.department,
                                                count: row.count,
                                            }),
                                        )}
                                        emptyMessage={t(
                                            'dashboard.charts.empty_pending_reviews',
                                        )}
                                    />
                                </CardContent>
                            </Card>
                        </section>

                        <FilterBar
                            searchValue={form.q}
                            onSearchChange={(value) =>
                                setForm({ ...form, q: value })
                            }
                            searchPlaceholder={t(
                                'dashboard.filters.search_placeholder',
                            )}
                            onSubmit={submit}
                            onReset={reset}
                            hasActiveFilters={hasActiveFilters}
                            activeChips={activeChips}
                        >
                            <FilterSelect
                                label={t('dashboard.filters.status')}
                                value={form.status}
                                onChange={(value) =>
                                    setForm({ ...form, status: value })
                                }
                                options={TRIAL_STATUSES.map((status) => ({
                                    value: status,
                                    label: trialStatusLabel(t, status),
                                }))}
                            />
                            <FilterSelect
                                label={t('dashboard.filters.product_type')}
                                value={form.product_type}
                                onChange={(value) =>
                                    setForm({ ...form, product_type: value })
                                }
                                options={productTypes}
                            />
                            <FilterSelect
                                label={t('dashboard.filters.trial_type')}
                                value={form.validation_scope}
                                onChange={(value) =>
                                    setForm({
                                        ...form,
                                        validation_scope: value,
                                    })
                                }
                                options={validationScopes}
                                placeholder={t(
                                    'dashboard.filters.trial_type_placeholder',
                                )}
                            />
                            <FilterField
                                label={t('dashboard.filters.date_from')}
                            >
                                <Input
                                    type="date"
                                    value={form.date_from}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            date_from: e.target.value,
                                        })
                                    }
                                />
                            </FilterField>
                            <FilterField label={t('dashboard.filters.date_to')}>
                                <Input
                                    type="date"
                                    value={form.date_to}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            date_to: e.target.value,
                                        })
                                    }
                                />
                            </FilterField>
                        </FilterBar>

                        <TrialsTable
                            trials={trials}
                            url={dashboard().url}
                            query={{ ...filters, ...periodQuery }}
                            emptyMessage={t('dashboard.filters.empty')}
                        />
                    </>
                )}
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
