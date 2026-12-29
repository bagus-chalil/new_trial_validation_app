import { Link, router } from '@inertiajs/react';
import { Check, Lightbulb, Wrench } from 'lucide-react';
import { useState } from 'react';
import ProjectStageController from '@/actions/App/Http/Controllers/ProjectStageController';
import { ProgressBar } from '@/components/projects/progress-bar';
import type { Stage } from '@/components/projects/project-dialogs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import { formatMoney } from '@/lib/project';
import { cn } from '@/lib/utils';
import {
    pdf as improvementPdf,
    show as improvementShow,
} from '@/routes/projects/improvements';
import { show as toolingShow } from '@/routes/projects/toolings';

export type LinkedTooling = {
    id: number;
    doc_code: string;
    npd_no: string;
    status: string;
    product_name: string;
    recommended_machine: string;
    can_view: boolean;
};

export type LinkedImprovement = {
    id: number;
    number: string | null;
    title: string;
    source: string;
    status: string;
    department: string;
    submitted_by_name: string;
    can_view: boolean;
};

export type FinanceSummary = {
    budget: number;
    commitment: {
        amount: number;
        currency: string | null;
        source: 'actual' | 'quotation' | null;
    };
    quotation_count: number;
};

type StageState =
    'completed' | 'on_hold' | 'delayed' | 'on_progress' | 'not_started';

const todayIso = () => new Date().toISOString().slice(0, 10);

/** Same reading of a stage as the old tracker's stEff(). */
export function stageState(stage: Stage): StageState {
    if (stage.status === 'Completed' || stage.progress >= 100) {
        return 'completed';
    }

    if (stage.status === 'On Hold') {
        return 'on_hold';
    }

    if (stage.plan_end && stage.plan_end < todayIso()) {
        return 'delayed';
    }

    if (
        stage.status === 'On Progress' ||
        stage.progress > 0 ||
        stage.actual_start
    ) {
        return 'on_progress';
    }

    return 'not_started';
}

function dayDiff(from: string, to: string): number {
    return Math.round(
        (Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) /
            86_400_000,
    );
}

/** Days between plan end and actual end (or today when overdue); null when on time and not finished. */
export function stageDeviation(stage: Stage): number | null {
    if (!stage.plan_end) {
        return null;
    }

    if (stage.actual_end) {
        return dayDiff(stage.plan_end, stage.actual_end);
    }

    if (stage.plan_end < todayIso() && stageState(stage) !== 'on_hold') {
        return dayDiff(stage.plan_end, todayIso());
    }

    return null;
}

/** Green banner shown when the project was created from a Check Tooling form. */
export function ToolingBanner({
    tooling,
}: {
    readonly tooling: LinkedTooling;
}) {
    const { t } = useTranslation();

    return (
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-emerald-300 bg-emerald-50 p-4 dark:border-emerald-800 dark:bg-emerald-950">
            <div className="min-w-0">
                <div className="flex items-center gap-2 font-semibold text-emerald-900 dark:text-emerald-100">
                    <Wrench className="size-4" />
                    {t('projects.workspace.tooling_banner')}: {tooling.doc_code}
                    {' · '}
                    {tooling.npd_no}
                    <Badge variant="outline">{tooling.status}</Badge>
                </div>
                <p className="mt-1 text-sm text-emerald-900/80 dark:text-emerald-100/80">
                    {t('projects.workspace.tooling_product')}:{' '}
                    {tooling.product_name || '-'} ·{' '}
                    {t('projects.workspace.tooling_machine')}:{' '}
                    {tooling.recommended_machine || '-'}
                </p>
            </div>
            {tooling.can_view && (
                <Button variant="outline" size="sm" asChild>
                    <Link href={toolingShow(tooling.id).url}>
                        {t('projects.workspace.tooling_open')}
                    </Link>
                </Button>
            )}
        </div>
    );
}

