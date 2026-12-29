import {
    closestCenter,
    DndContext,
    KeyboardSensor,
    PointerSensor,
    useSensor,
    useSensors,
} from '@dnd-kit/core';
import type { DragEndEvent, Modifier } from '@dnd-kit/core';
import {
    arrayMove,
    SortableContext,
    sortableKeyboardCoordinates,
    verticalListSortingStrategy,
} from '@dnd-kit/sortable';
import { Head, Link, router } from '@inertiajs/react';
import {
    FlaskConical,
    FolderOpen,
    Link2,
    Pencil,
    Plus,
    Upload,
} from 'lucide-react';
import { useState } from 'react';
import ProjectController from '@/actions/App/Http/Controllers/ProjectController';
import ProjectFileController from '@/actions/App/Http/Controllers/ProjectFileController';
import ProjectMilestoneController from '@/actions/App/Http/Controllers/ProjectMilestoneController';
import ProjectQuotationController from '@/actions/App/Http/Controllers/ProjectQuotationController';
import ProjectStageController from '@/actions/App/Http/Controllers/ProjectStageController';
import ProjectStageLinkController from '@/actions/App/Http/Controllers/ProjectStageLinkController';
import ProjectStageTrialController from '@/actions/App/Http/Controllers/ProjectStageTrialController';
import TrialController from '@/actions/App/Http/Controllers/TrialController';
import TrialReportController from '@/actions/App/Http/Controllers/TrialReportController';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { CategoryBadge } from '@/components/projects/category-colors';
import type { CategoryColors } from '@/components/projects/category-colors';
import { ProgressBar } from '@/components/projects/progress-bar';
import {
    FileDescriptionDialog,
    FileUploadDialog,
    StageLinkDialog,
    MilestoneDialog,
    QuotationDialog,
    StageDialog,
    StageTrialLinkDialog,
} from '@/components/projects/project-dialogs';
import type {
    Milestone,
    StageLink,
    ProjectFileItem,
    Quotation,
    Stage,
} from '@/components/projects/project-dialogs';
import { ProjectFileThumb } from '@/components/projects/project-file-thumb';
import {
    DeviationNote,
    ProjectKpis,
    StageFlow,
    StageQuickProgress,
    ImprovementBanner,
    ToolingBanner,
} from '@/components/projects/project-overview-blocks';
import type {
    FinanceSummary,
    LinkedImprovement,
    LinkedTooling,
} from '@/components/projects/project-overview-blocks';
import { SortableStageRow } from '@/components/projects/sortable-stage-row';
import { StageDocsDialog } from '@/components/projects/stage-docs-dialog';
import {
    ApplyTemplateDialog,
    ManageTemplatesDialog,
    RescheduleDialog,
    SaveAsTemplateDialog,
} from '@/components/projects/stage-template-dialogs';
import type { StageTemplate } from '@/components/projects/stage-template-dialogs';
import { Alert, AlertDescription } from '@/components/ui/alert';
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
    formatBytes,
    formatMoney,
    milestoneStatusLabel,
    projectPriorityLabel,
    projectStatusClassName,
    projectStatusLabel,
    quotationStatusClassName,
    quotationStatusLabel,
    stageTypeLabel,
} from '@/lib/project';
import {
    trialStatusBadgeClassName,
    trialStatusLabel,
} from '@/lib/trial-status';
import { edit, index as projectsIndex } from '@/routes/projects';
import {
    create as poCreate,
    index as poIndex,
    show as poShow,
} from '@/routes/projects/purchase-orders';

type Project = {
    id: number;
    code: string;
    name: string;
    category: string;
    status: string;
    priority: string;
    pic_name: string;
    area: string;
    start_date: string | null;
    end_date: string | null;
    progress: number;
    description: string | null;
    vendor: string;
    po: string;
    is_overdue: boolean;
    effective_status: string;
    created_by_name: string;
    updated_by_name: string;
    updated_at: string | null;
    machine_name: string | null;
    product_name: string | null;
    finish_good_code: string | null;
};

type LogItem = {
    id: number;
    user_name: string | null;
    action: string;
    detail: string | null;
    created_at: string | null;
};

type PageProps = {
    project: Project;
    stages: Stage[];
    milestones: Milestone[];
    quotations: Quotation[];
    purchaseOrders: {
        id: number;
        quotation_id: number | null;
        po_no: string;
        po_date: string | null;
        vendor_name: string;
        subject: string;
        currency: string;
        total: number;
    }[];
    files: ProjectFileItem[];
    looseQuotationFiles: ProjectFileItem[];
    stageLinks: StageLink[];
    logs: LogItem[];
    options: {
        projectStatuses: string[];
        stageStatuses: string[];
        stageTypes: string[];
        milestoneStatuses: string[];
        quotationStatuses: string[];
        vendors: string[];
    };
    linkableTrials: { value: string; label: string }[];
    tooling: LinkedTooling | null;
    improvement: LinkedImprovement | null;
    finance: FinanceSummary | null;
    stageTemplates: StageTemplate[];
    categoryColors: CategoryColors;
    can: {
        manageTemplates: boolean;
        finance: boolean;
        update: boolean;
        delete: boolean;
        createTrial: boolean;
        purchaseOrder: boolean;
    };
    uploadLimitMb: number;
    allowedExtensions: string[];
};

function SectionCard({
    title,
    description,
    action,
    children,
}: {
    readonly title: string;
    readonly description?: string;
    readonly action?: React.ReactNode;
    readonly children: React.ReactNode;
}) {
    return (
        <Card>
            <CardHeader className="flex-row flex-wrap items-start justify-between gap-2">
                <div>
                    <h3 className="font-semibold">{title}</h3>
                    {description && (
                        <p className="text-sm text-muted-foreground">
                            {description}
                        </p>
                    )}
                </div>
                {action}
            </CardHeader>
            <CardContent className="space-y-3">{children}</CardContent>
        </Card>
    );
}

function Empty({ text }: { readonly text: string }) {
    return <p className="text-sm text-muted-foreground">{text}</p>;
}

function Info({
    label,
    children,
}: {
    readonly label: string;
    readonly children: React.ReactNode;
}) {
    return (
        <div className="min-w-0">
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="text-sm break-words">{children || '-'}</dd>
        </div>
    );
}

function FileLink({ file }: { readonly file: ProjectFileItem }) {
    const { t } = useTranslation();

    return (
        <ProjectFileThumb
            url={file.url}
            name={file.file_name}
            missing={file.is_missing}
            missingLabel={t('projects.files.missing')}
        />
    );
}

