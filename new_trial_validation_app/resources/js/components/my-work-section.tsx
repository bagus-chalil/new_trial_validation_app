import { Link, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    Route as RouteIcon,
    CircleCheckBig,
    ClipboardCheck,
    Clock,
    FileEdit,
    FolderKanban,
    Lightbulb,
    Wrench,
} from 'lucide-react';
import TrialController from '@/actions/App/Http/Controllers/TrialController';
import TrialReportController from '@/actions/App/Http/Controllers/TrialReportController';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { TrialStepProgress } from '@/components/trial-step-progress';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import { improvementStatusLabel, projectStatusLabel } from '@/lib/project';
import { toolingActionLabel } from '@/lib/tooling';
import {
    trialStatusBadgeClassName,
    trialStatusLabel,
} from '@/lib/trial-status';
import { index as approvalsIndex } from '@/routes/approvals';
import { show as mixingShow } from '@/routes/mixings';
import { index as projectsIndex, show as projectShow } from '@/routes/projects';
import {
    index as improvementsIndex,
    show as improvementShow,
} from '@/routes/projects/improvements';
import {
    index as toolingsIndex,
    show as toolingShow,
} from '@/routes/projects/toolings';
import { index as reviewsIndex } from '@/routes/reviews';
import { edit as editTrial } from '@/routes/trials';

type TrialToolingLink = {
    id: number;
    npd_no: string;
};

type TrialMetaFields = {
    product_type?: string | null;
    toolings?: TrialToolingLink[];
};

type MyTrial = TrialMetaFields & {
    id: number;
    trial_code: string;
    product_name: string;
    progress_status: string;
    current_step: string | null;
    pending_with: string | null;
    can_delete?: boolean;
};

type PendingReview = TrialMetaFields & {
    id: number;
    trial_id: number;
    trial_code: string;
    product_name: string;
    department: string;
};

type RecentlyReviewed = {
    id: number;
    trial_id: number;
    trial_code: string | null;
    product_name: string | null;
    reviewed_at: string | null;
};

type PendingApproval = TrialMetaFields & {
    id: number;
    trial_code: string;
    product_name: string;
};

type RecentlyDecided = {
    id: number;
    trial_code: string;
    product_name: string;
    final_decision: string | null;
};

type MyProject = {
    id: number;
    name: string;
    code: string;
    status: string;
    progress: number;
    end_date: string | null;
};

type MyImprovement = {
    id: number;
    title: string;
    status: string;
};

type MyTooling = {
    id: number;
    npd_no: string;
    product_name: string;
    status: string;
    action: string;
    due_date: string | null;
};

type MyMixing = {
    id: number;
    mixing_code: string;
    product_name: string;
    batch_no: string;
};

function MixingRows({ items }: { items: MyMixing[] }) {
    return items.map((m) => (
        <div
            key={`mixing-${m.id}`}
            className="space-y-1 border-b pb-2 last:border-b-0 last:pb-0"
        >
            <div className="flex items-center justify-between gap-2">
                <Link
                    href={mixingShow(m.id).url}
                    className="text-sm font-medium underline-offset-2 hover:underline"
                >
                    {m.mixing_code}
                </Link>
                <Badge variant="outline">Mixing</Badge>
            </div>
            <p className="truncate text-xs text-muted-foreground">
                {m.product_name} · {m.batch_no}
            </p>
        </div>
    ));
}

export type MyWork = {
    myToolings: MyTooling[];
    myToolingsTotal: number;
    myProjects: MyProject[];
    myProjectsTotal: number;
    myImprovements: MyImprovement[];
    myImprovementsTotal: number;
    riskWaiting: {
        case_id: number;
        journey_no: string;
        product_name: string;
        waiting_me: string[];
    }[];
    canReviewImprovements: boolean;
    improvementsToReviewTotal: number;
    draftTrials: MyTrial[];
    draftTrialsTotal: number;
    needsRevisionTrials: MyTrial[];
    needsRevisionTrialsTotal: number;
    inProgressTrials: MyTrial[];
    inProgressTrialsTotal: number;
    pendingReviews: PendingReview[];
    pendingReviewsTotal: number;
    mixingReviews: MyMixing[];
    mixingReviewsTotal: number;
    mixingApprovals: MyMixing[];
    mixingApprovalsTotal: number;
    recentlyReviewed: RecentlyReviewed[];
    pendingApprovals: PendingApproval[];
    pendingApprovalsTotal: number;
    recentlyDecided: RecentlyDecided[];
};

