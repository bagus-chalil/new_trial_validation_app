import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, Download, Plus } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import ProjectExportController from '@/actions/App/Http/Controllers/ProjectExportController';
import { FilterBar, FilterSelect } from '@/components/filter-bar';
import Heading from '@/components/heading';
import { PaginationFooter } from '@/components/pagination-footer';
import {
    CategoryBadge,
    CategoryColorsButton,
} from '@/components/projects/category-colors';
import type { CategoryColors } from '@/components/projects/category-colors';
import { ProgressBar } from '@/components/projects/progress-bar';
import { SectionTabs } from '@/components/projects/section-tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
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
    projectPriorityLabel,
    projectStatusClassName,
    projectStatusLabel,
} from '@/lib/project';
import { create, index as projectsIndex, show } from '@/routes/projects';
import type { Paginated } from '@/types';

type ProjectSummary = {
    id: number;
    code: string;
    name: string;
    category: string;
    status: string;
    effective_status: string;
    priority: string;
    pic_name: string;
    start_date: string | null;
    end_date: string | null;
    progress: number;
    is_overdue: boolean;
};

type AttentionItem = ProjectSummary & {
    reasons: string[];
    late_stages: number;
};

type Filters = {
    q: string;
    status: string;
    category: string;
    priority: string;
    pic: string;
};

type PageProps = {
    projects: Paginated<ProjectSummary>;
    filters: Filters;
    sort: { by: string; dir: 'asc' | 'desc' };
    kpi: {
        total: number;
        on_progress: number;
        completed: number;
        delayed: number;
        on_hold: number;
        not_started: number;
        avg_progress: number;
    };
    codes: { last: string; unused: number } | null;
    activeProjects: ProjectSummary[];
    attention: AttentionItem[];
    options: {
        statuses: string[];
        priorities: string[];
        categories: string[];
        pics: string[];
    };
    categoryColors: CategoryColors;
    can: { create: boolean; manageCategoryColors: boolean };
};

function KpiCard({
    label,
    value,
    sub,
    tone,
}: {
    readonly label: string;
    readonly value: string | number;
    readonly sub?: string;
    readonly tone?: 'danger';
}) {
    return (
        <Card>
            <CardContent className="space-y-1">
                <p className="text-sm text-muted-foreground">{label}</p>
                <p
                    className={`text-2xl font-semibold tabular-nums ${tone === 'danger' && Number(value) > 0 ? 'text-red-600 dark:text-red-400' : ''}`}
                >
                    {value}
                </p>
                {sub && <p className="text-xs text-muted-foreground">{sub}</p>}
            </CardContent>
        </Card>
    );
}

function SortHead({
    column,
    label,
    className,
    sort,
    onSort,
}: {
    readonly column: string;
    readonly label: string;
    readonly className?: string;
    readonly sort: { by: string; dir: 'asc' | 'desc' };
    readonly onSort: (column: string) => void;
}) {
    const active = sort.by === column;
    let ariaSort: 'ascending' | 'descending' | 'none' = 'none';

    if (active) {
        ariaSort = sort.dir === 'asc' ? 'ascending' : 'descending';
    }

    return (
        <TableHead className={className} aria-sort={ariaSort}>
            <button
                type="button"
                className="inline-flex items-center gap-1 hover:text-foreground"
                onClick={() => onSort(column)}
            >
                {label}
                <span aria-hidden className="text-xs">
                    {active ? (sort.dir === 'asc' ? '▲' : '▼') : ''}
                </span>
            </button>
        </TableHead>
    );
}