export function ImprovementBanner({
    improvement,
}: {
    readonly improvement: LinkedImprovement;
}) {
    const { t } = useTranslation();
    const isSelf = improvement.source === 'self';
    const heading = isSelf
        ? t('projects.workspace.improvement_self')
        : improvement.submitted_by_name
          ? t('projects.workspace.improvement_from', {
                name: improvement.submitted_by_name,
            })
          : t('projects.workspace.improvement_banner');

    return (
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-300 bg-amber-50 p-4 dark:border-amber-800 dark:bg-amber-950">
            <div className="min-w-0">
                <div className="flex items-center gap-2 font-semibold text-amber-900 dark:text-amber-100">
                    <Lightbulb className="size-4" />
                    {heading}
                    {improvement.number ? ` · ${improvement.number}` : ''}
                    {!isSelf && (
                        <Badge variant="outline">{improvement.status}</Badge>
                    )}
                </div>
                <p className="mt-1 text-sm text-amber-900/80 dark:text-amber-100/80">
                    {isSelf
                        ? t('projects.workspace.improvement_self_hint')
                        : [improvement.title, improvement.department]
                              .filter(Boolean)
                              .join(' · ')}
                </p>
            </div>
            {improvement.can_view && (
                <div className="flex gap-2">
                    <Button variant="outline" size="sm" asChild>
                        <Link href={improvementShow(improvement.id).url}>
                            {t('projects.workspace.improvement_open')}
                        </Link>
                    </Button>
                    <Button variant="outline" size="sm" asChild>
                        <a
                            href={improvementPdf(improvement.id).url}
                            target="_blank"
                            rel="noreferrer"
                        >
                            {t('projects.workspace.improvement_print')}
                        </a>
                    </Button>
                </div>
            )}
        </div>
    );
}

function KpiCard({
    label,
    children,
    sub,
}: {
    readonly label: string;
    readonly children: React.ReactNode;
    readonly sub?: React.ReactNode;
}) {
    return (
        <Card>
            <CardContent className="space-y-1">
                <div className="text-xs text-muted-foreground">{label}</div>
                <div className="text-lg leading-tight font-semibold">
                    {children}
                </div>
                {sub && (
                    <div className="text-xs text-muted-foreground">{sub}</div>
                )}
            </CardContent>
        </Card>
    );
}

/** Five summary cards: progress, current stage, schedule, vendor & PO, budget vs commitment. */
export function ProjectKpis({
    progress,
    stages,
    startDate,
    endDate,
    priorityLabel,
    vendor,
    po,
    finance,
}: {
    readonly progress: number;
    readonly stages: Stage[];
    readonly startDate: string | null;
    readonly endDate: string | null;
    readonly priorityLabel: string;
    readonly vendor: string;
    readonly po: string;
    readonly finance: FinanceSummary | null;
}) {
    const { t, formatDateOnly, intlLocale } = useTranslation();
    const done = stages.filter((s) => stageState(s) === 'completed').length;
    const running = stages.filter((s) =>
        ['on_progress', 'delayed', 'on_hold'].includes(stageState(s)),
    );
    const next = stages.find((s) => stageState(s) === 'not_started');
    const current =
        stages.length === 0
            ? t('projects.workspace.kpi_no_stage')
            : done === stages.length
              ? t('projects.workspace.kpi_all_done')
              : (running.length > 0 ? running : next ? [next] : [])
                    .map((s) => s.name)
                    .join(' + ');

    const currency = finance?.commitment.currency ?? 'IDR';
    const commitment = finance?.commitment.amount ?? 0;
    const hasBudget = (finance?.budget ?? 0) > 0;

    return (
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <KpiCard label={t('projects.workspace.kpi_progress')}>
                <span className="text-2xl">{progress}%</span>
                <ProgressBar value={progress} className="mt-1" />
            </KpiCard>
            <KpiCard
                label={t('projects.workspace.kpi_current')}
                sub={
                    stages.length > 0
                        ? t('projects.workspace.kpi_done', {
                              done,
                              total: stages.length,
                          })
                        : undefined
                }
            >
                {current}
            </KpiCard>
            <KpiCard
                label={t('projects.workspace.kpi_schedule')}
                sub={priorityLabel}
            >
                {formatDateOnly(startDate)} → {formatDateOnly(endDate)}
            </KpiCard>
            <KpiCard label={t('projects.workspace.kpi_vendor_po')} sub={po}>
                {vendor || '-'}
            </KpiCard>
            {finance && (
                <KpiCard
                    label={t('projects.workspace.kpi_budget')}
                    sub={
                        hasBudget
                            ? `${t('projects.workspace.budget')}: ${formatMoney(finance.budget, currency, intlLocale)}`
                            : t('projects.workspace.no_budget')
                    }
                >
                    {commitment > 0 ? (
                        <>
                            {formatMoney(commitment, currency, intlLocale)}
                            <div className="text-xs font-normal text-muted-foreground">
                                {finance.commitment.source === 'actual'
                                    ? t('projects.workspace.commitment_actual')
                                    : t(
                                          'projects.workspace.commitment_quotation',
                                      )}
                            </div>
                        </>
                    ) : (
                        <span className="text-muted-foreground">
                            {t('projects.workspace.no_commitment')}
                        </span>
                    )}
                </KpiCard>
            )}
        </div>
    );
}