function reportLink(id: number, children: React.ReactNode) {
    return (
        <Link
            href={TrialReportController.show(id).url}
            className="font-medium underline underline-offset-2"
        >
            {children}
        </Link>
    );
}

/**
 * Product name, product type and links to the Check Tooling form(s) of the
 * trial's Case (piloting feedback 2026-12, item 9).
 */
function TrialMeta({
    productName,
    item,
}: {
    productName: string;
    item: TrialMetaFields;
}) {
    const { t } = useTranslation();
    const toolings = item.toolings ?? [];

    return (
        <div className="space-y-1">
            <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                <span>{productName}</span>
                {item.product_type && (
                    <Badge
                        variant="secondary"
                        className="font-normal"
                        title={t('dashboard.my_work.product_type')}
                    >
                        {item.product_type}
                    </Badge>
                )}
            </div>
            <div className="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs">
                <Wrench className="size-3 text-muted-foreground" />
                <span className="text-muted-foreground">
                    {t('dashboard.my_work.check_tooling')}:
                </span>
                {toolings.length === 0 ? (
                    <span className="text-muted-foreground">
                        {t('dashboard.my_work.no_check_tooling')}
                    </span>
                ) : (
                    toolings.map((tooling) => (
                        <Link
                            key={tooling.id}
                            href={toolingShow(tooling.id).url}
                            className="font-medium text-primary underline underline-offset-2"
                        >
                            {tooling.npd_no || `#${tooling.id}`}
                        </Link>
                    ))
                )}
            </div>
        </div>
    );
}

/**
 * A trial's own list item — its Trial ID links to the action the owner
 * actually needs to take (continue/fix the wizard form via `editTrial`),
 * not the read-only Report Summary the review/approval cards below link to.
 * Falls back to the report page when there's genuinely nothing to edit
 * (informational "Sedang Berjalan" card).
 */
function ownTrialLink(trial: MyTrial, editable: boolean) {
    const href = editable
        ? editTrial(trial.id).url
        : TrialReportController.show(trial.id).url;

    return (
        <Link href={href} className="font-medium underline underline-offset-2">
            {trial.trial_code}
        </Link>
    );
}

function OwnTrialCard({
    icon: Icon,
    title,
    emptyMessage,
    trials,
    total,
    editable,
    actionHint,
}: {
    icon: typeof FileEdit;
    title: string;
    emptyMessage: string;
    trials: MyTrial[];
    total: number;
    editable: boolean;
    actionHint?: string;
}) {
    const { t } = useTranslation();

    return (
        <Card>
            <CardHeader className="flex-row items-center gap-2 space-y-0">
                <Icon className="size-4 text-muted-foreground" />
                <CardTitle className="text-sm">
                    {title} ({total})
                </CardTitle>
            </CardHeader>
            <CardContent className="space-y-3">
                {trials.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {emptyMessage}
                    </p>
                ) : (
                    trials.map((trial) => (
                        <div
                            key={trial.id}
                            className="space-y-1 border-b pb-2 last:border-b-0 last:pb-0"
                        >
                            <div className="flex items-center justify-between gap-2">
                                {ownTrialLink(trial, editable)}
                                <div className="flex items-center gap-2">
                                    <Badge
                                        variant="outline"
                                        className={trialStatusBadgeClassName(
                                            trial.progress_status,
                                            null,
                                        )}
                                    >
                                        {trialStatusLabel(
                                            t,
                                            trial.progress_status,
                                        )}
                                    </Badge>
                                    {trial.can_delete && (
                                        <ConfirmDialog
                                            trigger={
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    className="h-auto px-2 py-0.5 text-xs text-destructive hover:text-destructive"
                                                >
                                                    {t('trials.table.delete')}
                                                </Button>
                                            }
                                            title={t(
                                                'trials.table.delete_title',
                                            )}
                                            description={t(
                                                'trials.table.delete_description',
                                                { code: trial.trial_code },
                                            )}
                                            confirmLabel={t(
                                                'trials.table.delete',
                                            )}
                                            formProps={TrialController.destroy.form(
                                                trial.id,
                                            )}
                                        />
                                    )}
                                </div>
                            </div>
                            <TrialMeta
                                productName={trial.product_name}
                                item={trial}
                            />
                            <TrialStepProgress trial={trial} />
                            {trial.pending_with && (
                                <div className="text-xs text-muted-foreground">
                                    {t('dashboard.my_work.waiting', {
                                        name: trial.pending_with,
                                    })}
                                </div>
                            )}
                        </div>
                    ))
                )}
                {total > trials.length && (
                    <p className="text-xs text-muted-foreground">
                        {t('dashboard.my_work.more', {
                            count: total - trials.length,
                        })}
                    </p>
                )}
                {actionHint && trials.length > 0 && (
                    <p className="text-xs text-muted-foreground">
                        {actionHint}
                    </p>
                )}
            </CardContent>
        </Card>
    );
}

