import { Form, Head, Link } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    Check,
    CheckCircle2,
    ChevronDown,
    Circle,
    Download,
    ExternalLink,
    FileDown,
    FileText,
    ClipboardPlus,
    FolderPlus,
    MoreHorizontal,
    Pause,
    Pencil,
    Play,
    Trash2,
    Upload,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import ToolingController from '@/actions/App/Http/Controllers/ToolingController';
import ToolingFileController from '@/actions/App/Http/Controllers/ToolingFileController';
import { AssistedTextarea } from '@/components/assisted-textarea';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { FilePreviewLink } from '@/components/file-preview-link';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { AssignSignersFields } from '@/components/toolings/assign-signers-fields';
import type { SignerCandidates } from '@/components/toolings/assign-signers-fields';
import {
    NoteField,
    PieCheckFields,
    SignaturePasswordField,
    StepField,
} from '@/components/toolings/step-fields';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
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
import { formatBytes } from '@/lib/project';
import {
    TOOLING_ROLES,
    toolingActionLabel,
    toolingProductTypeLabel,
    toolingRiskClassName,
    toolingRiskLabel,
    toolingSampleStatusLabel,
    toolingStatusClassName,
    toolingStatusLabel,
    toolingToolStatusClassName,
    toolingToolStatusLabel,
} from '@/lib/tooling';
import { cn } from '@/lib/utils';
import { show as journeyShow } from '@/routes/journey';
import { show as projectShow } from '@/routes/projects';
import {
    edit,
    index as toolingsIndex,
    pdf,
    word,
} from '@/routes/projects/toolings';
import { index as assessmentsIndex } from '@/routes/validation/assessments';

type Approval = {
    role: string;
    assignee_id: number | null;
    assignee_name: string | null;
    approved: boolean;
    signer_name: string;
    sign_date: string | null;
    signed_at: string | null;
    signed_ts: number | null;
    note: string | null;
    method: string;
    signed_by_account: string;
    signature_image: string | null;
    self_blocked: boolean;
};

type HistoryEntry = {
    at: string;
    by: string;
    status: string;
    action: string;
    note: string;
    changes: { field: string; old: string; new: string }[];
    code: boolean;
};

type Tooling = {
    id: number;
    npd_no: string;
    doc_code: string;
    product_name: string;
    client_code: string;
    client_name: string | null;
    brand: string | null;
    packaging_type: string;
    status: string;
    sample_status: string;
    is_critical: boolean;
    is_late: boolean;
    due_date: string | null;
    submitted_by_name: string;
    submitted_at: string | null;
    request_date: string | null;
    requested_by_name: string;
    marketing: string;
    packdev: string;
    product_type: string;
    quantity_po: string;
    launch_date: string;
    dimension_packaging: string | null;
    material_packaging: string | null;
    bom_primary: string | null;
    pm_ref_detail: string | null;
    links: { title: string; url: string }[];
    sample_send_date: string | null;
    sample_send_note: string | null;
    sample_received_date: string | null;
    sample_received_note: string | null;
    sample_received_by_name: string;
    formula_info: string | null;
    volume_suggest: string;
    recommended_machine: string;
    need_invest: string;
    need_invest_note: string | null;
    production_note: string | null;
    risk_level: string;
    pi_owner_name: string;
    status_reason: string | null;
    bottleneck: string;
    my_action: string | null;
    items: { tool: string; actual: string; status: string }[];
    approvals: Approval[];
    history: HistoryEntry[];
};

type FileItem = {
    id: number;
    file_name: string;
    size_bytes: number;
    description: string | null;
    uploaded_by_name: string;
    uploaded_at: string | null;
    is_missing: boolean;
    url: string;
};

type Can = Record<
    | 'update'
    | 'signPrni'
    | 'sendSample'
    | 'signRni'
    | 'receiveSample'
    | 'pieCheck'
    | 'pieCorrect'
    | 'signProduction'
    | 'hold'
    | 'reject'
    | 'resume'
    | 'assign'
    | 'attach'
    | 'deleteFile'
    | 'promote'
    | 'delete',
    boolean
>;

type PageProps = {
    tooling: Tooling;
    project: { id: number; name: string; code: string } | null;
    validationCase?: { id: number; case_no: string } | null;
    canCreateAssessment?: boolean;
    files: FileItem[];
    can: Can;
    candidates: SignerCandidates | null;
    defaultTools: string[];
    options: {
        tool_statuses: string[];
        invest_values: string[];
        risk_levels: string[];
    };
    uploadLimitMb: number;
    today: string;
};

function Detail({
    label,
    value,
    className,
}: {
    readonly label: string;
    readonly value: ReactNode;
    readonly className?: string;
}) {
    const empty = value === null || value === undefined || value === '';

    return (
        <div className={cn('space-y-1', className)}>
            <dt className="text-xs font-medium text-muted-foreground">
                {label}
            </dt>
            <dd className="text-sm whitespace-pre-line">
                {empty ? (
                    <span className="text-muted-foreground">-</span>
                ) : (
                    value
                )}
            </dd>
        </div>
    );
}