/**
 * Projects module Fase 4: the Trial behind a Validation stage (code, live
 * status, link to its Report Summary) plus create/link/unlink actions.
 */
function StageTrialCell({
    projectId,
    stage,
    canUpdate,
    canCreateTrial,
    onLink,
}: {
    readonly projectId: number;
    readonly stage: Stage;
    readonly canUpdate: boolean;
    readonly canCreateTrial: boolean;
    readonly onLink: () => void;
}) {
    const { t } = useTranslation();
    const trial = stage.trial;

    if (trial) {
        return (
            <div className="mt-2 space-y-1 rounded-md border border-dashed p-2">
                <div className="flex flex-wrap items-center gap-2 text-sm">
                    <FlaskConical className="size-4 text-muted-foreground" />
                    {trial.can_view ? (
                        <Link
                            href={TrialReportController.show(trial.id).url}
                            className="font-medium underline-offset-2 hover:underline"
                        >
                            {trial.trial_code}
                        </Link>
                    ) : (
                        <span className="font-medium">{trial.trial_code}</span>
                    )}
                    <Badge
                        variant="outline"
                        className={trialStatusBadgeClassName(
                            trial.progress_status,
                            trial.final_decision,
                        )}
                    >
                        {trialStatusLabel(t, trial.progress_status)}
                    </Badge>
                    {trial.is_deleted && (
                        <span className="text-xs text-muted-foreground">
                            ({t('projects.trial_link.deleted')})
                        </span>
                    )}
                </div>
                <p className="text-xs text-muted-foreground">
                    {t('projects.trial_link.synced_hint')}
                </p>
                {canUpdate && (
                    <ConfirmDialog
                        trigger={
                            <Button variant="ghost" size="sm">
                                {t('projects.trial_link.unlink')}
                            </Button>
                        }
                        title={t('projects.trial_link.unlink_title')}
                        description={t(
                            'projects.trial_link.unlink_description',
                            { code: trial.trial_code, stage: stage.name },
                        )}
                        confirmLabel={t('projects.trial_link.unlink')}
                        formProps={ProjectStageTrialController.destroy.form({
                            project: projectId,
                            stage: stage.id,
                        })}
                    />
                )}
            </div>
        );
    }

    if (!canUpdate) {
        return null;
    }

    // A finished stage is not reopened by linking a trial; the PIC changes
    // the stage status first (the server enforces the same rule).
    if (stage.status === 'Completed') {
        return (
            <p className="mt-2 text-xs text-muted-foreground">
                {t('projects.trial_link.completed_hint')}
            </p>
        );
    }

    return (
        <div className="mt-2 flex flex-wrap gap-1">
            {canCreateTrial && (
                <Button size="sm" variant="outline" asChild>
                    <Link
                        href={TrialController.create.url({
                            query: { project_stage: stage.id },
                        })}
                    >
                        <FlaskConical />
                        {t('projects.trial_link.create_draft')}
                    </Link>
                </Button>
            )}
            <Button size="sm" variant="outline" onClick={onLink}>
                <Link2 />
                {t('projects.trial_link.link_existing')}
            </Button>
        </div>
    );
}