export function MyWorkSection({ myWork }: { myWork: MyWork }) {
    const { canReviewTrials, canApproveTrials } = usePage<{
        canReviewTrials: boolean;
        canApproveTrials: boolean;
    }>().props;
    const { t } = useTranslation();

    const showDrafts = myWork.draftTrialsTotal > 0;
    const showNeedsRevision = myWork.needsRevisionTrialsTotal > 0;
    const showInProgress = myWork.inProgressTrialsTotal > 0;
    const showReviews = canReviewTrials || myWork.mixingReviewsTotal > 0;
    const showApprovals = canApproveTrials || myWork.mixingApprovalsTotal > 0;
    const showProjects = myWork.myProjectsTotal > 0;
    const showImprovements =
        myWork.myImprovementsTotal > 0 || myWork.improvementsToReviewTotal > 0;
    const showToolings = myWork.myToolingsTotal > 0;
    const showRisk = myWork.riskWaiting.length > 0;

    if (
        !showDrafts &&
        !showNeedsRevision &&
        !showInProgress &&
        !showReviews &&
        !showApprovals &&
        !showProjects &&
        !showImprovements &&
        !showToolings &&
        !showRisk
    ) {
        return null;
    }

    return (
        <section className="space-y-3">
            <h2 className="text-lg font-semibold">{t('common.nav.my_work')}</h2>
            <div className="grid gap-4 lg:grid-cols-3">
                {showDrafts && (
                    <OwnTrialCard
                        icon={FileEdit}
                        title={t('dashboard.my_work.drafts_title')}
                        emptyMessage={t('dashboard.my_work.drafts_empty')}
                        trials={myWork.draftTrials}
                        total={myWork.draftTrialsTotal}
                        editable
                        actionHint={t('dashboard.my_work.drafts_hint')}
                    />
                )}

                {showNeedsRevision && (
                    <OwnTrialCard
                        icon={AlertTriangle}
                        title={t('dashboard.my_work.revision_title')}
                        emptyMessage={t('dashboard.my_work.revision_empty')}
                        trials={myWork.needsRevisionTrials}
                        total={myWork.needsRevisionTrialsTotal}
                        editable
                        actionHint={t('dashboard.my_work.revision_hint')}
                    />
                )}

                {showInProgress && (
                    <OwnTrialCard
                        icon={Clock}
                        title={t('dashboard.my_work.in_progress_title')}
                        emptyMessage={t('dashboard.my_work.in_progress_empty')}
                        trials={myWork.inProgressTrials}
                        total={myWork.inProgressTrialsTotal}
                        editable={false}
                        actionHint={t('dashboard.my_work.in_progress_hint')}
                    />
                )}

                {showProjects && (
                    <Card>
                        <CardHeader className="flex-row items-center gap-2 space-y-0">
                            <FolderKanban className="size-4 text-muted-foreground" />
                            <CardTitle className="text-sm">
                                {t('projects.my_work.projects_title')} (
                                {myWork.myProjectsTotal})
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {myWork.myProjects.map((project) => (
                                <div
                                    key={project.id}
                                    className="space-y-1 border-b pb-2 last:border-b-0 last:pb-0"
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <Link
                                            href={projectShow(project.id).url}
                                            className="font-medium underline underline-offset-2"
                                        >
                                            {project.name}
                                        </Link>
                                        <Badge variant="outline">
                                            {projectStatusLabel(
                                                t,
                                                project.status,
                                            )}
                                        </Badge>
                                    </div>
                                    <div className="text-xs text-muted-foreground">
                                        {project.progress}%
                                        {project.end_date
                                            ? ` · ${project.end_date}`
                                            : ''}
                                    </div>
                                </div>
                            ))}
                            {myWork.myProjectsTotal >
                                myWork.myProjects.length && (
                                <p className="text-xs text-muted-foreground">
                                    {t('dashboard.my_work.more', {
                                        count:
                                            myWork.myProjectsTotal -
                                            myWork.myProjects.length,
                                    })}
                                </p>
                            )}
                            <Link
                                href={projectsIndex().url}
                                className="text-xs underline underline-offset-2"
                            >
                                {t('projects.my_work.projects_view_all')}
                            </Link>
                        </CardContent>
                    </Card>
                )}

                {showToolings && (
                    <Card>
                        <CardHeader className="flex-row items-center gap-2 space-y-0">
                            <Wrench className="size-4 text-muted-foreground" />
                            <CardTitle className="text-sm">
                                {t('toolings.my_work.title')} (
                                {myWork.myToolingsTotal})
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {myWork.myToolings.map((item) => (
                                <div
                                    key={item.id}
                                    className="space-y-1 border-b pb-2 last:border-b-0 last:pb-0"
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <Link
                                            href={toolingShow(item.id).url}
                                            className="font-medium underline underline-offset-2"
                                        >
                                            {item.npd_no || `#${item.id}`}
                                        </Link>
                                        <Badge className="bg-brand text-white">
                                            {toolingActionLabel(t, item.action)}
                                        </Badge>
                                    </div>
                                    <div className="text-sm text-muted-foreground">
                                        {item.product_name}
                                        {item.due_date
                                            ? ` · ${item.due_date}`
                                            : ''}
                                    </div>
                                </div>
                            ))}
                            {myWork.myToolingsTotal >
                                myWork.myToolings.length && (
                                <p className="text-xs text-muted-foreground">
                                    {t('dashboard.my_work.more', {
                                        count:
                                            myWork.myToolingsTotal -
                                            myWork.myToolings.length,
                                    })}
                                </p>
                            )}
                            <Link
                                href={
                                    toolingsIndex({
                                        query: { scope: 'mine' },
                                    }).url
                                }
                                className="text-xs underline underline-offset-2"
                            >
                                {t('toolings.my_work.view_all')}
                            </Link>
                        </CardContent>
                    </Card>
                )}

                {showImprovements && (
                    <Card>
                        <CardHeader className="flex-row items-center gap-2 space-y-0">
                            <Lightbulb className="size-4 text-muted-foreground" />
                            <CardTitle className="text-sm">
                                {t('projects.my_work.improvements_title')} (
                                {myWork.myImprovementsTotal})
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {myWork.myImprovements.length === 0 && (
                                <p className="text-sm text-muted-foreground">
                                    {t('projects.my_work.improvements_empty')}
                                </p>
                            )}
                            {myWork.myImprovements.map((item) => (
                                <div
                                    key={item.id}
                                    className="flex items-center justify-between gap-2 border-b pb-2 last:border-b-0 last:pb-0"
                                >
                                    <Link
                                        href={improvementShow(item.id).url}
                                        className="font-medium underline underline-offset-2"
                                    >
                                        {item.title}
                                    </Link>
                                    <Badge variant="outline">
                                        {improvementStatusLabel(t, item.status)}
                                    </Badge>
                                </div>
                            ))}
                            {myWork.canReviewImprovements && (
                                <p className="text-xs text-muted-foreground">
                                    {t('projects.my_work.improvements_review', {
                                        count: myWork.improvementsToReviewTotal,
                                    })}
                                </p>
                            )}
                            <Link
                                href={improvementsIndex().url}
                                className="text-xs underline underline-offset-2"
                            >
                                {t('projects.my_work.improvements_view_all')}
                            </Link>
                        </CardContent>
                    </Card>
                )}

                {showRisk && (
                    <Card>
                        <CardHeader className="flex-row items-center gap-2 space-y-0">
                            <RouteIcon className="size-4 text-muted-foreground" />
                            <CardTitle className="text-sm">
                                {t('risk.my_work.title')} (
                                {myWork.riskWaiting.length})
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-2">
                            {myWork.riskWaiting.slice(0, 5).map((item) => (
                                <div
                                    key={item.case_id}
                                    className="flex items-center justify-between gap-2 border-b pb-2 last:border-b-0 last:pb-0"
                                >
                                    <Link
                                        href={`/journey/${item.case_id}`}
                                        className="font-medium underline underline-offset-2"
                                    >
                                        {item.journey_no}
                                    </Link>
                                    <span className="flex flex-wrap justify-end gap-1">
                                        {item.waiting_me.map((w) => (
                                            <Badge
                                                key={w}
                                                className="bg-brand/10 text-brand"
                                                variant="outline"
                                            >
                                                {w === 'confirm'
                                                    ? t('risk.waiting.confirm')
                                                    : t(`risk.depts.${w}.name`)}
                                            </Badge>
                                        ))}
                                    </span>
                                </div>
                            ))}
                            <Link
                                href="/validation/meeting"
                                className="text-xs underline underline-offset-2"
                            >
                                {t('risk.my_work.open_meeting')}
                            </Link>
                        </CardContent>
                    </Card>
                )}

                {showReviews && (
                    <Card>
                        <CardHeader className="flex-row items-center gap-2 space-y-0">
                            <ClipboardCheck className="size-4 text-muted-foreground" />
                            <CardTitle className="text-sm">
                                {t('dashboard.my_work.reviews_title')} (
                                {myWork.pendingReviewsTotal +
                                    myWork.mixingReviewsTotal}
                                )
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {myWork.pendingReviews.length +
                                myWork.mixingReviews.length ===
                            0 ? (
                                <p className="text-sm text-muted-foreground">
                                    {t('dashboard.my_work.reviews_empty')}
                                </p>
                            ) : (
                                <>
                                    <MixingRows items={myWork.mixingReviews} />
                                    {myWork.pendingReviews.map((item) => (
                                        <div
                                            key={item.id}
                                            className="space-y-1 border-b pb-2 last:border-b-0 last:pb-0"
                                        >
                                            <div className="flex items-center justify-between gap-2">
                                                {reportLink(
                                                    item.trial_id,
                                                    item.trial_code,
                                                )}
                                                <span className="text-xs text-muted-foreground">
                                                    {item.department}
                                                </span>
                                            </div>
                                            <TrialMeta
                                                productName={item.product_name}
                                                item={item}
                                            />
                                        </div>
                                    ))}
                                </>
                            )}
                            <div className="flex items-center justify-between gap-2 pt-1">
                                <Link
                                    href={reviewsIndex().url}
                                    className="text-xs underline underline-offset-2"
                                >
                                    {t('dashboard.my_work.reviews_view_all')}
                                </Link>
                                {myWork.recentlyReviewed.length > 0 && (
                                    <span className="text-xs text-muted-foreground">
                                        {t('dashboard.my_work.last', {
                                            code:
                                                myWork.recentlyReviewed[0]
                                                    .trial_code ?? '-',
                                        })}
                                    </span>
                                )}
                            </div>
                        </CardContent>
                    </Card>
                )}

                {showApprovals && (
                    <Card>
                        <CardHeader className="flex-row items-center gap-2 space-y-0">
                            <CircleCheckBig className="size-4 text-muted-foreground" />
                            <CardTitle className="text-sm">
                                {t('dashboard.my_work.approvals_title')} (
                                {myWork.pendingApprovalsTotal +
                                    myWork.mixingApprovalsTotal}
                                )
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {myWork.pendingApprovals.length +
                                myWork.mixingApprovals.length ===
                            0 ? (
                                <p className="text-sm text-muted-foreground">
                                    {t('dashboard.my_work.approvals_empty')}
                                </p>
                            ) : (
                                <>
                                    <MixingRows
                                        items={myWork.mixingApprovals}
                                    />
                                    {myWork.pendingApprovals.map((item) => (
                                        <div
                                            key={item.id}
                                            className="space-y-1 border-b pb-2 last:border-b-0 last:pb-0"
                                        >
                                            {reportLink(
                                                item.id,
                                                item.trial_code,
                                            )}
                                            <TrialMeta
                                                productName={item.product_name}
                                                item={item}
                                            />
                                        </div>
                                    ))}
                                </>
                            )}
                            <div className="flex items-center justify-between gap-2 pt-1">
                                <Link
                                    href={approvalsIndex().url}
                                    className="text-xs underline underline-offset-2"
                                >
                                    {t('dashboard.my_work.approvals_view_all')}
                                </Link>
                                {myWork.recentlyDecided.length > 0 && (
                                    <span className="text-xs text-muted-foreground">
                                        {t('dashboard.my_work.last_decided', {
                                            code: myWork.recentlyDecided[0]
                                                .trial_code,
                                            decision: trialStatusLabel(
                                                t,
                                                myWork.recentlyDecided[0]
                                                    .final_decision ?? '-',
                                            ),
                                        })}
                                    </span>
                                )}
                            </div>
                        </CardContent>
                    </Card>
                )}
            </div>
        </section>
    );
}