export default function ProjectsIndex({
    projects,
    filters,
    sort,
    kpi,
    codes,
    activeProjects,
    attention,
    options,
    categoryColors,
    can,
}: PageProps) {
    const { t, formatDateOnly } = useTranslation();
    const [form, setForm] = useState<Filters>(filters);
    const url = projectsIndex().url;
    // Kept when a filter, the search or the page changes.
    const sortQuery: Record<string, string> = sort.by
        ? { sort: sort.by, dir: sort.dir }
        : {};

    function submit(e: FormEvent) {
        e.preventDefault();
        router.get(
            url,
            { ...form, ...sortQuery },
            { preserveState: true, replace: true },
        );
    }

    function sortBy(column: string) {
        // The first click on Code shows the newest project on top.
        const first = column === 'code' ? 'desc' : 'asc';
        const second = first === 'asc' ? 'desc' : 'asc';
        const dir = sort.by === column && sort.dir === first ? second : first;
        router.get(
            url,
            { ...form, sort: column, dir },
            { preserveState: true, replace: true },
        );
    }

    function reset() {
        setForm({ q: '', status: '', category: '', priority: '', pic: '' });
        router.get(url);
    }

    function setField(patch: Partial<Filters>) {
        const next = { ...form, ...patch };
        setForm(next);

        // Dropdowns apply immediately; the search box waits for Enter/submit.
        if (!('q' in patch)) {
            router.get(
                url,
                { ...next, ...sortQuery },
                { preserveState: true, replace: true },
            );
        }
    }

    const chips = (
        [
            ['status', t('projects.fields.status')],
            ['category', t('projects.fields.category')],
            ['priority', t('projects.fields.priority')],
            ['pic', t('projects.fields.pic')],
        ] as const
    )
        .filter(([key]) => filters[key] !== '')
        .map(([key, label]) => ({
            key,
            label: `${label}: ${
                key === 'status'
                    ? projectStatusLabel(t, filters[key])
                    : key === 'priority'
                      ? projectPriorityLabel(t, filters[key])
                      : filters[key]
            }`,
            onClear: () =>
                router.get(
                    url,
                    { ...filters, ...sortQuery, [key]: '' },
                    { preserveState: true, replace: true },
                ),
        }));

    return (
        <>
            <Head title={t('projects.head_title')} />

            <div className="space-y-6 p-4">
                <SectionTabs section="portfolio" active="list" />
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        className="space-y-0.5"
                        title={t('projects.title')}
                        description={t('projects.description')}
                    />
                    <div className="flex flex-wrap items-center gap-2">
                        <Button variant="outline" asChild>
                            <a href={ProjectExportController.projects().url}>
                                <Download />
                                {t('projects.export.projects')}
                            </a>
                        </Button>
                        <Button variant="outline" asChild>
                            <a href={ProjectExportController.stages().url}>
                                <Download />
                                {t('projects.export.stages')}
                            </a>
                        </Button>
                        {can.manageCategoryColors && (
                            <CategoryColorsButton colors={categoryColors} />
                        )}
                        {can.create && (
                            <Button asChild>
                                <Link href={create().url}>
                                    <Plus />
                                    {t('projects.new')}
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7">
                    <KpiCard
                        label={t('projects.dashboard.kpi.total')}
                        value={kpi.total}
                        sub={
                            codes
                                ? t('projects.kpi.codes_hint', {
                                      code: codes.last,
                                      count: codes.unused,
                                  })
                                : undefined
                        }
                    />
                    {(
                        [
                            'on_progress',
                            'completed',
                            'delayed',
                            'on_hold',
                            'not_started',
                        ] as const
                    ).map((key) => (
                        <KpiCard
                            key={key}
                            label={t(`projects.dashboard.kpi.${key}`)}
                            value={kpi[key]}
                            sub={
                                key === 'delayed'
                                    ? t('projects.kpi.delayed_hint')
                                    : undefined
                            }
                            tone={key === 'delayed' ? 'danger' : undefined}
                        />
                    ))}
                    <KpiCard
                        label={t('projects.dashboard.kpi.avg_progress')}
                        value={`${kpi.avg_progress}%`}
                        sub={t('projects.kpi.avg_hint')}
                    />
                </div>

                <div className="grid gap-4 lg:grid-cols-2">
                    <Card className="border-amber-300/60 dark:border-amber-500/30">
                        <CardHeader>
                            <h3 className="flex items-center gap-2 font-semibold">
                                <AlertTriangle className="size-4 text-amber-600" />
                                {t('projects.attention.title')}
                            </h3>
                            <p className="text-sm text-muted-foreground">
                                {t('projects.attention.description')}
                            </p>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {attention.length === 0 && (
                                <p className="text-sm text-muted-foreground">
                                    {t('projects.attention.empty')}
                                </p>
                            )}
                            {attention.map((p) => (
                                <div
                                    key={p.id}
                                    className="flex items-start justify-between gap-3 border-b pb-3 last:border-0 last:pb-0"
                                >
                                    <div className="min-w-0 space-y-1">
                                        <Link
                                            href={show(p.id).url}
                                            className="font-medium underline-offset-2 hover:underline"
                                        >
                                            {p.name}
                                        </Link>
                                        <div className="flex flex-wrap gap-1">
                                            {p.reasons.map((reason) => (
                                                <Badge
                                                    key={reason}
                                                    variant="outline"
                                                    className="border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200"
                                                >
                                                    {t(
                                                        `projects.attention.reasons.${reason}`,
                                                        {
                                                            count: p.late_stages,
                                                        },
                                                    )}
                                                </Badge>
                                            ))}
                                        </div>
                                    </div>
                                    <div className="shrink-0 text-right text-xs text-muted-foreground">
                                        <div>{p.pic_name || '-'}</div>
                                        <div>{formatDateOnly(p.end_date)}</div>
                                    </div>
                                </div>
                            ))}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <h3 className="font-semibold">
                                {t('projects.active.title')}
                            </h3>
                            <p className="text-sm text-muted-foreground">
                                {t('projects.active.description')}
                            </p>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {activeProjects.length === 0 && (
                                <p className="text-sm text-muted-foreground">
                                    {t('projects.active.empty')}
                                </p>
                            )}
                            {activeProjects.map((p) => (
                                <div key={p.id} className="space-y-1">
                                    <div className="flex items-center justify-between gap-3">
                                        <Link
                                            href={show(p.id).url}
                                            className="truncate font-medium underline-offset-2 hover:underline"
                                        >
                                            {p.name}
                                        </Link>
                                        <span className="shrink-0 text-xs text-muted-foreground">
                                            {p.pic_name || '-'}
                                        </span>
                                    </div>
                                    <ProgressBar value={p.progress} />
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                </div>

                <FilterBar
                    searchValue={form.q}
                    onSearchChange={(value) => setField({ q: value })}
                    searchPlaceholder={t('projects.filter.search_placeholder')}
                    onSubmit={submit}
                    onReset={reset}
                    hasActiveFilters={Object.values(filters).some(Boolean)}
                    activeChips={chips}
                >
                    <FilterSelect
                        label={t('projects.fields.status')}
                        value={form.status}
                        onChange={(status) => setField({ status })}
                        options={options.statuses.map((value) => ({
                            value,
                            label: projectStatusLabel(t, value),
                        }))}
                    />
                    <FilterSelect
                        label={t('projects.fields.category')}
                        value={form.category}
                        onChange={(category) => setField({ category })}
                        options={options.categories}
                    />
                    <FilterSelect
                        label={t('projects.fields.priority')}
                        value={form.priority}
                        onChange={(priority) => setField({ priority })}
                        options={options.priorities.map((value) => ({
                            value,
                            label: projectPriorityLabel(t, value),
                        }))}
                    />
                    <FilterSelect
                        label={t('projects.fields.pic')}
                        value={form.pic}
                        onChange={(pic) => setField({ pic })}
                        options={options.pics}
                    />
                </FilterBar>

                <Card>
                    <CardContent className="space-y-4">
                        <h3 className="font-semibold">
                            {t('projects.table.title')}
                        </h3>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <SortHead
                                        sort={sort}
                                        onSort={sortBy}
                                        column="code"
                                        label={t('projects.fields.code')}
                                    />
                                    <SortHead
                                        sort={sort}
                                        onSort={sortBy}
                                        column="name"
                                        label={t('projects.table.project')}
                                    />
                                    <SortHead
                                        sort={sort}
                                        onSort={sortBy}
                                        column="category"
                                        label={t('projects.fields.category')}
                                    />
                                    <SortHead
                                        sort={sort}
                                        onSort={sortBy}
                                        column="pic_name"
                                        label={t('projects.fields.pic')}
                                    />
                                    <SortHead
                                        sort={sort}
                                        onSort={sortBy}
                                        column="status"
                                        label={t('projects.fields.status')}
                                    />
                                    <SortHead
                                        sort={sort}
                                        onSort={sortBy}
                                        column="priority"
                                        label={t('projects.fields.priority')}
                                    />
                                    <SortHead
                                        sort={sort}
                                        onSort={sortBy}
                                        column="end_date"
                                        label={t('projects.fields.end_date')}
                                    />
                                    <SortHead
                                        sort={sort}
                                        onSort={sortBy}
                                        column="progress"
                                        className="w-44"
                                        label={t('projects.fields.progress')}
                                    />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {projects.data.map((p) => (
                                    <TableRow key={p.id}>
                                        <TableCell className="whitespace-nowrap tabular-nums">
                                            {p.code || '-'}
                                        </TableCell>
                                        <TableCell className="min-w-56 whitespace-normal">
                                            <Link
                                                href={show(p.id).url}
                                                className="font-medium underline-offset-2 hover:underline"
                                            >
                                                {p.name}
                                            </Link>
                                        </TableCell>
                                        <TableCell>
                                            <CategoryBadge
                                                category={p.category}
                                                colors={categoryColors}
                                            />
                                        </TableCell>
                                        <TableCell>
                                            {p.pic_name || '-'}
                                        </TableCell>
                                        <TableCell>
                                            <Badge
                                                variant="outline"
                                                className={projectStatusClassName(
                                                    p.effective_status,
                                                )}
                                            >
                                                {projectStatusLabel(
                                                    t,
                                                    p.effective_status,
                                                )}
                                            </Badge>
                                        </TableCell>
                                        <TableCell>
                                            {projectPriorityLabel(
                                                t,
                                                p.priority,
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            {formatDateOnly(p.end_date)}
                                            {p.is_overdue && (
                                                <div className="text-xs text-red-600 dark:text-red-400">
                                                    {t(
                                                        'projects.table.overdue',
                                                    )}
                                                </div>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            <ProgressBar value={p.progress} />
                                        </TableCell>
                                    </TableRow>
                                ))}
                                {projects.data.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={8}
                                            className="p-4 text-center text-muted-foreground"
                                        >
                                            {t('projects.table.empty')}
                                        </TableCell>
                                    </TableRow>
                                )}
                            </TableBody>
                        </Table>

                        <PaginationFooter
                            url={url}
                            query={{ ...filters, ...sortQuery }}
                            currentPage={projects.current_page}
                            lastPage={projects.last_page}
                            total={projects.total}
                            itemLabel={t('projects.table.item_label')}
                        />
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