export default function ProjectShow({
    project,
    stages,
    milestones,
    quotations,
    purchaseOrders,
    files,
    looseQuotationFiles,
    stageLinks,
    logs,
    options,
    linkableTrials,
    tooling,
    improvement,
    finance,
    stageTemplates,
    categoryColors,
    can,
    uploadLimitMb,
    allowedExtensions,
}: PageProps) {
    const { t, formatDateOnly, intlLocale } = useTranslation();
    const [stageDialog, setStageDialog] = useState<{
        open: boolean;
        item: Stage | null;
    }>({ open: false, item: null });
    const [tab, setTab] = useState<
        'stages' | 'quotation' | 'milestone' | 'files' | 'history'
    >('stages');
    const [templateDialog, setTemplateDialog] = useState<
        'load' | 'insert' | 'reschedule' | 'save' | 'manage' | null
    >(null);
    const [linkDialog, setLinkDialog] = useState<{
        open: boolean;
        stage: Stage | null;
    }>({ open: false, stage: null });
    const [milestoneDialog, setMilestoneDialog] = useState<{
        open: boolean;
        item: Milestone | null;
    }>({ open: false, item: null });
    const [quotationDialog, setQuotationDialog] = useState<{
        open: boolean;
        item: Quotation | null;
    }>({ open: false, item: null });
    const [docLinkDialog, setDocLinkDialog] = useState<{
        open: boolean;
        stageId: number | null;
    }>({ open: false, stageId: null });
    const [docsStage, setDocsStage] = useState<{
        open: boolean;
        stage: Stage | null;
    }>({ open: false, stage: null });
    const [descDialog, setDescDialog] = useState<{
        open: boolean;
        item: ProjectFileItem | null;
    }>({ open: false, item: null });
    const [fileDialog, setFileDialog] = useState<{
        open: boolean;
        context: 'project' | 'stage' | 'quotation';
        targetId: number | null;
        key: number;
    }>({ open: false, context: 'project', targetId: null, key: 0 });

    function openUpload(
        context: 'project' | 'stage' | 'quotation',
        targetId: number | null = null,
    ) {
        setFileDialog((prev) => ({
            open: true,
            context,
            targetId,
            key: prev.key + 1,
        }));
    }

    const [stageOrder, setStageOrder] = useState<number[] | null>(null);
    const displayStages = stageOrder
        ? [...stages].sort(
              (a, b) => stageOrder.indexOf(a.id) - stageOrder.indexOf(b.id),
          )
        : stages;
    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 4 } }),
        useSensor(KeyboardSensor, {
            coordinateGetter: sortableKeyboardCoordinates,
        }),
    );
    const lockHorizontal: Modifier = ({ transform }) => ({
        ...transform,
        x: 0,
    });

    function handleStageDragEnd(event: DragEndEvent) {
        const { active, over } = event;

        if (!over || active.id === over.id) {
            return;
        }

        const ids = displayStages.map((s) => s.id);
        const next = arrayMove(
            ids,
            ids.indexOf(Number(active.id)),
            ids.indexOf(Number(over.id)),
        );
        setStageOrder(next);
        router.post(
            ProjectStageController.reorder.url({ project: project.id }),
            { order: next },
            {
                preserveScroll: true,
                onFinish: () => setStageOrder(null),
            },
        );
    }

    const stageFiles = (stageId: number) =>
        files.filter((f) => f.stage_id === stageId);
    const projectFiles = files.filter((f) => f.context !== 'stage');
    const allStageFiles = files.filter((f) => f.context === 'stage');

    return (
        <>
            <Head
                title={`${t('projects.show.head_title')} · ${project.name}`}
            />

            <div className="space-y-6 p-4">
                {tooling && <ToolingBanner tooling={tooling} />}
                {improvement && <ImprovementBanner improvement={improvement} />}

                {/* Overview: read first, act afterwards. */}
                <Card>
                    <CardContent className="space-y-5">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div className="min-w-0 space-y-2">
                                <h2 className="text-xl font-semibold tracking-tight">
                                    {project.name}
                                </h2>
                                <div className="flex flex-wrap items-center gap-2">
                                    {project.code && (
                                        <Badge variant="secondary">
                                            {project.code}
                                        </Badge>
                                    )}
                                    <Badge
                                        variant="outline"
                                        className={projectStatusClassName(
                                            project.effective_status,
                                        )}
                                    >
                                        {projectStatusLabel(
                                            t,
                                            project.effective_status,
                                        )}
                                    </Badge>
                                    <Badge variant="outline">
                                        {projectPriorityLabel(
                                            t,
                                            project.priority,
                                        )}
                                    </Badge>
                                    {project.is_overdue && (
                                        <Badge
                                            variant="outline"
                                            className="border-red-300 bg-red-50 text-red-800 dark:border-red-800 dark:bg-red-950 dark:text-red-200"
                                        >
                                            {t('projects.table.overdue')}
                                        </Badge>
                                    )}
                                </div>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <Button variant="outline" asChild>
                                    <Link href={projectsIndex().url}>
                                        {t('projects.show.back')}
                                    </Link>
                                </Button>
                                {can.update && (
                                    <Button asChild>
                                        <Link href={edit(project.id).url}>
                                            <Pencil />
                                            {t('projects.show.edit')}
                                        </Link>
                                    </Button>
                                )}
                                {can.delete && (
                                    <ConfirmDialog
                                        trigger={
                                            <Button variant="destructive">
                                                {t('projects.show.delete')}
                                            </Button>
                                        }
                                        title={t('projects.show.delete_title')}
                                        description={t(
                                            'projects.show.delete_description',
                                            { name: project.name },
                                        )}
                                        confirmLabel={t('projects.show.delete')}
                                        formProps={ProjectController.destroy.form(
                                            project.id,
                                        )}
                                    />
                                )}
                            </div>
                        </div>

                        <ProgressBar value={project.progress} />

                        <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            <Info label={t('projects.fields.pic')}>
                                {project.pic_name}
                            </Info>
                            <Info label={t('projects.fields.category')}>
                                <CategoryBadge
                                    category={project.category}
                                    colors={categoryColors}
                                />
                            </Info>
                            <Info label={t('projects.fields.area')}>
                                {project.area}
                            </Info>
                            <Info label={t('projects.fields.period')}>
                                {formatDateOnly(project.start_date)} –{' '}
                                {formatDateOnly(project.end_date)}
                            </Info>
                            <Info label={t('projects.fields.vendor')}>
                                {project.vendor}
                            </Info>
                            <Info label={t('projects.fields.po')}>
                                {project.po}
                            </Info>
                            <Info label={t('projects.fields.machine')}>
                                {project.machine_name}
                            </Info>
                            <Info label={t('projects.fields.product')}>
                                {project.product_name}
                                {project.finish_good_code
                                    ? ` · ${project.finish_good_code}`
                                    : ''}
                            </Info>
                            <Info label={t('projects.show.created_by')}>
                                {project.created_by_name}
                            </Info>
                            <Info label={t('projects.show.updated_by')}>
                                {project.updated_by_name}
                                {project.updated_at
                                    ? ` · ${project.updated_at}`
                                    : ''}
                            </Info>
                        </dl>

                        <p className="text-sm whitespace-pre-line text-muted-foreground">
                            {project.description ||
                                t('projects.show.no_description')}
                        </p>

                        {!can.update && (
                            <Alert>
                                <AlertDescription>
                                    {t('projects.show.readonly')}
                                </AlertDescription>
                            </Alert>
                        )}
                    </CardContent>
                </Card>

                <ProjectKpis
                    progress={project.progress}
                    stages={stages}
                    startDate={project.start_date}
                    endDate={project.end_date}
                    priorityLabel={projectPriorityLabel(t, project.priority)}
                    vendor={project.vendor}
                    po={project.po}
                    finance={finance}
                />

                <StageFlow stages={stages} />

                <div
                    role="tablist"
                    className="flex flex-wrap gap-2 print:hidden"
                >
                    {(
                        [
                            [
                                'stages',
                                `${t('projects.workspace.tab_stages')} (${stages.length})`,
                            ],
                            ...(can.finance
                                ? [
                                      [
                                          'quotation',
                                          `${t('projects.workspace.tab_quotation')} (${quotations.length}/${purchaseOrders.length})`,
                                      ],
                                  ]
                                : []),
                            [
                                'milestone',
                                `${t('projects.workspace.tab_milestone')} (${milestones.length})`,
                            ],
                            [
                                'files',
                                `${t('projects.workspace.tab_files')} (${projectFiles.length})`,
                            ],
                            ['history', t('projects.workspace.tab_history')],
                        ] as [typeof tab, string][]
                    ).map(([key, label]) => (
                        <Button
                            key={key}
                            role="tab"
                            aria-selected={tab === key}
                            type="button"
                            size="sm"
                            variant={tab === key ? 'default' : 'outline'}
                            className={
                                tab === key
                                    ? 'bg-brand text-white hover:bg-brand/90'
                                    : ''
                            }
                            onClick={() => setTab(key)}
                        >
                            {label}
                        </Button>
                    ))}
                </div>

                {tab === 'stages' && (
                    <SectionCard
                        title={t('projects.stage.title')}
                        description={t('projects.stage.description')}
                        action={
                            can.update && (
                                <div className="flex flex-wrap justify-end gap-2">
                                    <Button
                                        size="sm"
                                        onClick={() =>
                                            setTemplateDialog('load')
                                        }
                                    >
                                        {t('projects.template.load')}
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            setTemplateDialog('insert')
                                        }
                                    >
                                        + {t('projects.template.insert')}
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        disabled={stages.length === 0}
                                        onClick={() =>
                                            setTemplateDialog('reschedule')
                                        }
                                    >
                                        {t('projects.template.reschedule')}
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            setTemplateDialog('save')
                                        }
                                    >
                                        {t('projects.template.save_as')}
                                    </Button>
                                    {can.manageTemplates && (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                setTemplateDialog('manage')
                                            }
                                        >
                                            {t('projects.template.manage')}
                                        </Button>
                                    )}
                                    <Button
                                        size="sm"
                                        onClick={() =>
                                            setStageDialog({
                                                open: true,
                                                item: null,
                                            })
                                        }
                                    >
                                        <Plus />
                                        {t('projects.stage.add')}
                                    </Button>
                                </div>
                            )
                        }
                    >
                        {stages.length === 0 ? (
                            <Empty text={t('projects.stage.empty')} />
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>
                                            {t('projects.stage.name')}
                                        </TableHead>
                                        <TableHead>
                                            {t('projects.stage.pic')}
                                        </TableHead>
                                        <TableHead>
                                            {t('projects.stage.plan')}
                                        </TableHead>
                                        <TableHead>
                                            {t('projects.stage.actual')}
                                        </TableHead>
                                        <TableHead>
                                            {t('projects.fields.status')}
                                        </TableHead>
                                        <TableHead className="w-40">
                                            {t('projects.stage.progress')}
                                        </TableHead>
                                        {can.update && (
                                            <TableHead>
                                                <span className="sr-only">
                                                    {t('projects.actions.edit')}
                                                </span>
                                            </TableHead>
                                        )}
                                    </TableRow>
                                </TableHeader>
                                <DndContext
                                    sensors={sensors}
                                    collisionDetection={closestCenter}
                                    modifiers={[lockHorizontal]}
                                    onDragEnd={handleStageDragEnd}
                                >
                                    <SortableContext
                                        items={displayStages.map((s) => s.id)}
                                        strategy={verticalListSortingStrategy}
                                    >
                                        <TableBody>
                                            {displayStages.map((s) => (
                                                <SortableStageRow
                                                    key={s.id}
                                                    id={s.id}
                                                    disabled={!can.update}
                                                >
                                                    {(handle) => (
                                                        <>
                                                            <TableCell>
                                                                <div className="font-medium">
                                                                    {s.name}
                                                                </div>
                                                                <div className="mt-1 flex flex-wrap gap-1">
                                                                    {s.stage_type ===
                                                                        'Validation' && (
                                                                        <Badge variant="secondary">
                                                                            {stageTypeLabel(
                                                                                t,
                                                                                s.stage_type,
                                                                            )}
                                                                        </Badge>
                                                                    )}
                                                                    {s.is_parallel && (
                                                                        <Badge variant="outline">
                                                                            {t(
                                                                                'projects.stage.parallel_badge',
                                                                            )}
                                                                        </Badge>
                                                                    )}
                                                                </div>
                                                                {s.stage_type ===
                                                                    'Validation' && (
                                                                    <StageTrialCell
                                                                        projectId={
                                                                            project.id
                                                                        }
                                                                        stage={
                                                                            s
                                                                        }
                                                                        canUpdate={
                                                                            can.update
                                                                        }
                                                                        canCreateTrial={
                                                                            can.createTrial
                                                                        }
                                                                        onLink={() =>
                                                                            setLinkDialog(
                                                                                {
                                                                                    open: true,
                                                                                    stage: s,
                                                                                },
                                                                            )
                                                                        }
                                                                    />
                                                                )}
                                                                <Button
                                                                    variant="outline"
                                                                    size="sm"
                                                                    className="mt-2"
                                                                    onClick={() =>
                                                                        setDocsStage(
                                                                            {
                                                                                open: true,
                                                                                stage: s,
                                                                            },
                                                                        )
                                                                    }
                                                                >
                                                                    <FolderOpen />
                                                                    {t(
                                                                        'projects.docs.open',
                                                                    )}{' '}
                                                                    (
                                                                    {stageFiles(
                                                                        s.id,
                                                                    ).length +
                                                                        stageLinks.filter(
                                                                            (
                                                                                l,
                                                                            ) =>
                                                                                l.stage_id ===
                                                                                s.id,
                                                                        )
                                                                            .length}
                                                                    )
                                                                </Button>
                                                                {stageFiles(
                                                                    s.id,
                                                                ).map((f) => (
                                                                    <div
                                                                        key={
                                                                            f.id
                                                                        }
                                                                    >
                                                                        <FileLink
                                                                            file={
                                                                                f
                                                                            }
                                                                        />
                                                                    </div>
                                                                ))}
                                                                {can.update && (
                                                                    <StageQuickProgress
                                                                        key={`${s.id}-${s.progress}-${s.note ?? ''}-${s.status}`}
                                                                        projectId={
                                                                            project.id
                                                                        }
                                                                        stage={
                                                                            s
                                                                        }
                                                                        dragHandle={
                                                                            handle
                                                                        }
                                                                    />
                                                                )}
                                                            </TableCell>
                                                            <TableCell>
                                                                {s.pic_name ||
                                                                    '-'}
                                                            </TableCell>
                                                            <TableCell className="text-xs">
                                                                {formatDateOnly(
                                                                    s.plan_start,
                                                                )}
                                                                <br />
                                                                {formatDateOnly(
                                                                    s.plan_end,
                                                                )}
                                                            </TableCell>
                                                            <TableCell className="text-xs">
                                                                {formatDateOnly(
                                                                    s.actual_start,
                                                                )}
                                                                <br />
                                                                {formatDateOnly(
                                                                    s.actual_end,
                                                                )}
                                                                <DeviationNote
                                                                    stage={s}
                                                                />
                                                            </TableCell>
                                                            <TableCell>
                                                                <Badge
                                                                    variant="outline"
                                                                    className={projectStatusClassName(
                                                                        s.status,
                                                                    )}
                                                                >
                                                                    {projectStatusLabel(
                                                                        t,
                                                                        s.status,
                                                                    )}
                                                                </Badge>
                                                            </TableCell>
                                                            <TableCell>
                                                                <ProgressBar
                                                                    value={
                                                                        s.progress
                                                                    }
                                                                />
                                                            </TableCell>
                                                            {can.update && (
                                                                <TableCell>
                                                                    <div className="flex justify-end gap-1">
                                                                        <Button
                                                                            variant="outline"
                                                                            size="sm"
                                                                            onClick={() =>
                                                                                openUpload(
                                                                                    'stage',
                                                                                    s.id,
                                                                                )
                                                                            }
                                                                            aria-label={t(
                                                                                'projects.files.add',
                                                                            )}
                                                                        >
                                                                            <Upload />
                                                                        </Button>
                                                                        <Button
                                                                            variant="outline"
                                                                            size="sm"
                                                                            onClick={() =>
                                                                                setStageDialog(
                                                                                    {
                                                                                        open: true,
                                                                                        item: s,
                                                                                    },
                                                                                )
                                                                            }
                                                                        >
                                                                            {t(
                                                                                'projects.actions.edit',
                                                                            )}
                                                                        </Button>
                                                                        <ConfirmDialog
                                                                            trigger={
                                                                                <Button
                                                                                    variant="destructive"
                                                                                    size="sm"
                                                                                >
                                                                                    {t(
                                                                                        'projects.actions.delete',
                                                                                    )}
                                                                                </Button>
                                                                            }
                                                                            title={t(
                                                                                'projects.stage.delete_title',
                                                                            )}
                                                                            description={t(
                                                                                'projects.stage.delete_description',
                                                                                {
                                                                                    name: s.name,
                                                                                },
                                                                            )}
                                                                            confirmLabel={t(
                                                                                'projects.actions.delete',
                                                                            )}
                                                                            formProps={ProjectStageController.destroy.form(
                                                                                {
                                                                                    project:
                                                                                        project.id,
                                                                                    stage: s.id,
                                                                                },
                                                                            )}
                                                                        />
                                                                    </div>
                                                                </TableCell>
                                                            )}
                                                        </>
                                                    )}
                                                </SortableStageRow>
                                            ))}
                                        </TableBody>
                                    </SortableContext>
                                </DndContext>
                            </Table>
                        )}
                    </SectionCard>
                )}

                {tab === 'milestone' && (
                    <SectionCard
                        title={t('projects.milestone.title')}
                        description={t('projects.milestone.description')}
                        action={
                            can.update && (
                                <Button
                                    size="sm"
                                    onClick={() =>
                                        setMilestoneDialog({
                                            open: true,
                                            item: null,
                                        })
                                    }
                                >
                                    <Plus />
                                    {t('projects.milestone.add')}
                                </Button>
                            )
                        }
                    >
                        {milestones.length === 0 ? (
                            <Empty text={t('projects.milestone.empty')} />
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>
                                            {t('projects.milestone.name')}
                                        </TableHead>
                                        <TableHead>
                                            {t('projects.milestone.due_date')}
                                        </TableHead>
                                        <TableHead>
                                            {t('projects.fields.status')}
                                        </TableHead>
                                        {can.update && (
                                            <TableHead>
                                                <span className="sr-only">
                                                    {t('projects.actions.edit')}
                                                </span>
                                            </TableHead>
                                        )}
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {milestones.map((m) => (
                                        <TableRow key={m.id}>
                                            <TableCell>
                                                <div className="font-medium">
                                                    {m.name}
                                                </div>
                                                {m.note && (
                                                    <div className="text-xs text-muted-foreground">
                                                        {m.note}
                                                    </div>
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                {formatDateOnly(m.due_date)}
                                            </TableCell>
                                            <TableCell>
                                                <Badge
                                                    variant="outline"
                                                    className={projectStatusClassName(
                                                        m.status === 'Done'
                                                            ? 'Completed'
                                                            : 'Not Started',
                                                    )}
                                                >
                                                    {milestoneStatusLabel(
                                                        t,
                                                        m.status,
                                                    )}
                                                </Badge>
                                            </TableCell>
                                            {can.update && (
                                                <TableCell>
                                                    <div className="flex justify-end gap-1">
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={() =>
                                                                setMilestoneDialog(
                                                                    {
                                                                        open: true,
                                                                        item: m,
                                                                    },
                                                                )
                                                            }
                                                        >
                                                            {t(
                                                                'projects.actions.edit',
                                                            )}
                                                        </Button>
                                                        <ConfirmDialog
                                                            trigger={
                                                                <Button
                                                                    variant="destructive"
                                                                    size="sm"
                                                                >
                                                                    {t(
                                                                        'projects.actions.delete',
                                                                    )}
                                                                </Button>
                                                            }
                                                            title={t(
                                                                'projects.milestone.delete_title',
                                                            )}
                                                            description={t(
                                                                'projects.milestone.delete_description',
                                                                {
                                                                    name: m.name,
                                                                },
                                                            )}
                                                            confirmLabel={t(
                                                                'projects.actions.delete',
                                                            )}
                                                            formProps={ProjectMilestoneController.destroy.form(
                                                                {
                                                                    project:
                                                                        project.id,
                                                                    milestone:
                                                                        m.id,
                                                                },
                                                            )}
                                                        />
                                                    </div>
                                                </TableCell>
                                            )}
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </SectionCard>
                )}

                {can.finance && tab === 'quotation' && (
                    <>
                        <SectionCard
                            title={t('projects.quotation.title')}
                            description={t('projects.quotation.description')}
                            action={
                                can.update && (
                                    <Button
                                        size="sm"
                                        onClick={() =>
                                            setQuotationDialog({
                                                open: true,
                                                item: null,
                                            })
                                        }
                                    >
                                        <Plus />
                                        {t('projects.quotation.add')}
                                    </Button>
                                )
                            }
                        >
                            {quotations.length === 0 ? (
                                <Empty text={t('projects.quotation.empty')} />
                            ) : (
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>
                                                {t('projects.quotation.vendor')}
                                            </TableHead>
                                            <TableHead>
                                                {t('projects.quotation.number')}
                                            </TableHead>
                                            <TableHead className="text-right">
                                                {t('projects.quotation.amount')}
                                            </TableHead>
                                            <TableHead>
                                                {t(
                                                    'projects.quotation.valid_until',
                                                )}
                                            </TableHead>
                                            <TableHead>
                                                {t('projects.fields.status')}
                                            </TableHead>
                                            <TableHead>
                                                {t('projects.quotation.file')}
                                            </TableHead>
                                            {can.update && (
                                                <TableHead>
                                                    <span className="sr-only">
                                                        {t(
                                                            'projects.actions.edit',
                                                        )}
                                                    </span>
                                                </TableHead>
                                            )}
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {quotations.map((q) => (
                                            <TableRow key={q.id}>
                                                <TableCell>
                                                    <div className="font-medium">
                                                        {q.vendor_name}
                                                    </div>
                                                    {q.link && (
                                                        <a
                                                            href={q.link}
                                                            target="_blank"
                                                            rel="noreferrer"
                                                            className="text-xs underline"
                                                        >
                                                            {t(
                                                                'projects.quotation.link',
                                                            )}
                                                        </a>
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    {q.quotation_no || '-'}
                                                </TableCell>
                                                <TableCell className="text-right tabular-nums">
                                                    {formatMoney(
                                                        q.amount,
                                                        q.currency,
                                                        intlLocale,
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    {formatDateOnly(
                                                        q.valid_until,
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    <Badge
                                                        variant="outline"
                                                        className={quotationStatusClassName(
                                                            q.status,
                                                        )}
                                                    >
                                                        {quotationStatusLabel(
                                                            t,
                                                            q.status,
                                                        )}
                                                    </Badge>
                                                    {q.status === 'Terpilih' &&
                                                        can.purchaseOrder &&
                                                        (() => {
                                                            const po =
                                                                purchaseOrders.find(
                                                                    (p) =>
                                                                        p.quotation_id ===
                                                                        q.id,
                                                                );

                                                            return (
                                                                <Button
                                                                    size="sm"
                                                                    variant={
                                                                        po
                                                                            ? 'outline'
                                                                            : 'default'
                                                                    }
                                                                    className="mt-2 block w-fit"
                                                                    asChild
                                                                >
                                                                    <Link
                                                                        href={
                                                                            po
                                                                                ? poShow(
                                                                                      po.id,
                                                                                  )
                                                                                : poCreate(
                                                                                      project.id,
                                                                                      {
                                                                                          query: {
                                                                                              quotation:
                                                                                                  q.id,
                                                                                          },
                                                                                      },
                                                                                  )
                                                                        }
                                                                    >
                                                                        {po
                                                                            ? t(
                                                                                  'purchase_orders.project_card.view_po',
                                                                                  {
                                                                                      no: po.po_no,
                                                                                  },
                                                                              )
                                                                            : t(
                                                                                  'purchase_orders.project_card.new',
                                                                              )}
                                                                    </Link>
                                                                </Button>
                                                            );
                                                        })()}
                                                </TableCell>
                                                <TableCell>
                                                    {q.file ? (
                                                        <FileLink
                                                            file={q.file}
                                                        />
                                                    ) : (
                                                        <span className="text-xs text-muted-foreground">
                                                            {t(
                                                                'projects.quotation.no_file',
                                                            )}
                                                        </span>
                                                    )}
                                                </TableCell>
                                                {can.update && (
                                                    <TableCell>
                                                        <div className="flex justify-end gap-1">
                                                            <Button
                                                                variant="outline"
                                                                size="sm"
                                                                onClick={() =>
                                                                    openUpload(
                                                                        'quotation',
                                                                        q.id,
                                                                    )
                                                                }
                                                                aria-label={t(
                                                                    'projects.files.add',
                                                                )}
                                                            >
                                                                <Upload />
                                                            </Button>
                                                            <Button
                                                                variant="outline"
                                                                size="sm"
                                                                onClick={() =>
                                                                    setQuotationDialog(
                                                                        {
                                                                            open: true,
                                                                            item: q,
                                                                        },
                                                                    )
                                                                }
                                                            >
                                                                {t(
                                                                    'projects.actions.edit',
                                                                )}
                                                            </Button>
                                                            <ConfirmDialog
                                                                trigger={
                                                                    <Button
                                                                        variant="destructive"
                                                                        size="sm"
                                                                    >
                                                                        {t(
                                                                            'projects.actions.delete',
                                                                        )}
                                                                    </Button>
                                                                }
                                                                title={t(
                                                                    'projects.quotation.delete_title',
                                                                )}
                                                                description={t(
                                                                    'projects.quotation.delete_description',
                                                                    {
                                                                        name: q.vendor_name,
                                                                    },
                                                                )}
                                                                confirmLabel={t(
                                                                    'projects.actions.delete',
                                                                )}
                                                                formProps={ProjectQuotationController.destroy.form(
                                                                    {
                                                                        project:
                                                                            project.id,
                                                                        quotation:
                                                                            q.id,
                                                                    },
                                                                )}
                                                            />
                                                        </div>
                                                    </TableCell>
                                                )}
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            )}
                        </SectionCard>

                        {looseQuotationFiles.length > 0 && (
                            <SectionCard
                                title={t('projects.quotation.other_files')}
                                description={t(
                                    'projects.quotation.other_files_hint',
                                )}
                            >
                                <ul className="divide-y">
                                    {looseQuotationFiles.map((f) => (
                                        <li
                                            key={f.id}
                                            className="flex flex-wrap items-center justify-between gap-2 py-2"
                                        >
                                            <div className="min-w-0">
                                                <FileLink file={f} />
                                                <div className="text-xs text-muted-foreground">
                                                    {[
                                                        formatBytes(
                                                            f.size_bytes,
                                                        ),
                                                        f.uploaded_at,
                                                        f.description,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ')}
                                                </div>
                                            </div>
                                            {can.update && (
                                                <ConfirmDialog
                                                    trigger={
                                                        <Button
                                                            variant="destructive"
                                                            size="sm"
                                                        >
                                                            {t(
                                                                'projects.actions.delete',
                                                            )}
                                                        </Button>
                                                    }
                                                    title={t(
                                                        'projects.files.delete_title',
                                                    )}
                                                    description={t(
                                                        'projects.files.delete_description',
                                                        { name: f.file_name },
                                                    )}
                                                    confirmLabel={t(
                                                        'projects.actions.delete',
                                                    )}
                                                    formProps={ProjectFileController.destroy.form(
                                                        {
                                                            project: project.id,
                                                            file: f.id,
                                                        },
                                                    )}
                                                />
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            </SectionCard>
                        )}

                        <SectionCard
                            title={t('purchase_orders.project_card.title')}
                            action={
                                <div className="flex flex-wrap gap-2">
                                    <Button size="sm" variant="outline" asChild>
                                        <Link href={poIndex()}>
                                            {t(
                                                'purchase_orders.project_card.open_list',
                                            )}
                                        </Link>
                                    </Button>
                                    {can.purchaseOrder && (
                                        <Button size="sm" asChild>
                                            <Link href={poCreate(project.id)}>
                                                <Plus />
                                                {t(
                                                    'purchase_orders.project_card.new',
                                                )}
                                            </Link>
                                        </Button>
                                    )}
                                </div>
                            }
                        >
                            {purchaseOrders.length === 0 ? (
                                <Empty
                                    text={t(
                                        'purchase_orders.project_card.empty',
                                    )}
                                />
                            ) : (
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>
                                                {t(
                                                    'purchase_orders.columns.po_no',
                                                )}
                                            </TableHead>
                                            <TableHead>
                                                {t(
                                                    'purchase_orders.columns.date',
                                                )}
                                            </TableHead>
                                            <TableHead>
                                                {t(
                                                    'purchase_orders.columns.vendor',
                                                )}
                                            </TableHead>
                                            <TableHead className="text-right">
                                                {t(
                                                    'purchase_orders.columns.total',
                                                )}
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {purchaseOrders.map((po) => (
                                            <TableRow key={po.id}>
                                                <TableCell className="font-medium">
                                                    <Link
                                                        href={poShow(po.id)}
                                                        className="hover:underline"
                                                    >
                                                        {po.po_no}
                                                    </Link>
                                                </TableCell>
                                                <TableCell>
                                                    {po.po_date
                                                        ? formatDateOnly(
                                                              po.po_date,
                                                          )
                                                        : '-'}
                                                </TableCell>
                                                <TableCell>
                                                    {po.vendor_name}
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    {formatMoney(
                                                        po.total,
                                                        po.currency,
                                                        intlLocale,
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            )}
                        </SectionCard>
                    </>
                )}

                {tab === 'files' && (
                    <>
                        <SectionCard
                            title={t('projects.files.title')}
                            description={t('projects.files.description')}
                            action={
                                can.update && (
                                    <Button
                                        size="sm"
                                        onClick={() => openUpload('project')}
                                    >
                                        <Upload />
                                        {t('projects.files.add')}
                                    </Button>
                                )
                            }
                        >
                            {projectFiles.length + allStageFiles.length ===
                            0 ? (
                                <Empty text={t('projects.files.empty')} />
                            ) : (
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>
                                                {t('projects.files.file')}
                                            </TableHead>
                                            <TableHead>
                                                {t('projects.files.context')}
                                            </TableHead>
                                            <TableHead>
                                                {t(
                                                    'projects.files.uploaded_by',
                                                )}
                                            </TableHead>
                                            {can.update && (
                                                <TableHead>
                                                    <span className="sr-only">
                                                        {t(
                                                            'projects.actions.delete',
                                                        )}
                                                    </span>
                                                </TableHead>
                                            )}
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {[
                                            ...projectFiles,
                                            ...allStageFiles,
                                        ].map((f) => (
                                            <TableRow key={f.id}>
                                                <TableCell>
                                                    <FileLink file={f} />
                                                    <div className="text-xs text-muted-foreground">
                                                        {formatBytes(
                                                            f.size_bytes,
                                                        )}
                                                        {f.description
                                                            ? ` · ${f.description}`
                                                            : ''}
                                                    </div>
                                                    {!f.description &&
                                                        f.context ===
                                                            'stage' && (
                                                            <Badge
                                                                variant="outline"
                                                                className="mt-1 border-amber-300 text-amber-700"
                                                            >
                                                                {t(
                                                                    'projects.files.needs_description',
                                                                )}
                                                            </Badge>
                                                        )}
                                                </TableCell>
                                                <TableCell>
                                                    {t(
                                                        `projects.files.contexts.${f.context}`,
                                                    )}
                                                    {f.context === 'stage' &&
                                                        ` · ${stages.find((s) => s.id === f.stage_id)?.name ?? ''}`}
                                                </TableCell>
                                                <TableCell className="text-xs">
                                                    {f.uploaded_by_name || '-'}
                                                    <br />
                                                    {f.uploaded_at}
                                                </TableCell>
                                                {can.update && (
                                                    <TableCell className="space-x-1 text-right">
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={() =>
                                                                setDescDialog({
                                                                    open: true,
                                                                    item: f,
                                                                })
                                                            }
                                                        >
                                                            {t(
                                                                'projects.files.edit_description',
                                                            )}
                                                        </Button>
                                                        <ConfirmDialog
                                                            trigger={
                                                                <Button
                                                                    variant="destructive"
                                                                    size="sm"
                                                                >
                                                                    {t(
                                                                        'projects.actions.delete',
                                                                    )}
                                                                </Button>
                                                            }
                                                            title={t(
                                                                'projects.files.delete_title',
                                                            )}
                                                            description={t(
                                                                'projects.files.delete_description',
                                                                {
                                                                    name: f.file_name,
                                                                },
                                                            )}
                                                            confirmLabel={t(
                                                                'projects.actions.delete',
                                                            )}
                                                            formProps={ProjectFileController.destroy.form(
                                                                {
                                                                    project:
                                                                        project.id,
                                                                    file: f.id,
                                                                },
                                                            )}
                                                        />
                                                    </TableCell>
                                                )}
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            )}
                        </SectionCard>
                        <SectionCard
                            title={t('projects.links.title')}
                            description={t('projects.links.description_text')}
                            action={
                                can.update &&
                                stages.length > 0 && (
                                    <Button
                                        size="sm"
                                        onClick={() =>
                                            setDocLinkDialog({
                                                open: true,
                                                stageId: null,
                                            })
                                        }
                                    >
                                        <Plus />
                                        {t('projects.links.add')}
                                    </Button>
                                )
                            }
                        >
                            {stageLinks.length === 0 ? (
                                <Empty text={t('projects.links.empty')} />
                            ) : (
                                <ul className="space-y-2 text-sm">
                                    {stageLinks.map((l) => (
                                        <li
                                            key={l.id}
                                            className="flex flex-wrap items-start justify-between gap-2 border-b pb-2 last:border-0"
                                        >
                                            <div className="min-w-0 flex-1">
                                                <a
                                                    href={l.url}
                                                    target="_blank"
                                                    rel="noreferrer noopener"
                                                    className="font-medium break-all text-primary underline-offset-2 hover:underline"
                                                >
                                                    {l.url}
                                                </a>
                                                <div className="text-xs text-muted-foreground">
                                                    {stages.find(
                                                        (s) =>
                                                            s.id === l.stage_id,
                                                    )?.name ?? ''}
                                                    {' · '}
                                                    {l.description}
                                                    {' · '}
                                                    {l.created_by_name}
                                                </div>
                                            </div>
                                            {can.update && (
                                                <ConfirmDialog
                                                    trigger={
                                                        <Button
                                                            variant="destructive"
                                                            size="sm"
                                                        >
                                                            {t(
                                                                'projects.actions.delete',
                                                            )}
                                                        </Button>
                                                    }
                                                    title={t(
                                                        'projects.links.delete_title',
                                                    )}
                                                    description={l.url}
                                                    confirmLabel={t(
                                                        'projects.actions.delete',
                                                    )}
                                                    formProps={ProjectStageLinkController.destroy.form(
                                                        {
                                                            project: project.id,
                                                            link: l.id,
                                                        },
                                                    )}
                                                />
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </SectionCard>
                    </>
                )}

                {tab === 'history' && (
                    <SectionCard title={t('projects.log.title')}>
                        {logs.length === 0 ? (
                            <Empty text={t('projects.log.empty')} />
                        ) : (
                            <ul className="space-y-2 text-sm">
                                {logs.map((l) => (
                                    <li
                                        key={l.id}
                                        className="flex flex-wrap items-baseline justify-between gap-2 border-b pb-2 last:border-0"
                                    >
                                        <span className="min-w-0 flex-1 wrap-break-word">
                                            <span className="font-medium">
                                                {(() => {
                                                    const key = `projects.log.actions.${l.action}`;
                                                    const label = t(key);

                                                    return label === key
                                                        ? l.action
                                                        : label;
                                                })()}
                                            </span>
                                            {l.user_name && (
                                                <span className="text-muted-foreground">
                                                    {' '}
                                                    · {l.user_name}
                                                </span>
                                            )}
                                            {l.detail && (
                                                <span className="mt-0.5 block text-muted-foreground">
                                                    {l.detail}
                                                </span>
                                            )}
                                        </span>
                                        <span className="text-xs text-muted-foreground">
                                            {l.created_at}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>
                )}
            </div>

            {can.update && (
                <>
                    <StageDialog
                        key={`stage-${stageDialog.item?.id ?? 'new'}-${stageDialog.open}`}
                        open={stageDialog.open}
                        onOpenChange={(open) =>
                            setStageDialog((p) => ({ ...p, open }))
                        }
                        projectId={project.id}
                        item={stageDialog.item}
                        statuses={options.stageStatuses}
                        types={options.stageTypes}
                        limitMb={uploadLimitMb}
                        extensions={allowedExtensions}
                    />
                    <StageTrialLinkDialog
                        key={`link-${linkDialog.stage?.id ?? 'none'}-${linkDialog.open}`}
                        open={linkDialog.open}
                        onOpenChange={(open) =>
                            setLinkDialog((p) => ({ ...p, open }))
                        }
                        projectId={project.id}
                        stage={linkDialog.stage}
                        trials={linkableTrials}
                    />
                    <MilestoneDialog
                        key={`milestone-${milestoneDialog.item?.id ?? 'new'}-${milestoneDialog.open}`}
                        open={milestoneDialog.open}
                        onOpenChange={(open) =>
                            setMilestoneDialog((p) => ({ ...p, open }))
                        }
                        projectId={project.id}
                        item={milestoneDialog.item}
                        statuses={options.milestoneStatuses}
                    />
                    <StageDocsDialog
                        key={`docs-${docsStage.stage?.id ?? 'none'}-${docsStage.open}`}
                        open={docsStage.open}
                        onOpenChange={(open) =>
                            setDocsStage((p) => ({ ...p, open }))
                        }
                        projectId={project.id}
                        stage={docsStage.stage}
                        files={allStageFiles}
                        links={stageLinks}
                        canUpdate={can.update}
                        limitMb={uploadLimitMb}
                        extensions={allowedExtensions}
                        onEditDescription={(item) =>
                            setDescDialog({ open: true, item })
                        }
                    />
                    <StageLinkDialog
                        key={`stage-link-${docLinkDialog.stageId ?? 'none'}-${docLinkDialog.open}`}
                        open={docLinkDialog.open}
                        onOpenChange={(open) =>
                            setDocLinkDialog((p) => ({ ...p, open }))
                        }
                        projectId={project.id}
                        stages={stages}
                        presetStageId={
                            docLinkDialog.stageId ?? stages[0]?.id ?? null
                        }
                    />
                    <FileDescriptionDialog
                        key={`desc-${descDialog.item?.id ?? 'none'}-${descDialog.open}`}
                        open={descDialog.open}
                        onOpenChange={(open) =>
                            setDescDialog((p) => ({ ...p, open }))
                        }
                        projectId={project.id}
                        item={descDialog.item}
                    />
                    <QuotationDialog
                        key={`quotation-${quotationDialog.item?.id ?? 'new'}-${quotationDialog.open}`}
                        open={quotationDialog.open}
                        onOpenChange={(open) =>
                            setQuotationDialog((p) => ({ ...p, open }))
                        }
                        projectId={project.id}
                        item={quotationDialog.item}
                        statuses={options.quotationStatuses}
                        vendors={options.vendors}
                        limitMb={uploadLimitMb}
                        extensions={allowedExtensions}
                    />
                    {(templateDialog === 'load' ||
                        templateDialog === 'insert') && (
                        <ApplyTemplateDialog
                            key={`apply-${templateDialog}`}
                            open
                            onOpenChange={(open) =>
                                !open && setTemplateDialog(null)
                            }
                            projectId={project.id}
                            templates={stageTemplates}
                            existingStages={stages.length}
                            mode={
                                templateDialog === 'load' ? 'replace' : 'insert'
                            }
                            suggestedStart={
                                stages.length > 0
                                    ? (stages
                                          .map((s) => s.plan_end)
                                          .filter(Boolean)
                                          .sort()
                                          .at(-1) ?? null)
                                    : null
                            }
                        />
                    )}
                    {templateDialog === 'reschedule' && (
                        <RescheduleDialog
                            open
                            onOpenChange={(open) =>
                                !open && setTemplateDialog(null)
                            }
                            projectId={project.id}
                            currentStart={project.start_date}
                        />
                    )}
                    {templateDialog === 'save' && (
                        <SaveAsTemplateDialog
                            open
                            onOpenChange={(open) =>
                                !open && setTemplateDialog(null)
                            }
                            projectId={project.id}
                            defaultName={project.name}
                            hasStages={stages.length > 0}
                        />
                    )}
                    {templateDialog === 'manage' && can.manageTemplates && (
                        <ManageTemplatesDialog
                            open
                            onOpenChange={(open) =>
                                !open && setTemplateDialog(null)
                            }
                            templates={stageTemplates}
                        />
                    )}
                    <FileUploadDialog
                        key={`file-${fileDialog.key}`}
                        open={fileDialog.open}
                        onOpenChange={(open) =>
                            setFileDialog((p) => ({ ...p, open }))
                        }
                        projectId={project.id}
                        stages={stages}
                        quotations={quotations}
                        limitMb={uploadLimitMb}
                        extensions={allowedExtensions}
                        presetContext={fileDialog.context}
                        presetTargetId={fileDialog.targetId}
                    />
                </>
            )}
        </>
    );
}
