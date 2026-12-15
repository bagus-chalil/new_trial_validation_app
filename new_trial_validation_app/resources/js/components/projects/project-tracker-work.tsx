import { Link } from '@inertiajs/react';
import { ProgressBar } from '@/components/projects/progress-bar';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import { projectStatusClassName, projectStatusLabel } from '@/lib/project';
import {
    toolingActionLabel,
    toolingStatusClassName,
    toolingStatusLabel,
} from '@/lib/tooling';

export type ProjectWorkRow = {
    key: string;
    kind: 'project' | 'tooling' | 'improvement';
    code: string;
    name: string;
    sub: string;
    category: string;
    status: string;
    progress: number | null;
    stage: string | null;
    stage_sub: string | null;
    priority: string | null;
    overdue: boolean;
    approval: boolean;
    url: string;
};

export type ProjectWork = {
    rows: ProjectWorkRow[];
};

function Kpi({
    value,
    title,
    sub,
    tone,
}: {
    value: number;
    title: string;
    sub: string;
    tone: string;
}) {
    return (
        <div className={`rounded-lg border border-l-4 bg-card p-4 ${tone}`}>
            <div className="text-3xl font-semibold">{value}</div>
            <div className="text-sm font-medium">{title}</div>
            <div className="text-xs text-muted-foreground">{sub}</div>
        </div>
    );
}

/** The old Project Tracking "My Work" layout: KPI cards and one table. */
export function ProjectTrackerWork({
    work,
    mode,
}: {
    work: ProjectWork;
    mode: 'work' | 'approval';
}) {
    const { t } = useTranslation();
    const rows = work.rows.filter((r) => r.approval === (mode === 'approval'));
    const projects = rows.filter((r) => r.kind === 'project');
    const kpi = {
        total: rows.length,
        projects: projects.length,
        form_tasks: rows.length - projects.length,
        tooling: rows.filter((r) => r.kind === 'tooling').length,
        in_progress: projects.filter((r) => r.status === 'On Progress').length,
        overdue: projects.filter((r) => r.overdue).length,
    };

    return (
        <div className="space-y-4">
            {mode === 'work' && (
                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <Kpi
                        value={kpi.total}
                        title={t('inbox.tracker.total')}
                        sub={t('inbox.tracker.total_sub', {
                            projects: kpi.projects,
                            forms: kpi.form_tasks,
                        })}
                        tone="border-l-red-500"
                    />
                    <Kpi
                        value={kpi.tooling}
                        title={t('inbox.tracker.tooling')}
                        sub={t('inbox.tracker.tooling_sub', {
                            count: kpi.tooling,
                        })}
                        tone="border-l-amber-500"
                    />
                    <Kpi
                        value={kpi.in_progress}
                        title={t('inbox.tracker.progress')}
                        sub={t('inbox.tracker.progress_sub')}
                        tone="border-l-sky-500"
                    />
                    <Kpi
                        value={kpi.overdue}
                        title={t('inbox.tracker.overdue')}
                        sub={t('inbox.tracker.overdue_sub')}
                        tone="border-l-red-500"
                    />
                </div>
            )}

            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        {t('inbox.tracker.assigned')}
                        <Badge variant="secondary">{rows.length}</Badge>
                    </CardTitle>
                    <p className="text-sm text-muted-foreground">
                        {t('inbox.tracker.assigned_sub')}
                    </p>
                </CardHeader>
                <CardContent className="p-0">
                    {rows.length === 0 ? (
                        <p className="px-4 pb-6 text-sm text-muted-foreground">
                            {t('inbox.tracker.empty')}
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-y bg-muted/40 text-left text-xs text-muted-foreground">
                                        <th className="px-4 py-2 font-medium">
                                            {t('inbox.tracker.code')}
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            {t('inbox.tracker.project')}
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            {t('inbox.tracker.category')}
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            {t('inbox.tracker.status')}
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            {t('inbox.tracker.progress_col')}
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            {t('inbox.tracker.stage')}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.map((r) => (
                                        <tr
                                            key={r.key}
                                            className="border-b last:border-b-0 hover:bg-muted/30"
                                        >
                                            <td className="px-4 py-3 align-top">
                                                {r.kind === 'tooling' && (
                                                    <Badge className="mb-1 bg-emerald-700 text-[10px] uppercase">
                                                        Check Tooling
                                                    </Badge>
                                                )}
                                                <div className="text-xs font-medium whitespace-nowrap">
                                                    {r.code}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 align-top">
                                                <Link
                                                    href={r.url}
                                                    className="font-semibold text-brand hover:underline"
                                                >
                                                    {r.name}
                                                </Link>
                                                {r.priority === 'Critical' && (
                                                    <Badge
                                                        variant="outline"
                                                        className="ml-2 border-red-400 text-[10px] text-red-600"
                                                    >
                                                        KRITIKAL
                                                    </Badge>
                                                )}
                                                {r.sub && (
                                                    <div className="text-xs text-muted-foreground">
                                                        {r.sub}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 align-top">
                                                <Badge variant="secondary">
                                                    {r.category}
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-3 align-top">
                                                <Badge
                                                    variant="outline"
                                                    className={
                                                        r.kind === 'tooling'
                                                            ? toolingStatusClassName(
                                                                  r.status,
                                                              )
                                                            : projectStatusClassName(
                                                                  r.status,
                                                              )
                                                    }
                                                >
                                                    {r.kind === 'tooling'
                                                        ? toolingStatusLabel(
                                                              t,
                                                              r.status,
                                                          )
                                                        : r.kind === 'project'
                                                          ? projectStatusLabel(
                                                                t,
                                                                r.status,
                                                            )
                                                          : r.status}
                                                </Badge>
                                            </td>
                                            <td className="min-w-36 px-4 py-3 align-top">
                                                {r.progress !== null && (
                                                    <ProgressBar
                                                        value={r.progress}
                                                    />
                                                )}
                                            </td>
                                            <td className="px-4 py-3 align-top">
                                                <div className="font-medium">
                                                    {r.kind === 'tooling' &&
                                                    r.stage
                                                        ? toolingActionLabel(
                                                              t,
                                                              r.stage,
                                                          )
                                                        : (r.stage ?? '-')}
                                                </div>
                                                {r.stage_sub && (
                                                    <div className="text-xs text-muted-foreground">
                                                        {r.stage_sub}
                                                    </div>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </CardContent>
            </Card>
        </div>
    );
}
