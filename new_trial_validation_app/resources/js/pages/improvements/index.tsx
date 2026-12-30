import { Head, Link, router } from '@inertiajs/react';
import { Download, Plus } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import ProjectExportController from '@/actions/App/Http/Controllers/ProjectExportController';
import { FilterBar, FilterSelect } from '@/components/filter-bar';
import Heading from '@/components/heading';
import { ImprovementDialog } from '@/components/improvements/improvement-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import {
    improvementDecisionLabel,
    improvementSourceClassName,
    improvementSourceLabel,
    improvementStatusClassName,
    improvementStatusLabel,
} from '@/lib/project';
import { index as projectsIndex } from '@/routes/projects';
import {
    index as improvementsIndex,
    show,
} from '@/routes/projects/improvements';

type Item = {
    id: number;
    title: string;
    department: string;
    type: string;
    source: string;
    status: string;
    decision: string;
    submitted_by_name: string;
    submitted_at: string | null;
    number?: string | null;
    project_id: number | null;
};

type PageProps = {
    items: Item[];
    statuses: string[];
    sources: string[];
    filters: { q: string; source: string; status: string; via: string };
    defaults: { department: string };
    options: { departments: string[]; types: string[] };
    can: { create: boolean; create_project: boolean };
    openCreate?: boolean;
    prefill?: {
        title: string;
        issue: string;
        background: string;
        trial_id: number;
        trial_code: string;
    } | null;
    /** Answers collected by the chatbot, waiting for their photos. */
    draft?: {
        title: string;
        issue: string;
        background: string;
        purpose?: string;
        department?: string;
        type?: string;
    } | null;
    uploadLimitMb: number;
};