/** Horizontal numbered flow of the stages (done = check, running = filled). */
export function StageFlow({ stages }: { readonly stages: Stage[] }) {
    const { t, formatDateOnly } = useTranslation();

    if (stages.length === 0) {
        return null;
    }

    const done = stages.filter((s) => stageState(s) === 'completed').length;

    return (
        <Card>
            <CardContent className="space-y-4">
                <div className="flex items-center justify-between">
                    <h3 className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                        {t('projects.workspace.flow_title')}
                    </h3>
                    <span className="text-xs text-muted-foreground">
                        {t('projects.workspace.flow_done', {
                            done,
                            total: stages.length,
                        })}
                    </span>
                </div>
                <ol className="flex overflow-x-auto pb-2">
                    {stages.map((s, i) => {
                        const state = stageState(s);
                        const caption =
                            state === 'completed'
                                ? t('projects.workspace.flow_done_on', {
                                      date: formatDateOnly(
                                          s.actual_end ?? s.plan_end,
                                      ),
                                  })
                                : state === 'on_progress'
                                  ? t('projects.workspace.flow_running', {
                                        percent: s.progress,
                                    })
                                  : t('projects.workspace.flow_target', {
                                        date: formatDateOnly(s.plan_end),
                                    });

                        return (
                            <li
                                key={s.id}
                                className="relative flex min-w-32 flex-1 flex-col items-center px-1 text-center"
                            >
                                {i > 0 && (
                                    <span
                                        className={cn(
                                            'absolute top-4 right-1/2 h-0.5 w-full',
                                            stageState(stages[i - 1]) ===
                                                'completed'
                                                ? 'bg-brand'
                                                : 'bg-border',
                                        )}
                                        aria-hidden
                                    />
                                )}
                                <span
                                    className={cn(
                                        'relative z-10 flex size-8 items-center justify-center rounded-full border-2 bg-background text-sm font-semibold',
                                        state === 'completed' &&
                                            'border-brand text-brand',
                                        state === 'on_progress' &&
                                            'border-brand bg-brand text-white',
                                        state === 'delayed' &&
                                            'border-red-500 bg-red-500 text-white',
                                        state === 'on_hold' &&
                                            'border-amber-500 bg-amber-500 text-white',
                                        state === 'not_started' &&
                                            'text-muted-foreground',
                                    )}
                                >
                                    {state === 'completed' ? (
                                        <Check className="size-4" />
                                    ) : (
                                        i + 1
                                    )}
                                </span>
                                <span className="mt-2 text-xs leading-tight font-medium">
                                    {s.name}
                                </span>
                                <span className="mt-0.5 text-[11px] text-muted-foreground">
                                    {caption}
                                </span>
                            </li>
                        );
                    })}
                </ol>
            </CardContent>
        </Card>
    );
}

/**
 * Slider + 0% / 50% / Selesai shortcuts + note for one stage, saved straight
 * into the existing stage update. Only used when the viewer may edit.
 */