export default function ToolingShow({
    tooling,
    project,
    validationCase = null,
    canCreateAssessment = false,
    files,
    can,
    candidates,
    defaultTools,
    options,
    uploadLimitMb,
    today,
}: PageProps) {
    const { t } = useTranslation();
    const stepForm = (step: string) =>
        ToolingController.step.form({ tooling: tooling.id, step });

    const title = tooling.npd_no || `#${tooling.id}`;

    // One dialog per workflow step; rendered where the step belongs and,
    // for the user's own next step, again in the "your turn" banner.
    const stepButton = (action: string, primary: boolean): ReactNode => {
        const trigger = (
            <Button variant={primary ? 'default' : 'outline'} size="sm">
                {toolingActionLabel(t, action)}
            </Button>
        );

        switch (action) {
            case 'sign_prni':
                return can.signPrni ? (
                    <ConfirmDialog
                        trigger={trigger}
                        title={t('toolings.actions.sign_prni')}
                        description={t('toolings.roles.prni')}
                        confirmLabel={t('toolings.actions.sign_prni')}
                        confirmVariant="default"
                        formProps={stepForm('sign-prni')}
                    >
                        {({ errors }) => (
                            <div className="mt-4 grid gap-4">
                                <NoteField errors={errors} />
                                <SignaturePasswordField errors={errors} />
                            </div>
                        )}
                    </ConfirmDialog>
                ) : null;
            case 'send_sample':
                return can.sendSample ? (
                    <ConfirmDialog
                        trigger={trigger}
                        title={t('toolings.actions.send_sample')}
                        description={t('toolings.bottleneck.sample')}
                        confirmLabel={t('toolings.actions.send_sample')}
                        confirmVariant="default"
                        formProps={stepForm('send-sample')}
                    >
                        {({ errors }) => (
                            <div className="mt-4 grid gap-4">
                                <StepField
                                    label={`${t('toolings.fields.sample_send_date')} *`}
                                    error={errors.date}
                                >
                                    <Input
                                        type="date"
                                        name="date"
                                        required
                                        defaultValue={
                                            tooling.sample_send_date ?? today
                                        }
                                    />
                                </StepField>
                                <StepField
                                    label={t(
                                        'toolings.fields.sample_send_note',
                                    )}
                                    error={errors.note}
                                >
                                    <AssistedTextarea
                                        name="note"
                                        rows={2}
                                        defaultValue={
                                            tooling.sample_send_note ?? ''
                                        }
                                    />
                                </StepField>
                            </div>
                        )}
                    </ConfirmDialog>
                ) : null;
            case 'sign_rni':
                return can.signRni ? (
                    <ConfirmDialog
                        trigger={trigger}
                        title={t('toolings.actions.sign_rni')}
                        description={t('toolings.roles.rni')}
                        confirmLabel={t('toolings.actions.sign_rni')}
                        confirmVariant="default"
                        contentClassName="sm:max-w-xl"
                        formProps={stepForm('sign-rni')}
                    >
                        {({ errors }) => (
                            <div className="mt-4 grid gap-4">
                                <StepField
                                    label={`${t('toolings.fields.formula_info')} *`}
                                    error={errors.formula_info}
                                >
                                    <AssistedTextarea
                                        name="formula_info"
                                        rows={3}
                                        required
                                        defaultValue={
                                            tooling.formula_info ?? ''
                                        }
                                    />
                                </StepField>
                                <StepField
                                    label={`${t('toolings.fields.volume_suggest')} *`}
                                    error={errors.volume_suggest}
                                >
                                    <Input
                                        name="volume_suggest"
                                        required
                                        defaultValue={tooling.volume_suggest}
                                    />
                                </StepField>
                                <NoteField errors={errors} />
                                <SignaturePasswordField errors={errors} />
                            </div>
                        )}
                    </ConfirmDialog>
                ) : null;
            case 'receive_sample':
                return can.receiveSample ? (
                    <ConfirmDialog
                        trigger={trigger}
                        title={t('toolings.actions.receive_sample')}
                        description={t('toolings.show.sla_hint')}
                        confirmLabel={t('toolings.actions.receive_sample')}
                        confirmVariant="default"
                        formProps={stepForm('receive-sample')}
                    >
                        {({ errors }) => (
                            <div className="mt-4 grid gap-4">
                                <StepField
                                    label={`${t('toolings.fields.sample_received_date')} *`}
                                    error={errors.date}
                                >
                                    <Input
                                        type="date"
                                        name="date"
                                        required
                                        defaultValue={today}
                                    />
                                </StepField>
                                <StepField
                                    label={t(
                                        'toolings.fields.sample_received_note',
                                    )}
                                    error={errors.note}
                                >
                                    <AssistedTextarea name="note" rows={2} />
                                </StepField>
                            </div>
                        )}
                    </ConfirmDialog>
                ) : null;
            case 'pie_check':
            case 'pie_correct': {
                const correction = action === 'pie_correct';

                return (correction ? can.pieCorrect : can.pieCheck) ? (
                    <ConfirmDialog
                        trigger={trigger}
                        title={t(`toolings.actions.${action}`)}
                        description={t(
                            correction
                                ? 'toolings.show.pie_correct_dialog'
                                : 'toolings.roles.pi',
                        )}
                        confirmLabel={t(`toolings.actions.${action}`)}
                        confirmVariant="default"
                        contentClassName="max-h-[90vh] overflow-y-auto sm:max-w-3xl"
                        formProps={stepForm(
                            correction ? 'pie-correct' : 'pie-check',
                        )}
                    >
                        {({ errors }) => (
                            <PieCheckFields
                                errors={errors}
                                initialTools={tooling.items}
                                defaultTools={defaultTools}
                                toolStatuses={options.tool_statuses}
                                investValues={options.invest_values}
                                riskLevels={options.risk_levels}
                                initial={{
                                    recommended_machine:
                                        tooling.recommended_machine,
                                    need_invest: tooling.need_invest,
                                    need_invest_note: tooling.need_invest_note,
                                    production_note: tooling.production_note,
                                    risk_level: tooling.risk_level,
                                }}
                                correction={correction}
                            />
                        )}
                    </ConfirmDialog>
                ) : null;
            }
            case 'sign_production':
                return can.signProduction ? (
                    <ConfirmDialog
                        trigger={trigger}
                        title={t('toolings.actions.sign_production')}
                        description={t('toolings.roles.production')}
                        confirmLabel={t('toolings.actions.sign_production')}
                        confirmVariant="default"
                        formProps={stepForm('sign-production')}
                    >
                        {({ errors }) => (
                            <div className="mt-4 grid gap-4">
                                <input
                                    type="hidden"
                                    name="pie_signed_at"
                                    value={approvalFor('pi')?.signed_ts ?? ''}
                                />
                                <NoteField errors={errors} />
                                <SignaturePasswordField errors={errors} />
                            </div>
                        )}
                    </ConfirmDialog>
                ) : null;
            default:
                return null;
        }
    };

    const approvalFor = (role: string) =>
        tooling.approvals.find((a) => a.role === role);

    const roleAction: Record<string, string> = {
        prni: 'sign_prni',
        rni: 'sign_rni',
        pi: 'pie_check',
        production: 'sign_production',
    };

    const [dlg, setDlg] = useState<
        'hold' | 'reject' | 'resume' | 'promote' | 'delete' | null
    >(null);
    const dlgState = (name: NonNullable<typeof dlg>) => ({
        open: dlg === name,
        onOpenChange: (o: boolean) => setDlg(o ? name : null),
    });

    const imageFiles = files.filter(
        (f) => !f.is_missing && /\.(png|jpe?g|gif|webp)$/i.test(f.file_name),
    );
    const otherFiles = files.filter(
        (f) => !f.is_missing && !/\.(png|jpe?g|gif|webp)$/i.test(f.file_name),
    );

    const stepTitle: Record<string, string> = {
        prni: 'PRNI',
        rni: 'RNI',
        pi: 'PIE',
        production: 'Production',
    };
    const firstOpen = TOOLING_ROLES.find((r) => !approvalFor(r)?.approved);
    const frozen = ['Revisi / Hold', 'Ditolak'].includes(tooling.status);
    const pieOnHold =
        can.resume &&
        Boolean(approvalFor('pi')?.approved) &&
        !approvalFor('production')?.approved;

    const hasMore =
        can.resume ||
        can.hold ||
        can.reject ||
        (canCreateAssessment && !validationCase) ||
        can.delete;

    return (
        <>
            <Head title={title} />

            <div className="mx-auto max-w-7xl space-y-5 p-4">
                {/* Header: identity on the left, one tidy toolbar on the right */}
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="min-w-0 space-y-2">
                        <Heading
                            title={`${title} · ${tooling.product_name}`}
                            description={`${tooling.doc_code} · ${tooling.submitted_by_name || '-'}${tooling.submitted_at ? ` · ${tooling.submitted_at}` : ''}`}
                        />
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge
                                variant="outline"
                                className={toolingStatusClassName(
                                    tooling.status,
                                )}
                            >
                                {toolingStatusLabel(t, tooling.status)}
                            </Badge>
                            <Badge variant="outline">
                                {toolingSampleStatusLabel(
                                    t,
                                    tooling.sample_status,
                                )}
                            </Badge>
                            {tooling.is_critical && (
                                <Badge
                                    variant="outline"
                                    className="border-red-300 text-red-700 dark:text-red-300"
                                >
                                    {t('toolings.critical')}
                                </Badge>
                            )}
                            {tooling.is_late && (
                                <Badge
                                    variant="outline"
                                    className="border-red-300 text-red-700 dark:text-red-300"
                                >
                                    <AlertTriangle className="size-3" />
                                    {t('toolings.late')}
                                </Badge>
                            )}
                        </div>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button variant="ghost" asChild>
                            <Link href={toolingsIndex().url}>
                                <ArrowLeft />
                                {t('toolings.back')}
                            </Link>
                        </Button>
                        {can.update && (
                            <Button variant="outline" asChild>
                                <Link href={edit(tooling.id).url}>
                                    <Pencil />
                                    {t('toolings.edit')}
                                </Link>
                            </Button>
                        )}
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button variant="outline">
                                    <FileDown />
                                    {t('toolings.show.export')}
                                    <ChevronDown className="size-4 opacity-60" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                                <DropdownMenuItem asChild>
                                    <a
                                        href={pdf(tooling.id).url}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <FileDown />
                                        {t('toolings.report.pdf')}
                                    </a>
                                </DropdownMenuItem>
                                <DropdownMenuItem asChild>
                                    <a href={word(tooling.id).url}>
                                        <FileText />
                                        {t('toolings.report.word')}
                                    </a>
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                        {can.promote && (
                            <Button onClick={() => setDlg('promote')}>
                                <FolderPlus />
                                {t('toolings.show.promote')}
                            </Button>
                        )}
                        {hasMore && (
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button
                                        variant="outline"
                                        size="icon"
                                        aria-label={t('toolings.show.more')}
                                    >
                                        <MoreHorizontal />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    {canCreateAssessment && !validationCase && (
                                        <DropdownMenuItem asChild>
                                            <Link
                                                href={`${assessmentsIndex().url}?from_tooling=${tooling.id}`}
                                            >
                                                <ClipboardPlus />
                                                {t(
                                                    'assessment.from_source.button',
                                                )}
                                            </Link>
                                        </DropdownMenuItem>
                                    )}
                                    {can.resume && (
                                        <DropdownMenuItem
                                            onSelect={() => setDlg('resume')}
                                        >
                                            <Play />
                                            {t('toolings.show.resume')}
                                        </DropdownMenuItem>
                                    )}
                                    {can.hold && (
                                        <DropdownMenuItem
                                            onSelect={() => setDlg('hold')}
                                        >
                                            <Pause />
                                            {t('toolings.show.hold')}
                                        </DropdownMenuItem>
                                    )}
                                    {(can.reject || can.delete) && (
                                        <DropdownMenuSeparator />
                                    )}
                                    {can.reject && (
                                        <DropdownMenuItem
                                            variant="destructive"
                                            onSelect={() => setDlg('reject')}
                                        >
                                            <XCircle />
                                            {t('toolings.show.reject')}
                                        </DropdownMenuItem>
                                    )}
                                    {can.delete && (
                                        <DropdownMenuItem
                                            variant="destructive"
                                            onSelect={() => setDlg('delete')}
                                        >
                                            <Trash2 />
                                            {t('toolings.delete')}
                                        </DropdownMenuItem>
                                    )}
                                </DropdownMenuContent>
                            </DropdownMenu>
                        )}
                    </div>
                </div>

                {/* Progress + what is expected from me */}
                <Card>
                    <CardContent className="space-y-4 p-4">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="text-sm font-semibold">
                                {t('toolings.show.progress')}
                            </h2>
                            {tooling.due_date && (
                                <span className="text-xs text-muted-foreground">
                                    {t('toolings.show.sla_target')}:{' '}
                                    <span className="font-medium text-foreground">
                                        {tooling.due_date}
                                    </span>
                                </span>
                            )}
                        </div>
                        <ol className="grid gap-2 sm:grid-cols-5">
                            {TOOLING_ROLES.map((role, i) => {
                                const a = approvalFor(role);
                                const done = a?.approved ?? false;
                                const active =
                                    !frozen &&
                                    !done &&
                                    firstOpen === role &&
                                    tooling.status !== 'Approved';

                                return (
                                    <li
                                        key={role}
                                        className={cn(
                                            'flex items-center gap-3 rounded-lg border px-3 py-2',
                                            done &&
                                                'border-emerald-300 bg-emerald-50/60 dark:border-emerald-800 dark:bg-emerald-950/30',
                                            active &&
                                                'border-brand/50 bg-brand/5',
                                        )}
                                    >
                                        <span
                                            className={cn(
                                                'flex size-6 shrink-0 items-center justify-center rounded-full border text-xs font-semibold',
                                                done &&
                                                    'border-emerald-600 bg-emerald-600 text-white',
                                                active &&
                                                    'border-brand bg-brand text-white',
                                            )}
                                        >
                                            {done ? (
                                                <Check className="size-3.5" />
                                            ) : (
                                                i + 1
                                            )}
                                        </span>
                                        <span className="min-w-0 text-xs">
                                            <span className="block font-semibold">
                                                {stepTitle[role]}
                                            </span>
                                            <span className="block truncate text-muted-foreground">
                                                {done
                                                    ? a?.signer_name || '✓'
                                                    : active
                                                      ? t(
                                                            'toolings.show.in_turn',
                                                        )
                                                      : '-'}
                                            </span>
                                        </span>
                                    </li>
                                );
                            })}
                            <li
                                className={cn(
                                    'flex items-center gap-3 rounded-lg border px-3 py-2',
                                    tooling.status === 'Approved' &&
                                        'border-emerald-300 bg-emerald-50/60 dark:border-emerald-800 dark:bg-emerald-950/30',
                                )}
                            >
                                <span
                                    className={cn(
                                        'flex size-6 shrink-0 items-center justify-center rounded-full border text-xs font-semibold',
                                        tooling.status === 'Approved' &&
                                            'border-emerald-600 bg-emerald-600 text-white',
                                    )}
                                >
                                    {tooling.status === 'Approved' ? (
                                        <Check className="size-3.5" />
                                    ) : (
                                        5
                                    )}
                                </span>
                                <span className="text-xs font-semibold">
                                    {toolingStatusLabel(t, 'Approved')}
                                </span>
                            </li>
                        </ol>

                        <div
                            className={cn(
                                'flex flex-wrap items-center justify-between gap-3 rounded-lg border px-4 py-3 text-sm',
                                tooling.my_action
                                    ? 'border-brand/40 bg-brand/5'
                                    : 'bg-muted/40',
                            )}
                        >
                            <div className="min-w-0">
                                {tooling.my_action ? (
                                    <>
                                        <div className="font-medium">
                                            {t(
                                                `toolings.action_hint.${tooling.my_action}`,
                                            )}
                                        </div>
                                        <div className="text-muted-foreground">
                                            {t(
                                                `toolings.bottleneck.${tooling.bottleneck}`,
                                            )}
                                        </div>
                                    </>
                                ) : (
                                    <>
                                        <div className="text-xs font-medium text-muted-foreground">
                                            {t('toolings.show.waiting_on')}
                                        </div>
                                        <div>
                                            {t(
                                                `toolings.bottleneck.${tooling.bottleneck}`,
                                            )}
                                        </div>
                                        {tooling.status_reason && (
                                            <div className="mt-1 whitespace-pre-line text-muted-foreground">
                                                {t(
                                                    'toolings.show.status_reason',
                                                )}
                                                : {tooling.status_reason}
                                            </div>
                                        )}
                                    </>
                                )}
                            </div>
                            {tooling.my_action &&
                                stepButton(tooling.my_action, true)}
                        </div>

                        {(validationCase || project) && (
                            <div className="flex flex-wrap gap-x-6 gap-y-1 text-sm">
                                {validationCase && (
                                    <span>
                                        {t('assessment.improvement.case_label')}
                                        :{' '}
                                        <Link
                                            href={
                                                journeyShow(validationCase.id)
                                                    .url
                                            }
                                            className="font-medium underline underline-offset-2"
                                        >
                                            {validationCase.case_no}
                                        </Link>
                                    </span>
                                )}
                                {project && (
                                    <span>
                                        {t('toolings.show.project_link')}:{' '}
                                        <Link
                                            href={projectShow(project.id).url}
                                            className="font-medium underline underline-offset-2"
                                        >
                                            {project.code
                                                ? `${project.code} · ${project.name}`
                                                : project.name}
                                        </Link>
                                    </span>
                                )}
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* The form itself, laid out like the paper FR.PRNI.002.00 */}
                <Card className="overflow-hidden py-0">
                    <div className="grid grid-cols-[auto_1fr_auto] items-center gap-4 border-b px-5 py-4">
                        <div className="leading-none">
                            <div className="text-2xl font-black tracking-[0.25em]">
                                COSMAX
                            </div>
                            <div className="mt-1 text-[9px] tracking-[0.2em] text-muted-foreground">
                                THE SCIENCE OF KOREAN BEAUTY
                            </div>
                        </div>
                        <h2 className="text-center text-lg font-extrabold">
                            Packaging Proposal to Production Check
                        </h2>
                        <span className="rounded-md border px-2 py-1 text-xs font-semibold">
                            {tooling.doc_code}
                        </span>
                    </div>
                    <div className="space-y-1 border-b bg-muted/30 px-5 py-3">
                        <div className="font-bold underline underline-offset-4">
                            {t('toolings.show.npd_number')} : {tooling.npd_no}
                        </div>
                        <div className="grid max-w-md grid-cols-[9rem_1fr] text-sm">
                            <span className="text-muted-foreground">
                                {t('toolings.fields.request_date')}
                            </span>
                            <span>: {tooling.request_date ?? '-'}</span>
                            <span className="text-muted-foreground">
                                {t('toolings.fields.requested_by_name')}
                            </span>
                            <span>: {tooling.requested_by_name || '-'}</span>
                        </div>
                    </div>

                    <SheetSection band="PACK · RNI" tone="bg-sky-600">
                        <SheetRow
                            n={1}
                            label={t('toolings.fields.client_code')}
                            value={
                                tooling.client_name
                                    ? `${tooling.client_code} · ${tooling.client_name}`
                                    : tooling.client_code
                            }
                        />
                        <SheetRow
                            n={2}
                            label={t('customer_brand.brand')}
                            value={tooling.brand}
                        />
                        <SheetRow
                            n={3}
                            label={t('toolings.fields.product_name')}
                            value={tooling.product_name}
                        />
                        <SheetRow
                            n={4}
                            label={t('toolings.fields.marketing')}
                            value={tooling.marketing}
                        />
                        <SheetRow
                            n={5}
                            label={t('toolings.fields.packdev')}
                            value={tooling.packdev}
                        />
                        <SheetRow
                            n={6}
                            label={t('toolings.fields.product_type')}
                            value={
                                <span className="flex flex-wrap gap-2">
                                    {['skin_care', 'make_up'].map((pt) => (
                                        <Choice
                                            key={pt}
                                            active={tooling.product_type === pt}
                                        >
                                            {toolingProductTypeLabel(t, pt)}
                                        </Choice>
                                    ))}
                                    {!['skin_care', 'make_up'].includes(
                                        tooling.product_type,
                                    ) &&
                                        tooling.product_type && (
                                            <Choice active>
                                                {toolingProductTypeLabel(
                                                    t,
                                                    tooling.product_type,
                                                )}
                                            </Choice>
                                        )}
                                </span>
                            }
                        />
                        <SheetRow
                            n={7}
                            label={t('toolings.fields.packaging_type')}
                            value={tooling.packaging_type}
                        />
                        <SheetRow
                            n={8}
                            label={t('toolings.fields.quantity_po')}
                            value={tooling.quantity_po}
                        />
                        <SheetRow
                            n={9}
                            label={t('toolings.fields.launch_date')}
                            value={tooling.launch_date}
                        />
                        <SheetRow
                            n={10}
                            label={t('toolings.fields.dimension_packaging')}
                            value={tooling.dimension_packaging}
                        />
                        <SheetRow
                            n={11}
                            label={t('toolings.fields.material_packaging')}
                            value={tooling.material_packaging}
                        />
                        <SheetRow
                            n={12}
                            label={t('toolings.fields.bom_primary')}
                            value={tooling.bom_primary}
                        />
                        <SheetRow
                            n={13}
                            label={t('toolings.show.ref_pictures')}
                            value={
                                <div className="space-y-3">
                                    {imageFiles.length > 0 && (
                                        <div className="flex flex-wrap gap-3">
                                            {imageFiles.map((f) => (
                                                <FilePreviewLink
                                                    key={f.id}
                                                    url={f.url}
                                                    fileName={f.file_name}
                                                    className="overflow-hidden rounded-lg border bg-muted/30 p-1 transition hover:shadow-md"
                                                >
                                                    <img
                                                        src={f.url}
                                                        alt={f.file_name}
                                                        loading="lazy"
                                                        className="h-40 w-auto max-w-60 rounded object-contain"
                                                    />
                                                </FilePreviewLink>
                                            ))}
                                        </div>
                                    )}
                                    {tooling.pm_ref_detail && (
                                        <p className="whitespace-pre-line">
                                            {tooling.pm_ref_detail}
                                        </p>
                                    )}
                                    {otherFiles.length > 0 && (
                                        <div className="flex flex-wrap gap-2">
                                            {otherFiles.map((f) => {
                                                const isPdf = /\.pdf$/i.test(
                                                    f.file_name,
                                                );

                                                return (
                                                    <div
                                                        key={f.id}
                                                        className="flex items-center gap-2 rounded-lg border bg-card px-2.5 py-1.5 text-xs"
                                                    >
                                                        <span
                                                            className={cn(
                                                                'rounded px-1.5 py-0.5 text-[10px] font-bold',
                                                                isPdf
                                                                    ? 'bg-red-600 text-white'
                                                                    : 'bg-muted',
                                                            )}
                                                        >
                                                            {isPdf
                                                                ? 'PDF'
                                                                : 'FILE'}
                                                        </span>
                                                        <span className="max-w-64 truncate font-medium">
                                                            {f.file_name}
                                                        </span>
                                                        <FilePreviewLink
                                                            url={f.url}
                                                            fileName={
                                                                f.file_name
                                                            }
                                                            className="font-medium underline underline-offset-2"
                                                        >
                                                            {t(
                                                                'toolings.show.open',
                                                            )}
                                                        </FilePreviewLink>
                                                        <a
                                                            href={f.url}
                                                            download={
                                                                f.file_name
                                                            }
                                                            className="text-muted-foreground underline underline-offset-2"
                                                        >
                                                            {t(
                                                                'toolings.show.download',
                                                            )}
                                                        </a>
                                                    </div>
                                                );
                                            })}
                                        </div>
                                    )}
                                    {tooling.links.length > 0 && (
                                        <ul className="space-y-1">
                                            {tooling.links.map((link) => (
                                                <li key={link.url}>
                                                    <a
                                                        href={link.url}
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        className="inline-flex items-center gap-1 break-all underline underline-offset-2"
                                                    >
                                                        <ExternalLink className="size-3.5 shrink-0" />
                                                        {link.title || link.url}
                                                    </a>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                    {imageFiles.length === 0 &&
                                        otherFiles.length === 0 &&
                                        !tooling.pm_ref_detail &&
                                        tooling.links.length === 0 && (
                                            <span className="text-muted-foreground">
                                                -
                                            </span>
                                        )}
                                </div>
                            }
                        />
                    </SheetSection>

                    <SheetSection
                        band="RNI"
                        tone="bg-emerald-600"
                        title={t('toolings.show.section_formula')}
                        action={stepButton('sign_rni', false)}
                    >
                        <SheetRow
                            n={14}
                            label={t('toolings.fields.formula_info')}
                            value={tooling.formula_info}
                            strong
                        />
                        <SheetRow
                            n={15}
                            label={t('toolings.fields.volume_suggest')}
                            value={tooling.volume_suggest}
                            strong
                        />
                    </SheetSection>

                    <SheetSection
                        band="PRODUCTION"
                        tone="bg-amber-600"
                        title={t('toolings.show.section_check')}
                        action={
                            stepButton('pie_check', false) ??
                            stepButton('pie_correct', false)
                        }
                    >
                        {(can.pieCorrect || pieOnHold) && (
                            <p className="border-b bg-amber-50 px-4 py-2 text-xs text-amber-900 dark:bg-amber-950/30 dark:text-amber-200">
                                {t(
                                    pieOnHold
                                        ? 'toolings.show.pie_correct_on_hold'
                                        : 'toolings.show.pie_correct_hint',
                                )}
                            </p>
                        )}
                        {!can.pieCheck &&
                            tooling.status !== 'Approved' &&
                            !approvalFor('pi')?.approved && (
                                <p className="border-b px-4 py-2 text-xs text-muted-foreground">
                                    {t('toolings.show.pie_locked')}
                                </p>
                            )}
                        <SheetRow
                            n={16}
                            label={t('toolings.show.tools_machine')}
                            value={
                                tooling.items.length === 0 ? (
                                    <span className="text-muted-foreground">
                                        {t('toolings.show.no_tools')}
                                    </span>
                                ) : (
                                    <div className="overflow-hidden rounded-lg border">
                                        <Table>
                                            <TableHeader>
                                                <TableRow className="bg-muted/40">
                                                    <TableHead className="w-10">
                                                        #
                                                    </TableHead>
                                                    <TableHead>
                                                        {t(
                                                            'toolings.fields.tool',
                                                        )}
                                                    </TableHead>
                                                    <TableHead>
                                                        {t(
                                                            'toolings.fields.actual',
                                                        )}
                                                    </TableHead>
                                                    <TableHead>
                                                        {t(
                                                            'toolings.fields.tool_status',
                                                        )}
                                                    </TableHead>
                                                </TableRow>
                                            </TableHeader>
                                            <TableBody>
                                                {tooling.items.map(
                                                    (item, i) => (
                                                        <TableRow key={i}>
                                                            <TableCell className="text-muted-foreground">
                                                                {String.fromCharCode(
                                                                    97 + i,
                                                                )}
                                                                .
                                                            </TableCell>
                                                            <TableCell>
                                                                {item.tool ||
                                                                    '-'}
                                                            </TableCell>
                                                            <TableCell>
                                                                {item.actual ||
                                                                    '-'}
                                                            </TableCell>
                                                            <TableCell>
                                                                {item.status ? (
                                                                    <Badge
                                                                        variant="outline"
                                                                        className={toolingToolStatusClassName(
                                                                            item.status,
                                                                        )}
                                                                    >
                                                                        {toolingToolStatusLabel(
                                                                            t,
                                                                            item.status,
                                                                        )}
                                                                    </Badge>
                                                                ) : (
                                                                    '-'
                                                                )}
                                                            </TableCell>
                                                        </TableRow>
                                                    ),
                                                )}
                                            </TableBody>
                                        </Table>
                                    </div>
                                )
                            }
                        />
                        <SheetRow
                            n={17}
                            label={t('toolings.fields.recommended_machine')}
                            value={tooling.recommended_machine}
                            strong
                        />
                        <SheetRow
                            n={18}
                            label={t('toolings.fields.need_invest')}
                            value={
                                <div className="space-y-1.5">
                                    <span className="flex flex-wrap gap-2">
                                        {options.invest_values.map((v) => (
                                            <Choice
                                                key={v}
                                                active={
                                                    tooling.need_invest === v
                                                }
                                            >
                                                {v}
                                            </Choice>
                                        ))}
                                    </span>
                                    {tooling.need_invest_note && (
                                        <p className="whitespace-pre-line text-muted-foreground">
                                            {tooling.need_invest_note}
                                        </p>
                                    )}
                                </div>
                            }
                        />
                        <SheetRow
                            n={19}
                            label={t('toolings.fields.production_note')}
                            value={tooling.production_note}
                        />
                        <SheetRow
                            n={20}
                            label={t('toolings.show.review_production')}
                            value={
                                <span className="flex flex-wrap gap-2">
                                    {options.risk_levels.map((r) => (
                                        <Choice
                                            key={r}
                                            active={tooling.risk_level === r}
                                            className={
                                                tooling.risk_level === r
                                                    ? toolingRiskClassName(r)
                                                    : undefined
                                            }
                                        >
                                            {toolingRiskLabel(t, r)}
                                        </Choice>
                                    ))}
                                </span>
                            }
                        />
                        <SheetRow
                            n={21}
                            label={t('toolings.fields.pi_owner')}
                            value={tooling.pi_owner_name}
                        />
                    </SheetSection>

                    {/* Signatures */}
                    <div className="border-t bg-muted/30 p-5">
                        <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <h3 className="text-sm font-semibold">
                                {t('toolings.show.section_approvals')}
                            </h3>
                            {can.assign && candidates && (
                                <ConfirmDialog
                                    trigger={
                                        <Button variant="outline" size="sm">
                                            {t('toolings.assign.button')}
                                        </Button>
                                    }
                                    title={t('toolings.assign.title')}
                                    description={t('toolings.assign.button')}
                                    confirmLabel={t('toolings.assign.save')}
                                    confirmVariant="default"
                                    formProps={stepForm('assign')}
                                >
                                    {({ errors }) => (
                                        <AssignSignersFields
                                            roles={TOOLING_ROLES}
                                            candidates={candidates}
                                            assigned={Object.fromEntries(
                                                tooling.approvals.map((x) => [
                                                    x.role,
                                                    x.assignee_id,
                                                ]),
                                            )}
                                            signed={Object.fromEntries(
                                                tooling.approvals.map((x) => [
                                                    x.role,
                                                    x.approved,
                                                ]),
                                            )}
                                            errors={errors}
                                        />
                                    )}
                                </ConfirmDialog>
                            )}
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            {TOOLING_ROLES.map((role) => {
                                const a = approvalFor(role);
                                const action = roleAction[role];
                                const mayAct =
                                    (role === 'prni' && can.signPrni) ||
                                    (role === 'rni' && can.signRni) ||
                                    (role === 'pi' && can.pieCheck) ||
                                    (role === 'production' &&
                                        can.signProduction);

                                return (
                                    <div
                                        key={role}
                                        className={cn(
                                            'flex flex-col gap-2 rounded-lg border bg-card p-3',
                                            a?.approved &&
                                                'border-emerald-300 dark:border-emerald-800',
                                        )}
                                    >
                                        <div className="flex items-center gap-2 text-sm font-semibold">
                                            {a?.approved ? (
                                                <CheckCircle2 className="size-4 text-emerald-600" />
                                            ) : (
                                                <Circle className="size-4 text-muted-foreground" />
                                            )}
                                            {t(`toolings.roles.${role}`)}
                                        </div>
                                        {a?.approved ? (
                                            <div className="space-y-1 text-xs text-muted-foreground">
                                                <div className="text-sm text-foreground">
                                                    {t(
                                                        'toolings.show.signed_by',
                                                        {
                                                            name:
                                                                a.signer_name ||
                                                                '-',
                                                        },
                                                    )}
                                                </div>
                                                <div>
                                                    {a.signed_at ??
                                                        a.sign_date ??
                                                        ''}
                                                </div>
                                                <div>
                                                    {a.method === 'legacy'
                                                        ? t(
                                                              'toolings.show.signed_legacy',
                                                          )
                                                        : t(
                                                              'toolings.show.signed_with_password',
                                                          )}
                                                    {a.method === 'legacy' &&
                                                        a.signed_by_account &&
                                                        ` · ${t('toolings.show.legacy_account', { account: a.signed_by_account })}`}
                                                </div>
                                                {a.signature_image && (
                                                    <img
                                                        src={a.signature_image}
                                                        alt={a.signer_name}
                                                        className="h-14 max-w-full rounded border bg-white object-contain p-1"
                                                    />
                                                )}
                                                {a.note && (
                                                    <div className="whitespace-pre-line text-foreground">
                                                        {a.note}
                                                    </div>
                                                )}
                                            </div>
                                        ) : (
                                            <div className="space-y-2">
                                                <p className="text-xs text-muted-foreground">
                                                    {t(
                                                        'toolings.show.not_signed',
                                                    )}
                                                </p>
                                                <p className="text-xs">
                                                    {a?.assignee_name
                                                        ? t(
                                                              'toolings.assign.assigned',
                                                              {
                                                                  name: a.assignee_name,
                                                              },
                                                          )
                                                        : t(
                                                              'toolings.assign.anyone_short',
                                                          )}
                                                </p>
                                                {mayAct
                                                    ? stepButton(action, false)
                                                    : a?.self_blocked && (
                                                          <p className="rounded-md border border-amber-300 bg-amber-50 p-2 text-xs text-amber-800 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200">
                                                              {t(
                                                                  'toolings.show.sign_blocked',
                                                              )}
                                                          </p>
                                                      )}
                                            </div>
                                        )}
                                    </div>
                                );
                            })}
                        </div>
                        <p className="mt-3 text-xs text-muted-foreground">
                            {t('toolings.show.sign_hint')}
                        </p>
                    </div>
                </Card>

                <div className="grid gap-5 lg:grid-cols-2">
                    <Card>
                        <CardHeader className="flex-row items-center justify-between gap-2 space-y-0">
                            <CardTitle className="text-base">
                                {t('toolings.show.section_sample')}
                            </CardTitle>
                            <div className="flex flex-wrap gap-2">
                                {stepButton('send_sample', false)}
                                {stepButton('receive_sample', false)}
                            </div>
                        </CardHeader>
                        <CardContent>
                            <dl className="grid gap-4 sm:grid-cols-2">
                                <Detail
                                    label={t('toolings.fields.sample_status')}
                                    value={toolingSampleStatusLabel(
                                        t,
                                        tooling.sample_status,
                                    )}
                                />
                                <Detail
                                    label={t(
                                        'toolings.fields.sample_send_date',
                                    )}
                                    value={tooling.sample_send_date}
                                />
                                <Detail
                                    label={t(
                                        'toolings.fields.sample_send_note',
                                    )}
                                    value={tooling.sample_send_note}
                                    className="sm:col-span-2"
                                />
                                <Detail
                                    label={t(
                                        'toolings.fields.sample_received_date',
                                    )}
                                    value={tooling.sample_received_date}
                                />
                                <Detail
                                    label={t(
                                        'toolings.fields.sample_received_by',
                                    )}
                                    value={tooling.sample_received_by_name}
                                />
                                <Detail
                                    label={t(
                                        'toolings.fields.sample_received_note',
                                    )}
                                    value={tooling.sample_received_note}
                                    className="sm:col-span-2"
                                />
                                <Detail
                                    label={t('toolings.fields.due_date')}
                                    value={tooling.due_date}
                                />
                            </dl>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                {t('toolings.show.section_files')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {files.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    {t('toolings.show.files_empty')}
                                </p>
                            ) : (
                                <ul className="space-y-2 text-sm">
                                    {files.map((f) => (
                                        <li
                                            key={f.id}
                                            className="flex flex-wrap items-center justify-between gap-2 border-b pb-2 last:border-0"
                                        >
                                            <div className="min-w-0">
                                                {f.is_missing ? (
                                                    <span className="text-muted-foreground line-through">
                                                        {f.file_name}
                                                    </span>
                                                ) : (
                                                    <FilePreviewLink
                                                        url={f.url}
                                                        fileName={f.file_name}
                                                        className="inline-flex items-center gap-1 font-medium break-all underline underline-offset-2"
                                                    >
                                                        <Download className="size-3.5 shrink-0" />
                                                        {f.file_name}
                                                    </FilePreviewLink>
                                                )}
                                                <div className="text-xs text-muted-foreground">
                                                    {formatBytes(f.size_bytes)}
                                                    {f.description
                                                        ? ` · ${f.description}`
                                                        : ''}
                                                    {f.uploaded_by_name
                                                        ? ` · ${f.uploaded_by_name}`
                                                        : ''}
                                                    {f.uploaded_at
                                                        ? ` · ${f.uploaded_at}`
                                                        : ''}
                                                </div>
                                            </div>
                                            {can.deleteFile && (
                                                <ConfirmDialog
                                                    trigger={
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            className="text-destructive hover:text-destructive"
                                                            aria-label={t(
                                                                'toolings.delete',
                                                            )}
                                                        >
                                                            <Trash2 className="size-4" />
                                                        </Button>
                                                    }
                                                    title={t('toolings.delete')}
                                                    description={f.file_name}
                                                    confirmLabel={t(
                                                        'toolings.delete',
                                                    )}
                                                    formProps={ToolingFileController.destroy.form(
                                                        {
                                                            tooling: tooling.id,
                                                            file: f.id,
                                                        },
                                                    )}
                                                />
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}

                            {can.attach && (
                                <Form
                                    {...ToolingFileController.store.form(
                                        tooling.id,
                                    )}
                                    options={{ preserveScroll: true }}
                                    resetOnSuccess
                                    className="grid gap-3 border-t pt-4"
                                >
                                    {({ processing, errors }) => (
                                        <>
                                            <StepField
                                                label={`${t('toolings.show.file')} (max ${uploadLimitMb} MB)`}
                                                error={errors.file}
                                            >
                                                <Input
                                                    type="file"
                                                    name="file"
                                                    required
                                                />
                                            </StepField>
                                            <StepField
                                                label={t(
                                                    'toolings.show.description',
                                                )}
                                                error={errors.description}
                                            >
                                                <Input name="description" />
                                            </StepField>
                                            <div className="flex justify-end">
                                                <Button
                                                    type="submit"
                                                    disabled={processing}
                                                >
                                                    <Upload />
                                                    {t('toolings.show.upload')}
                                                </Button>
                                            </div>
                                        </>
                                    )}
                                </Form>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">
                            {t('toolings.show.section_history')}
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        {tooling.history.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('toolings.show.history_empty')}
                            </p>
                        ) : (
                            <ul className="space-y-2 text-sm">
                                {tooling.history.map((h, i) => {
                                    const key = `toolings.history.actions.${h.action}`;
                                    const label = h.code ? t(key) : h.action;

                                    return (
                                        <li
                                            key={`${h.at}-${i}`}
                                            className="border-b pb-2 last:border-0"
                                        >
                                            <div className="flex flex-wrap items-baseline justify-between gap-2">
                                                <span>
                                                    <span className="font-medium">
                                                        {label === key
                                                            ? h.action
                                                            : label}
                                                    </span>
                                                    {h.by && (
                                                        <span className="text-muted-foreground">
                                                            {' '}
                                                            · {h.by}
                                                        </span>
                                                    )}
                                                    {h.status && (
                                                        <span className="text-muted-foreground">
                                                            {' '}
                                                            ·{' '}
                                                            {toolingStatusLabel(
                                                                t,
                                                                h.status,
                                                            )}
                                                        </span>
                                                    )}
                                                </span>
                                                <span className="text-xs text-muted-foreground">
                                                    {h.at}
                                                </span>
                                            </div>
                                            {h.note && (
                                                <p className="mt-1 whitespace-pre-line text-muted-foreground">
                                                    {h.note}
                                                </p>
                                            )}
                                            {h.changes.length > 0 && (
                                                <ul className="mt-1 space-y-0.5 text-xs text-muted-foreground">
                                                    {h.changes.map((c) => (
                                                        <li key={c.field}>
                                                            <span className="font-medium text-foreground">
                                                                {t(
                                                                    `toolings.fields.${c.field}`,
                                                                )}
                                                            </span>
                                                            :{' '}
                                                            <span className="line-through">
                                                                {c.old || '-'}
                                                            </span>{' '}
                                                            → {c.new || '-'}
                                                        </li>
                                                    ))}
                                                </ul>
                                            )}
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </CardContent>
                </Card>
            </div>

            {/* Dialogs opened from the toolbar menus (controlled, so closing the menu doesn't unmount them) */}
            {(['hold', 'reject'] as const).map((step) => (
                <ConfirmDialog
                    key={step}
                    {...dlgState(step)}
                    title={t(`toolings.show.${step}`)}
                    description={t(`toolings.show.${step}_hint`)}
                    confirmLabel={t(`toolings.show.${step}`)}
                    confirmVariant={
                        step === 'reject' ? 'destructive' : 'default'
                    }
                    formProps={stepForm(step)}
                >
                    {({ errors }) => (
                        <div className="mt-4">
                            <StepField
                                label={`${t('toolings.fields.reason')} *`}
                                error={errors.reason}
                            >
                                <AssistedTextarea
                                    name="reason"
                                    rows={3}
                                    required
                                />
                            </StepField>
                        </div>
                    )}
                </ConfirmDialog>
            ))}
            <ConfirmDialog
                {...dlgState('resume')}
                title={t('toolings.show.resume')}
                description={t('toolings.show.resume_hint')}
                confirmLabel={t('toolings.show.resume')}
                confirmVariant="default"
                formProps={stepForm('resume')}
            >
                {({ errors }) => (
                    <div className="mt-4">
                        <NoteField errors={errors} />
                    </div>
                )}
            </ConfirmDialog>
            <ConfirmDialog
                {...dlgState('promote')}
                title={t('toolings.show.promote')}
                description={t('toolings.show.promote_hint')}
                confirmLabel={t('toolings.show.promote')}
                confirmVariant="default"
                formProps={ToolingController.promote.form(tooling.id)}
            >
                {({ errors }) => <InputError message={errors.promote} />}
            </ConfirmDialog>
            <ConfirmDialog
                {...dlgState('delete')}
                title={t('toolings.show.delete_title')}
                description={t('toolings.show.delete_description', {
                    npd: title,
                })}
                confirmLabel={t('toolings.delete')}
                formProps={ToolingController.destroy.form(tooling.id)}
            />
        </>
    );
}

function SheetSection({
    band,
    tone,
    title,
    action,
    children,
}: {
    readonly band: string;
    readonly tone: string;
    readonly title?: string;
    readonly action?: ReactNode;
    readonly children: ReactNode;
}) {
    return (
        <section className="flex border-b">
            <div
                className={cn(
                    'flex w-9 shrink-0 items-center justify-center text-[11px] font-bold tracking-[0.3em] whitespace-nowrap text-white [writing-mode:vertical-rl]',
                    tone,
                )}
            >
                <span className="rotate-180">{band}</span>
            </div>
            <div className="min-w-0 flex-1">
                {(title || action) && (
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b bg-muted/40 px-4 py-2">
                        <h3 className="text-sm font-semibold">{title}</h3>
                        {action}
                    </div>
                )}
                <dl>{children}</dl>
            </div>
        </section>
    );
}

function SheetRow({
    n,
    label,
    value,
    strong,
}: {
    readonly n: number;
    readonly label: string;
    readonly value: ReactNode;
    readonly strong?: boolean;
}) {
    const empty = value === null || value === undefined || value === '';

    return (
        <div className="grid grid-cols-[1.75rem_1fr] gap-x-3 gap-y-1 border-b px-4 py-2.5 last:border-b-0 sm:grid-cols-[1.75rem_13rem_1fr]">
            <span className="flex size-6 items-center justify-center rounded-full bg-muted text-[11px] font-semibold text-muted-foreground">
                {n}
            </span>
            <dt className="text-sm text-muted-foreground sm:pt-0.5">{label}</dt>
            <dd
                className={cn(
                    'col-start-2 min-w-0 text-sm whitespace-pre-line sm:col-start-3',
                    strong && 'font-semibold',
                )}
            >
                {empty ? (
                    <span className="text-muted-foreground">-</span>
                ) : (
                    value
                )}
            </dd>
        </div>
    );
}

function Choice({
    active,
    className,
    children,
}: {
    readonly active: boolean;
    readonly className?: string;
    readonly children: ReactNode;
}) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-md border px-2 py-0.5 text-xs',
                active
                    ? 'border-foreground/40 bg-foreground/5 font-semibold text-foreground'
                    : 'text-muted-foreground',
                className,
            )}
        >
            {active ? (
                <Check className="size-3" />
            ) : (
                <span className="size-3 rounded-sm border" />
            )}
            {children}
        </span>
    );
}
