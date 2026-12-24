import { Form, Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import ValidationFase3Controller from '@/actions/App/Http/Controllers/ValidationFase3Controller';
import ValidationJourneyController from '@/actions/App/Http/Controllers/ValidationJourneyController';
import { AssistedTextarea } from '@/components/assisted-textarea';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { CaseAlignment } from '@/components/validation/case-alignment';
import type {
    CaseClassification,
    ClassificationOptions,
    FgMapping,
} from '@/components/validation/case-alignment';
import { CaseExtras } from '@/components/validation/case-extras';
import type {
    CaseAssessment,
    CaseImprovement,
    CasePlan,
    CaseTooling,
} from '@/components/validation/case-extras';
import { CaseFeedbackLoops } from '@/components/validation/case-feedback-loops';
import type { FeedbackLoop } from '@/components/validation/case-feedback-loops';
import { CaseMixings } from '@/components/validation/case-mixings';
import type { CaseMixing } from '@/components/validation/case-mixings';
import {
    CaseIpcBatches,
    CaseNumbers,
} from '@/components/validation/case-numbers';
import type {
    AvailableNumbers,
    CaseNumbersData,
    IpcData,
} from '@/components/validation/case-numbers';
import type { TimelineEvent } from '@/components/validation/case-timeline';
import { CaseTimeline } from '@/components/validation/case-timeline';
import type { ThreadEntry } from '@/components/validation/journey-comments';
import { JourneyComments } from '@/components/validation/journey-comments';
import { JourneyDocumentsCard } from '@/components/validation/journey-documents-card';
import type { JourneyDocumentRow } from '@/components/validation/journey-documents-card';
import { JourneyStages } from '@/components/validation/journey-stages';
import type {
    JourneyStage,
    TabKey,
} from '@/components/validation/journey-stages';
import { RiskAssessmentPanel } from '@/components/validation/risk-assessment-panel';
import type { RiskAssessmentData } from '@/components/validation/risk-assessment-panel';
import { useTranslation } from '@/hooks/use-translation';
import {
    journeyResultClassName,
    journeyResultLabel,
    journeyTypeLabel,
} from '@/lib/journey';
import {
    trialStatusBadgeClassName,
    trialStatusLabel,
} from '@/lib/trial-status';
import { cn } from '@/lib/utils';
import { QcoFormPanel } from '@/pages/validation/qco-forms/form';
import type { QcoPanelProps } from '@/pages/validation/qco-forms/form';
import { index as journeyIndex } from '@/routes/journey';
import { show as projectShow } from '@/routes/projects';
import { create as trialCreate } from '@/routes/trials';
import { show as reportShow } from '@/routes/trials/report';

type Attempt = {
    attempt_no: number;
    id: number;
    trial_code: string;
    status: string;
    validation_date: string | null;
    created_at: string | null;
    decided_at: string | null;
    revision_no: number;
    pending_with: string | null;
    creator: string | null;
    result: string;
    has_not_ok: boolean;
    client_approved: boolean;
    client_decision: string | null;
    client_decided_by: string | null;
    report_status: string;
    needs_five_w: boolean;
    reason: {
        category: string;
        detail: string;
        five_w: Record<string, string> | null;
    } | null;
    client_approval_note: string | null;
    pm_ready_date: string | null;
    bulk_ready_date: string | null;
    dates_defaulted: boolean;
    lead_time_days: number | null;
    fg_snapshot_stale: boolean;
    line_config: string | null;
    can_view: boolean;
};

type PageProps = {
    stages: JourneyStage[];
    riskAssessment: RiskAssessmentData;
    case: {
        id: number;
        case_no: string;
        journey_no: string;
        case_type: string;
        created_at: string | null;
        product_name: string;
        finish_good_code: string | null;
    };
    summary: {
        total: number;
        counts: Record<string, number>;
        last_result: string | null;
        avg_lead_time_days: number | null;
        lead_time_samples: number;
        first_trial_date: string | null;
    };
    attempts: Attempt[];
    projects: {
        id: number;
        code: string;
        name: string;
        status: string;
        progress: number;
    }[];
    canRecordClientApproval: boolean;
    assessment: CaseAssessment | null;
    improvements: CaseImprovement[];
    availableImprovements: { id: number; label: string }[];
    canEditAssessment: boolean;
    toolings: CaseTooling[];
    availableToolings: { id: number; label: string }[];
    plans: CasePlan[];
    canCreateTrial: boolean;
    canManageCase: boolean;
    qcoPanel: Omit<QcoPanelProps, 'section' | 'embedded'> | null;
    journeyDocuments: JourneyDocumentRow[];
    canUploadDocuments: boolean;
    thread: ThreadEntry[];
    canComment: boolean;
    numbers: CaseNumbersData;
    availableNumbers: AvailableNumbers;
    canLinkNumbers: { qco: boolean; im: boolean };
    ipc: IpcData;
    timeline: TimelineEvent[];
    feedbackLoops: FeedbackLoop[];
    loopCandidates: Record<string, Record<string, string>> | null;
    aiEnabled: boolean;
    canManageLoops: boolean;
    mixings: CaseMixing[];
    canCreateMixing: boolean;
    classification: CaseClassification;
    classificationOptions: ClassificationOptions;
    canClassify: boolean;
    cohort: string;
    cohortCutoff: string;
    fgMapping: FgMapping;
    canVerifyFg: boolean;
    caseStatus: { status: string; manual: boolean; note: string };
    caseStatusOptions: string[];
    canSetStatus: boolean;
    canRecordReason: boolean;
    reasonCategories: string[];
};

function ClientApprovalDialog({
    caseId,
    attempt,
    open,
    onOpenChange,
}: {
    caseId: number;
    attempt: Attempt;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const { t } = useTranslation();

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {t('journey.client.title')} · {attempt.trial_code}
                    </DialogTitle>
                </DialogHeader>
                <Form
                    {...ValidationJourneyController.clientApproval.form({
                        case: caseId,
                        trial: attempt.id,
                    })}
                    options={{ preserveScroll: true }}
                    onSuccess={() => onOpenChange(false)}
                    className="space-y-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="client-decision">
                                    {t('journey.client.decision')}
                                </Label>
                                <select
                                    id="client-decision"
                                    name="decision"
                                    defaultValue={
                                        attempt.client_decision ?? 'OK'
                                    }
                                    className="h-9 rounded-md border bg-transparent px-3 text-sm"
                                >
                                    <option value="OK">
                                        {t('journey.client.decision_ok')}
                                    </option>
                                    <option value="NOT OK">
                                        {t('journey.client.decision_not_ok')}
                                    </option>
                                    <option value="clear">
                                        {t('journey.client.decision_clear')}
                                    </option>
                                </select>
                                <InputError message={errors.decision} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="client-note">
                                    {t('journey.client.note')}
                                </Label>
                                <AssistedTextarea
                                    id="client-note"
                                    name="note"
                                    rows={3}
                                    defaultValue={
                                        attempt.client_approval_note ?? ''
                                    }
                                />
                                <p className="text-xs text-muted-foreground">
                                    {t('journey.client.evidence_hint')}
                                </p>
                                <InputError message={errors.note} />
                            </div>
                            <DialogFooter>
                                <Button type="submit" disabled={processing}>
                                    {t('journey.client.save')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

const FIVE_W = ['what', 'why', 'who', 'when', 'where'] as const;

function ReasonDialog({
    caseId,
    attempt,
    categories,
    onClose,
}: {
    caseId: number;
    attempt: Attempt;
    categories: string[];
    onClose: () => void;
}) {
    const { t } = useTranslation();

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {t('journey.reason.title')} · {attempt.trial_code}
                    </DialogTitle>
                </DialogHeader>
                <Form
                    {...ValidationFase3Controller.reason.form({
                        case: caseId,
                        trial: attempt.id,
                    })}
                    options={{ preserveScroll: true }}
                    onSuccess={onClose}
                    className="space-y-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="reason-category">
                                    {t('journey.reason.category')}
                                </Label>
                                <select
                                    id="reason-category"
                                    name="category"
                                    defaultValue={
                                        attempt.reason?.category ??
                                        categories[0]
                                    }
                                    className="h-9 rounded-md border bg-transparent px-3 text-sm"
                                >
                                    {categories.map((c) => (
                                        <option key={c} value={c}>
                                            {t(
                                                `journey.reason.categories.${c}`,
                                            )}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.category} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="reason-detail">
                                    {t('journey.reason.detail')}
                                </Label>
                                <AssistedTextarea
                                    id="reason-detail"
                                    name="detail"
                                    rows={2}
                                    defaultValue={attempt.reason?.detail ?? ''}
                                />
                                <InputError message={errors.detail} />
                            </div>
                            <div className="space-y-2">
                                <p className="text-sm font-medium">
                                    {t('journey.reason.five_w')}
                                    {attempt.needs_five_w
                                        ? ` (${t('journey.reason.required')})`
                                        : ''}
                                </p>
                                {FIVE_W.map((key) => (
                                    <div key={key} className="grid gap-1">
                                        <Label htmlFor={`five-w-${key}`}>
                                            {t(`journey.reason.w.${key}`)}
                                        </Label>
                                        <AssistedTextarea
                                            id={`five-w-${key}`}
                                            name={`five_w[${key}]`}
                                            rows={1}
                                            defaultValue={
                                                attempt.reason?.five_w?.[key] ??
                                                ''
                                            }
                                        />
                                        <InputError
                                            message={errors[`five_w.${key}`]}
                                        />
                                    </div>
                                ))}
                            </div>
                            <DialogFooter>
                                <Button type="submit" disabled={processing}>
                                    {t('journey.client.save')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function CaseStatusBar({
    caseId,
    status,
    options,
    canSet,
}: {
    caseId: number;
    status: PageProps['caseStatus'];
    options: string[];
    canSet: boolean;
}) {
    const { t } = useTranslation();

    return (
        <div className="flex flex-wrap items-center gap-3 text-sm">
            <span className="text-muted-foreground">
                {t('journey.case_status.label')}
            </span>
            <Badge variant="secondary">
                {t(`journey.case_status.${status.status}`)}
            </Badge>
            {status.note && (
                <span className="text-muted-foreground">{status.note}</span>
            )}
            {canSet && (
                <Form
                    {...ValidationFase3Controller.status.form({ case: caseId })}
                    options={{ preserveScroll: true }}
                    className="flex items-center gap-2"
                >
                    {({ processing }) => (
                        <>
                            <select
                                name="status"
                                defaultValue={
                                    status.manual ? status.status : ''
                                }
                                className="h-8 rounded-md border bg-transparent px-2 text-xs"
                            >
                                <option value="">
                                    {t('journey.case_status.auto')}
                                </option>
                                {options.map((o) => (
                                    <option key={o} value={o}>
                                        {t(`journey.case_status.${o}`)}
                                    </option>
                                ))}
                            </select>
                            <input
                                name="note"
                                defaultValue={status.note}
                                placeholder={t('journey.case_status.note')}
                                className="h-8 rounded-md border bg-transparent px-2 text-xs"
                            />
                            <Button
                                size="sm"
                                variant="outline"
                                disabled={processing}
                            >
                                {t('journey.client.save')}
                            </Button>
                        </>
                    )}
                </Form>
            )}
        </div>
    );
}

const TAB_KEYS: TabKey[] = [
    'overview',
    'qco',
    'trial',
    'im',
    'ipc',
    'surveillance',
];

/**
 * `?tab=` wins (an old `confirmation` link now lands on the merged QCO tab);
 * otherwise the Journey opens on its Overview.
 */
function initialTab(url: string): TabKey {
    const asked = new URLSearchParams(url.split('?')[1] ?? '').get('tab');

    if (asked === 'confirmation') {
        return 'qco';
    }

    if (asked && (TAB_KEYS as string[]).includes(asked)) {
        return asked as TabKey;
    }

    return 'overview';
}

export default function JourneyShow({
    stages,
    riskAssessment,
    case: caseData,
    summary,
    attempts,
    projects,
    canRecordClientApproval,
    assessment,
    improvements,
    availableImprovements,
    canEditAssessment,
    toolings,
    availableToolings,
    plans,
    canCreateTrial,
    canManageCase,
    qcoPanel,
    journeyDocuments,
    canUploadDocuments,
    thread,
    canComment,
    numbers,
    availableNumbers,
    canLinkNumbers,
    ipc,
    timeline,
    feedbackLoops,
    loopCandidates,
    aiEnabled,
    canManageLoops,
    mixings,
    canCreateMixing,
    classification,
    classificationOptions,
    canClassify,
    cohort,
    cohortCutoff,
    fgMapping,
    canVerifyFg,
    caseStatus,
    caseStatusOptions,
    canSetStatus,
    canRecordReason,
    reasonCategories,
}: PageProps) {
    const { t, formatDateOnly } = useTranslation();
    const [editing, setEditing] = useState<Attempt | null>(null);
    const [reasoning, setReasoning] = useState<Attempt | null>(null);
    const { url } = usePage();
    const [tab, setTab] = useState<TabKey>(() => initialTab(url));
    const [qcoTab, setQcoTab] = useState<'documents' | 'form' | 'risk'>(
        'documents',
    );

    function selectTab(key: TabKey) {
        setTab(key);
        const next = new URL(window.location.href);
        next.searchParams.set('tab', key);
        window.history.replaceState(window.history.state, '', next);
    }

    const breakdown = Object.entries(summary.counts)
        .map(([result, count]) => `${count} ${journeyResultLabel(t, result)}`)
        .join(', ');

    return (
        <>
            <Head title={caseData.journey_no} />

            <div className="space-y-6 p-4">
                <CaseStatusBar
                    caseId={caseData.id}
                    status={caseStatus}
                    options={caseStatusOptions}
                    canSet={canSetStatus}
                />
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title={`${caseData.journey_no} · ${caseData.product_name}`}
                        description={[
                            journeyTypeLabel(t, caseData.case_type),
                            `${t('journey.columns.fg')}: ${caseData.finish_good_code ?? '-'}`,
                            caseData.journey_no !== caseData.case_no
                                ? `${t('journey.old_number')}: ${caseData.case_no}`
                                : null,
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    />
                    <div className="flex flex-wrap items-center justify-end gap-2">
                        <span className="text-xs text-muted-foreground">
                            {t('journey.pdf.label')}
                        </span>
                        {(['id', 'en', 'ko'] as const).map((locale) => (
                            <Button
                                key={locale}
                                asChild
                                variant="outline"
                                size="sm"
                            >
                                <a
                                    href={`/journey/${caseData.id}/pdf?locale=${locale}`}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    {t(`journey.pdf.${locale}`)}
                                </a>
                            </Button>
                        ))}
                    </div>
                    {canCreateTrial && (
                        <Button asChild>
                            <Link
                                href={
                                    trialCreate({
                                        query: { case: caseData.id },
                                    }).url
                                }
                            >
                                {t('assessment.trial_from_case.button')}
                            </Link>
                        </Button>
                    )}
                </div>

                <JourneyStages
                    stages={stages}
                    active={tab}
                    onSelect={selectTab}
                />

                {tab === 'overview' && (
                    <div className="space-y-6">
                        <CaseAlignment
                            caseId={caseData.id}
                            classification={classification}
                            options={classificationOptions}
                            canClassify={canClassify}
                            cohort={cohort}
                            cohortCutoff={cohortCutoff}
                            fgMapping={fgMapping}
                            canVerifyFg={canVerifyFg}
                        />

                        <div className="grid gap-4 lg:grid-cols-2">
                            <CaseExtras
                                caseId={caseData.id}
                                assessment={assessment}
                                improvements={improvements}
                                availableImprovements={availableImprovements}
                                canEditAssessment={canEditAssessment}
                                toolings={toolings}
                                availableToolings={availableToolings}
                                plans={plans}
                                canManageCase={canManageCase}
                            />
                            <Card>
                                <CardHeader>
                                    <CardTitle>
                                        {t('journey.projects.title')}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-2 text-sm">
                                    {projects.map((project) => (
                                        <p key={project.id}>
                                            <Link
                                                href={
                                                    projectShow(project.id).url
                                                }
                                                className="text-primary underline-offset-4 hover:underline"
                                            >
                                                {project.code}
                                            </Link>
                                            {' · '}
                                            {project.name} · {project.progress}%
                                        </p>
                                    ))}
                                    {projects.length === 0 && (
                                        <p className="text-muted-foreground">
                                            {t('journey.projects.empty')}
                                        </p>
                                    )}
                                </CardContent>
                            </Card>
                        </div>

                        <JourneyComments
                            caseId={caseData.id}
                            thread={thread}
                            canComment={canComment}
                        />

                        <CaseTimeline events={timeline} />
                    </div>
                )}

                {tab === 'qco' && (
                    <div className="space-y-4">
                        <div
                            role="tablist"
                            className="inline-flex flex-wrap rounded-xl border bg-muted/40 p-1"
                        >
                            {(['documents', 'form', 'risk'] as const).map(
                                (key) => (
                                    <button
                                        key={key}
                                        type="button"
                                        role="tab"
                                        aria-selected={qcoTab === key}
                                        onClick={() => setQcoTab(key)}
                                        className={cn(
                                            'flex items-center gap-2 rounded-lg px-4 py-1.5 text-sm font-medium transition-colors',
                                            qcoTab === key
                                                ? 'bg-background text-foreground shadow-sm'
                                                : 'text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        {t(`journey.qco_tabs.${key}`)}
                                        {key === 'documents' &&
                                            journeyDocuments.length > 0 && (
                                                <span className="rounded-full bg-muted px-1.5 text-xs tabular-nums">
                                                    {journeyDocuments.length}
                                                </span>
                                            )}
                                        {key === 'risk' &&
                                            'waiting_me' in riskAssessment &&
                                            (riskAssessment.waiting_me
                                                ?.length ?? 0) > 0 && (
                                                <span className="size-2 rounded-full bg-brand" />
                                            )}
                                    </button>
                                ),
                            )}
                        </div>

                        {qcoTab === 'documents' && (
                            <JourneyDocumentsCard
                                caseId={caseData.id}
                                documents={journeyDocuments}
                                canUpload={canUploadDocuments}
                            />
                        )}

                        {qcoTab === 'form' &&
                            (qcoPanel ? (
                                <QcoFormPanel
                                    key={`qco-${qcoPanel.form?.id}`}
                                    {...qcoPanel}
                                    section="all"
                                    embedded
                                />
                            ) : (
                                <Card>
                                    <CardContent className="pt-6 text-sm text-muted-foreground">
                                        {t('journey.no_qco_form')}
                                    </CardContent>
                                </Card>
                            ))}

                        {qcoTab === 'risk' && (
                            <RiskAssessmentPanel
                                caseId={caseData.id}
                                risk={riskAssessment}
                                aiEnabled={aiEnabled}
                            />
                        )}
                    </div>
                )}

                {tab === 'trial' && (
                    <div className="space-y-6">
                        <div className="grid gap-4 lg:grid-cols-5">
                            <Card className="lg:col-span-2">
                                <CardHeader>
                                    <CardTitle>
                                        {summary.total > 0
                                            ? t('journey.summary.attempts', {
                                                  count: summary.total,
                                              })
                                            : t('journey.summary.none')}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="grid gap-4 text-sm sm:grid-cols-2">
                                    <div>
                                        <p className="text-muted-foreground">
                                            {t('journey.summary.last_result')}
                                        </p>
                                        {summary.last_result ? (
                                            <Badge
                                                variant="secondary"
                                                className={journeyResultClassName(
                                                    summary.last_result,
                                                )}
                                            >
                                                {journeyResultLabel(
                                                    t,
                                                    summary.last_result,
                                                )}
                                            </Badge>
                                        ) : (
                                            '-'
                                        )}
                                    </div>
                                    <div>
                                        <p className="text-muted-foreground">
                                            {t('journey.summary.breakdown')}
                                        </p>
                                        <p>{breakdown || '-'}</p>
                                    </div>
                                    <div>
                                        <p className="text-muted-foreground">
                                            {t('journey.summary.lead_time')}
                                        </p>
                                        <p>
                                            {summary.avg_lead_time_days === null
                                                ? t(
                                                      'journey.summary.lead_time_none',
                                                  )
                                                : t(
                                                      'journey.summary.lead_time_value',
                                                      {
                                                          days: summary.avg_lead_time_days,
                                                          samples:
                                                              summary.lead_time_samples,
                                                      },
                                                  )}
                                        </p>
                                    </div>
                                    <div>
                                        <p className="text-muted-foreground">
                                            {t('journey.summary.first_trial')}
                                        </p>
                                        <p>
                                            {formatDateOnly(
                                                summary.first_trial_date,
                                            )}
                                        </p>
                                    </div>
                                </CardContent>
                            </Card>

                            <Card className="lg:col-span-3">
                                <CardHeader>
                                    <CardTitle>
                                        {t('journey.attempt.timeline')}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <ol className="space-y-4 border-l pl-6">
                                        {attempts.map((attempt) => (
                                            <li
                                                key={attempt.id}
                                                className="relative"
                                            >
                                                <span className="absolute top-1.5 -left-[1.9rem] size-3 rounded-full bg-brand" />
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="font-medium">
                                                        {t(
                                                            'journey.attempt.title',
                                                            {
                                                                no: attempt.attempt_no,
                                                            },
                                                        )}
                                                    </span>
                                                    <Badge
                                                        variant="secondary"
                                                        className={journeyResultClassName(
                                                            attempt.result,
                                                        )}
                                                    >
                                                        {journeyResultLabel(
                                                            t,
                                                            attempt.result,
                                                        )}
                                                    </Badge>
                                                    <Badge
                                                        variant="secondary"
                                                        className={trialStatusBadgeClassName(
                                                            attempt.status,
                                                            null,
                                                        )}
                                                    >
                                                        {trialStatusLabel(
                                                            t,
                                                            attempt.status,
                                                        )}
                                                    </Badge>
                                                    {attempt.revision_no >
                                                        0 && (
                                                        <span className="text-xs text-muted-foreground">
                                                            {t(
                                                                'journey.attempt.revision',
                                                                {
                                                                    no: attempt.revision_no,
                                                                },
                                                            )}
                                                        </span>
                                                    )}
                                                </div>
                                                <div className="mt-1 space-y-0.5 text-sm text-muted-foreground">
                                                    <p>
                                                        {attempt.can_view ? (
                                                            <Link
                                                                href={
                                                                    reportShow(
                                                                        attempt.id,
                                                                    ).url
                                                                }
                                                                className="text-primary underline-offset-4 hover:underline"
                                                            >
                                                                {
                                                                    attempt.trial_code
                                                                }
                                                            </Link>
                                                        ) : (
                                                            <span
                                                                title={t(
                                                                    'journey.attempt.private',
                                                                )}
                                                            >
                                                                {
                                                                    attempt.trial_code
                                                                }
                                                            </span>
                                                        )}
                                                        {' · '}
                                                        {t(
                                                            'journey.attempt.trial_date',
                                                        )}
                                                        :{' '}
                                                        {formatDateOnly(
                                                            attempt.validation_date,
                                                        )}
                                                        {attempt.decided_at &&
                                                            ` · ${t('journey.attempt.decided_at')}: ${formatDateOnly(attempt.decided_at)}`}
                                                        {attempt.pending_with &&
                                                            ` · ${t('journey.attempt.pending_with')}: ${attempt.pending_with}`}
                                                    </p>
                                                    <p>
                                                        {t(
                                                            'journey.attempt.pm_ready',
                                                        )}
                                                        :{' '}
                                                        {formatDateOnly(
                                                            attempt.pm_ready_date,
                                                        )}
                                                        {' · '}
                                                        {t(
                                                            'journey.attempt.bulk_ready',
                                                        )}
                                                        :{' '}
                                                        {formatDateOnly(
                                                            attempt.bulk_ready_date,
                                                        )}
                                                        {attempt.lead_time_days !==
                                                            null &&
                                                            ` · ${t('journey.attempt.lead_time', { days: attempt.lead_time_days })}`}
                                                    </p>
                                                    {attempt.dates_defaulted && (
                                                        <p className="text-xs">
                                                            {t(
                                                                'journey.attempt.dates_defaulted',
                                                            )}
                                                        </p>
                                                    )}
                                                    {attempt.fg_snapshot_stale && (
                                                        <p className="text-xs text-amber-700 dark:text-amber-300">
                                                            {t(
                                                                'journey.attempt.stale_fg',
                                                            )}
                                                        </p>
                                                    )}
                                                    {attempt.line_config && (
                                                        <p>
                                                            {t(
                                                                'journey.attempt.line_config',
                                                                {
                                                                    status: t(
                                                                        `journey.line_config_status.${attempt.line_config}`,
                                                                    ),
                                                                },
                                                            )}
                                                        </p>
                                                    )}
                                                    <p>
                                                        {t(
                                                            'journey.report_status.label',
                                                        )}
                                                        :{' '}
                                                        {t(
                                                            `journey.report_status.${attempt.report_status}`,
                                                        )}
                                                    </p>
                                                    {attempt.client_decision && (
                                                        <p>
                                                            {t(
                                                                'journey.client.title',
                                                            )}
                                                            :{' '}
                                                            {
                                                                attempt.client_decision
                                                            }
                                                            {attempt.client_approval_note
                                                                ? ` · ${attempt.client_approval_note}`
                                                                : ''}
                                                        </p>
                                                    )}
                                                    {attempt.reason && (
                                                        <p>
                                                            {t(
                                                                'journey.reason.title',
                                                            )}
                                                            :{' '}
                                                            {t(
                                                                `journey.reason.categories.${attempt.reason.category}`,
                                                            )}
                                                            {attempt.reason
                                                                .detail
                                                                ? ` · ${attempt.reason.detail}`
                                                                : ''}
                                                        </p>
                                                    )}
                                                </div>
                                                {canRecordReason && (
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        className="mt-2 mr-2"
                                                        onClick={() =>
                                                            setReasoning(
                                                                attempt,
                                                            )
                                                        }
                                                    >
                                                        {t(
                                                            'journey.reason.edit',
                                                        )}
                                                    </Button>
                                                )}
                                                {canRecordClientApproval &&
                                                    attempt.has_not_ok && (
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                            className="mt-2"
                                                            onClick={() =>
                                                                setEditing(
                                                                    attempt,
                                                                )
                                                            }
                                                        >
                                                            {t(
                                                                'journey.client.edit',
                                                            )}
                                                        </Button>
                                                    )}
                                            </li>
                                        ))}
                                        {attempts.length === 0 && (
                                            <li className="text-sm text-muted-foreground">
                                                {t('journey.summary.none')}
                                            </li>
                                        )}
                                    </ol>
                                </CardContent>
                            </Card>
                        </div>
                        <CaseMixings
                            caseId={caseData.id}
                            mixings={mixings}
                            canCreate={canCreateMixing}
                        />
                    </div>
                )}

                {tab === 'im' && (
                    <CaseNumbers
                        caseId={caseData.id}
                        numbers={numbers}
                        available={availableNumbers}
                        canLink={canLinkNumbers}
                    />
                )}

                {tab === 'ipc' && (
                    <div id="journey-ipc" className="scroll-mt-20">
                        <CaseIpcBatches ipc={ipc} />
                    </div>
                )}

                {tab === 'surveillance' && (
                    <div id="journey-loops" className="scroll-mt-20">
                        <CaseFeedbackLoops
                            caseId={caseData.id}
                            loops={feedbackLoops}
                            candidates={loopCandidates}
                            canManage={canManageLoops}
                            aiEnabled={aiEnabled}
                            ipcBatches={ipc.batches}
                        />
                    </div>
                )}
            </div>

            {reasoning && (
                <ReasonDialog
                    key={reasoning.id}
                    caseId={caseData.id}
                    attempt={reasoning}
                    categories={reasonCategories}
                    onClose={() => setReasoning(null)}
                />
            )}

            {editing && (
                <ClientApprovalDialog
                    key={editing.id}
                    caseId={caseData.id}
                    attempt={editing}
                    open
                    onOpenChange={(open) => {
                        if (!open) {
                            setEditing(null);
                        }
                    }}
                />
            )}
        </>
    );
}

JourneyShow.layout = {
    breadcrumbs: [{ title: 'Product Journey', href: journeyIndex() }],
};