export function StageQuickProgress({
    projectId,
    stage,
    dragHandle,
}: {
    readonly projectId: number;
    readonly stage: Stage;
    readonly dragHandle?: React.ReactNode;
}) {
    const { t } = useTranslation();
    const [value, setValue] = useState(stage.progress);
    const [note, setNote] = useState(stage.note ?? '');
    const [saving, setSaving] = useState(false);
    const dirty = value !== stage.progress || note !== (stage.note ?? '');

    function save(progress: number) {
        setSaving(true);
        const today = todayIso();
        const status =
            progress >= 100
                ? 'Completed'
                : progress > 0
                  ? 'On Progress'
                  : stage.status === 'Completed'
                    ? 'Not Started'
                    : stage.status;

        router.put(
            ProjectStageController.update.url({
                project: projectId,
                stage: stage.id,
            }),
            {
                name: stage.name,
                stage_type: stage.stage_type,
                pic_name: stage.pic_name,
                plan_start: stage.plan_start,
                plan_end: stage.plan_end,
                actual_start:
                    stage.actual_start ?? (progress > 0 ? today : null),
                actual_end:
                    progress >= 100 ? (stage.actual_end ?? today) : null,
                progress,
                is_parallel: stage.is_parallel,
                status,
                note,
            },
            {
                preserveScroll: true,
                onFinish: () => setSaving(false),
            },
        );
    }

    return (
        <div className="mt-2 space-y-2 rounded-md bg-muted/40 p-2">
            <div className="flex flex-wrap items-center gap-2">
                <span className="text-xs text-muted-foreground">
                    {t('projects.workspace.quick_progress')}
                </span>
                <input
                    type="range"
                    min={0}
                    max={100}
                    step={5}
                    value={value}
                    onChange={(e) => setValue(Number(e.target.value))}
                    className="h-2 min-w-32 flex-1 accent-[var(--brand)]"
                    aria-label={t('projects.workspace.quick_progress')}
                />
                <span className="w-10 text-right text-sm font-medium tabular-nums">
                    {value}%
                </span>
                {[0, 50].map((v) => (
                    <Button
                        key={v}
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={saving}
                        onClick={() => {
                            setValue(v);
                            save(v);
                        }}
                    >
                        {v}%
                    </Button>
                ))}
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={saving}
                    onClick={() => {
                        setValue(100);
                        save(100);
                    }}
                >
                    <Check />
                    {t('projects.workspace.quick_finish')}
                </Button>
            </div>
            <div className="flex flex-wrap gap-2">
                <input
                    value={note}
                    onChange={(e) => setNote(e.target.value)}
                    placeholder={t('projects.workspace.quick_note_placeholder')}
                    aria-label={t('projects.workspace.quick_note')}
                    maxLength={2000}
                    className="h-8 min-w-48 flex-1 rounded-md border border-input bg-background px-2 text-sm"
                />
                {dragHandle && <div className="ml-auto">{dragHandle}</div>}
                {dirty && (
                    <Button
                        type="button"
                        size="sm"
                        disabled={saving}
                        onClick={() => save(value)}
                    >
                        {t('projects.workspace.quick_save')}
                    </Button>
                )}
            </div>
        </div>
    );
}

/** Small "on time / N days late" line under a stage's actual dates. */
export function DeviationNote({ stage }: { readonly stage: Stage }) {
    const { t } = useTranslation();
    const deviation = stageDeviation(stage);

    if (deviation === null) {
        return null;
    }

    return (
        <div
            className={cn(
                'mt-1',
                deviation > 0
                    ? 'text-red-600 dark:text-red-400'
                    : 'text-emerald-600 dark:text-emerald-400',
            )}
        >
            {deviation > 0
                ? t('projects.workspace.late_days', { days: deviation })
                : deviation < 0
                  ? t('projects.workspace.early_days', {
                        days: Math.abs(deviation),
                    })
                  : t('projects.workspace.on_time')}
        </div>
    );
}