export default function ImprovementBoard({
    items,
    statuses,
    sources,
    filters,
    defaults,
    options,
    can,
    prefill = null,
    openCreate = false,
    draft = null,
    uploadLimitMb,
}: PageProps) {
    const { t } = useTranslation();
    const [q, setQ] = useState(filters.q);
    const [source, setSource] = useState(filters.source);
    const [status, setStatus] = useState(filters.status);
    const [via, setVia] = useState(filters.via);
    const [open, setOpen] = useState(
        (prefill !== null || openCreate) && can.create,
    );
    const url = improvementsIndex().url;

    function submit(e: FormEvent) {
        e.preventDefault();
        router.get(
            url,
            {
                q,
                source: source || undefined,
                status: status || undefined,
                via: via || undefined,
            },
            { preserveState: true, replace: true },
        );
    }

    function reset() {
        setQ('');
        setSource('');
        setStatus('');
        setVia('');
        router.get(url);
    }

    return (
        <>
            <Head title={t('improvements.head_title')} />

            <div className="space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title={t('improvements.title')}
                        description={t('improvements.description')}
                    />
                    <div className="flex flex-wrap items-center gap-2">
                        <Button variant="outline" asChild>
                            <a
                                href={
                                    ProjectExportController.improvements().url
                                }
                            >
                                <Download />
                                {t('projects.export.improvements')}
                            </a>
                        </Button>
                        {can.create && (
                            <Button onClick={() => setOpen(true)}>
                                <Plus />
                                {t('improvements.new')}
                            </Button>
                        )}
                    </div>
                </div>

                {can.create_project && (
                    <p className="text-sm text-muted-foreground">
                        {t('improvements.self_hint')}{' '}
                        <Link
                            href={
                                projectsIndex({
                                    query: { category: 'Improvement' },
                                }).url
                            }
                            className="font-medium text-foreground underline underline-offset-4"
                        >
                            {t('improvements.self_link')}
                        </Link>
                    </p>
                )}

                <FilterBar
                    searchValue={q}
                    onSearchChange={setQ}
                    searchPlaceholder={t('improvements.search_placeholder')}
                    onSubmit={submit}
                    onReset={reset}
                    hasActiveFilters={
                        filters.q !== '' ||
                        filters.source !== '' ||
                        filters.status !== '' ||
                        filters.via !== ''
                    }
                >
                    <FilterSelect
                        label={t('improvements.source.label')}
                        value={source}
                        onChange={setSource}
                        placeholder={t('improvements.source.all')}
                        options={sources.map((s) => ({
                            value: s,
                            label: improvementSourceLabel(t, s),
                        }))}
                    />
                    <FilterSelect
                        label={t('improvements.filter.status')}
                        value={status}
                        onChange={setStatus}
                        placeholder={t('improvements.filter.all_status')}
                        options={statuses.map((s) => ({
                            value: s,
                            label: improvementStatusLabel(t, s),
                        }))}
                    />
                    <FilterSelect
                        label={t('improvements.filter.via')}
                        value={via}
                        onChange={setVia}
                        placeholder={t('improvements.filter.all_via')}
                        options={[
                            {
                                value: 'project',
                                label: t('improvements.filter.via_project'),
                            },
                            {
                                value: 'non_project',
                                label: t('improvements.filter.via_non_project'),
                            },
                        ]}
                    />
                </FilterBar>

                {items.length === 0 ? (
                    <Card>
                        <CardContent className="py-10 text-center text-sm text-muted-foreground">
                            {t('improvements.empty')}
                        </CardContent>
                    </Card>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-5">
                        {statuses
                            .filter(
                                (st) =>
                                    filters.status === '' ||
                                    st === filters.status,
                            )
                            .map((status) => {
                                const column = items.filter(
                                    (i) => i.status === status,
                                );

                                return (
                                    <Card key={status} className="gap-3">
                                        <CardHeader className="flex-row items-center justify-between space-y-0">
                                            <CardTitle className="text-sm">
                                                {improvementStatusLabel(
                                                    t,
                                                    status,
                                                )}
                                            </CardTitle>
                                            <Badge variant="outline">
                                                {column.length}
                                            </Badge>
                                        </CardHeader>
                                        <CardContent className="space-y-2">
                                            {column.length === 0 && (
                                                <p className="text-xs text-muted-foreground">
                                                    {t(
                                                        'improvements.column_empty',
                                                    )}
                                                </p>
                                            )}
                                            {column.map((item) => (
                                                <Link
                                                    key={item.id}
                                                    href={show(item.id).url}
                                                    className="block space-y-1.5 rounded-md border p-3 text-sm transition-colors hover:bg-muted/50"
                                                >
                                                    <div className="font-medium">
                                                        {item.number && (
                                                            <span className="mr-2 text-xs text-muted-foreground">
                                                                {item.number}
                                                            </span>
                                                        )}
                                                        {item.title}
                                                    </div>
                                                    <div className="text-xs text-muted-foreground">
                                                        {item.submitted_by_name}
                                                        {item.department &&
                                                            ` · ${item.department}`}
                                                    </div>
                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                        <Badge
                                                            variant="outline"
                                                            className={improvementStatusClassName(
                                                                item.status,
                                                            )}
                                                        >
                                                            {improvementDecisionLabel(
                                                                t,
                                                                item.decision,
                                                            )}
                                                        </Badge>
                                                        <Badge
                                                            variant="outline"
                                                            className={improvementSourceClassName(
                                                                item.source,
                                                            )}
                                                        >
                                                            {improvementSourceLabel(
                                                                t,
                                                                item.source,
                                                            )}
                                                        </Badge>
                                                        {item.submitted_at && (
                                                            <span className="text-xs text-muted-foreground">
                                                                {
                                                                    item.submitted_at
                                                                }
                                                            </span>
                                                        )}
                                                    </div>
                                                </Link>
                                            ))}
                                        </CardContent>
                                    </Card>
                                );
                            })}
                    </div>
                )}
            </div>

            {open && (
                <ImprovementDialog
                    open={open}
                    onOpenChange={setOpen}
                    item={null}
                    defaultDepartment={defaults.department}
                    options={options}
                    prefill={prefill ?? draft}
                    uploadLimitMb={uploadLimitMb}
                />
            )}
        </>
    );
}
