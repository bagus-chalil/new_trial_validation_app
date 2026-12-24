import { Form, router } from '@inertiajs/react';
import {
    Boxes,
    CheckCircle2,
    Clock,
    FlaskConical,
    History,
    Lock,
    PackageOpen,
    ShieldAlert,
    Sparkles,
    Wrench,
} from 'lucide-react';
import { useRef, useState } from 'react';
import type { ComponentType, ReactNode } from 'react';
import ToolingController from '@/actions/App/Http/Controllers/ToolingController';
import ValidationCaseToolingController from '@/actions/App/Http/Controllers/ValidationCaseToolingController';
import ValidationRiskAssessmentController from '@/actions/App/Http/Controllers/ValidationRiskAssessmentController';
import { AssistedTextarea } from '@/components/assisted-textarea';
import { Combobox } from '@/components/combobox';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { AiDraftBox } from '@/components/validation/ai-draft-box';
import { ToolingPreviewDialog } from '@/components/validation/tooling-preview-dialog';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';

export type RiskCard = {
    dept: 'prni' | 'rni_formulator' | 'rni_ct' | 'pie';
    closed: boolean;
    same_as_existing: boolean | null;
    existing_sku: string | null;
    description: string | null;
    details: Record<string, string>;
    trial_recommendation: string | null;
    risk: 'Low' | 'Medium' | 'High' | null;
    closed_at: string | null;
    canFill: boolean;
    waiting_me?: boolean;
    needs_review?: boolean;
};

export type RiskChange = {
    id: number;
    type: 'formula' | 'pm' | 'tooling';
    note: string;
    impacted: RiskCard['dept'][];
    previous_final_risk: string | null;
    recorded_at: string;
    by: string | null;
};

export type RiskAssessmentData =
    | { exists: false; status: null; canStart: boolean }
    | {
          exists: true;
          status: 'open' | 'final';
          agenda: 'incomplete' | 'waiting_ct' | 'meeting' | 'direct' | 'final';
          cards: RiskCard[];
          final_risk: string | null;
          final_trial_scope: string | null;
          final_note: string | null;
          confirmed_via: string | null;
          confirmed_at: string | null;
          suggested_risk: string | null;
          scope_draft: string | null;
          canConfirm: boolean;
          canStart: boolean;
          canRecordChange?: boolean;
          changeTypes?: RiskChange['type'][];
          changes?: RiskChange[];
          meeting_reasons?: string[];
          waiting_me?: string[];
          toolings: RiskTooling[];
          tooling_derived: boolean;
          tooling_outcome: string | null;
          available_toolings: { id: number; label: string }[];
          canCreateTooling: boolean;
      };

type RiskTooling = {
    id: number;
    label: string;
    status: string;
    need_invest: string;
};

type ExistingRisk = Extract<RiskAssessmentData, { exists: true }>;

const ICONS: Record<RiskCard['dept'], ComponentType<{ className?: string }>> = {
    prni: PackageOpen,
    rni_formulator: Boxes,
    rni_ct: FlaskConical,
    pie: Wrench,
};

const RISK_STYLE: Record<string, string> = {
    Low: 'bg-emerald-500/15 text-emerald-700 ring-emerald-500/30 dark:text-emerald-300',
    Medium: 'bg-amber-500/15 text-amber-700 ring-amber-500/30 dark:text-amber-300',
    High: 'bg-rose-500/15 text-rose-700 ring-rose-500/30 dark:text-rose-300',
};

const AGENDA_STYLE: Record<string, string> = {
    incomplete: 'bg-sky-500/10 text-sky-700 ring-sky-500/30 dark:text-sky-300',
    waiting_ct:
        'bg-amber-500/10 text-amber-700 ring-amber-500/30 dark:text-amber-300',
    meeting: 'bg-rose-500/10 text-rose-700 ring-rose-500/30 dark:text-rose-300',
    direct: 'bg-emerald-500/10 text-emerald-700 ring-emerald-500/30 dark:text-emerald-300',
    final: 'bg-primary/10 text-primary ring-primary/30',
};

const SELECT_CLASS = 'h-9 w-full rounded-md border bg-background px-3 text-sm';

function RiskPill({ risk }: { risk: string | null }) {
    const { t } = useTranslation();

    if (!risk) {
        return null;
    }

    return (
        <span
            className={cn(
                'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset',
                RISK_STYLE[risk],
            )}
        >
            {t(`risk.risk.${risk}`)}
        </span>
    );
}

/**
 * Product Journey phase 2: Risk Assessment (QCO Light). Four department cards
 * that fill in parallel, an animated progress bar, the Meeting-by-Exception
 * agenda state and the final conclusion.
 */
export function RiskAssessmentPanel({
    caseId,
    risk,
    aiEnabled = false,
}: {
    caseId: number;
    risk: RiskAssessmentData;
    aiEnabled?: boolean;
}) {
    const { t } = useTranslation();
    const [open, setOpen] = useState<RiskCard['dept'] | null>(null);

    if (!risk.exists) {
        return (
            <section className="flex animate-in flex-col items-start gap-3 rounded-2xl border border-dashed bg-gradient-to-br from-brand/5 to-transparent p-5 duration-500 fade-in slide-in-from-bottom-2 sm:flex-row sm:items-center sm:justify-between">
                <div className="flex items-center gap-3">
                    <span className="flex size-10 items-center justify-center rounded-xl bg-brand/10 text-brand">
                        <ShieldAlert className="size-5" />
                    </span>
                    <div>
                        <p className="font-semibold">{t('risk.title')}</p>
                        <p className="text-sm text-muted-foreground">
                            {t('risk.not_started')}
                        </p>
                    </div>
                </div>
                {risk.canStart && (
                    <Form
                        {...ValidationRiskAssessmentController.start.form(
                            caseId,
                        )}
                        options={{ preserveScroll: true }}
                    >
                        {({ processing }) => (
                            <Button
                                type="submit"
                                disabled={processing}
                                className="transition-transform active:scale-95"
                            >
                                <Sparkles className="size-4" />
                                {t('risk.start')}
                            </Button>
                        )}
                    </Form>
                )}
            </section>
        );
    }

    const done = risk.cards.filter((c) => c.closed).length;
    const openCard = risk.cards.find((c) => c.dept === open) ?? null;

    return (
        <section className="animate-in overflow-hidden rounded-2xl border bg-card shadow-sm duration-500 fade-in slide-in-from-bottom-2">
            <div className="relative border-b bg-gradient-to-r from-brand/10 via-card to-card p-5">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="flex items-center gap-3">
                        <span className="flex size-11 items-center justify-center rounded-xl bg-brand text-white shadow-sm">
                            <ShieldAlert className="size-5" />
                        </span>
                        <div>
                            <h2 className="text-lg font-semibold tracking-tight">
                                {t('risk.title')}
                            </h2>
                            <p className="max-w-xl text-sm text-muted-foreground">
                                {t('risk.subtitle')}
                            </p>
                        </div>
                    </div>
                    <span
                        className={cn(
                            'inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold ring-1 ring-inset',
                            AGENDA_STYLE[risk.agenda],
                        )}
                    >
                        {risk.agenda === 'meeting' && (
                            <span className="relative flex size-2">
                                <span className="absolute inline-flex size-full animate-ping rounded-full bg-rose-500 opacity-70" />
                                <span className="relative inline-flex size-2 rounded-full bg-rose-500" />
                            </span>
                        )}
                        {risk.agenda === 'final' && (
                            <CheckCircle2 className="size-3.5" />
                        )}
                        {t(`risk.agenda.${risk.agenda}`)}
                    </span>
                </div>

                <div className="mt-4">
                    <div className="mb-1.5 flex items-center justify-between text-xs text-muted-foreground">
                        <span>{t('risk.progress', { done })}</span>
                        <span className="font-semibold">{done}/4</span>
                    </div>
                    <div className="h-2 overflow-hidden rounded-full bg-muted">
                        <div
                            className="h-full rounded-full bg-gradient-to-r from-brand to-orange-400 transition-all duration-700 ease-out"
                            style={{ width: `${(done / 4) * 100}%` }}
                        />
                    </div>
                    <p className="mt-2 text-xs text-muted-foreground">
                        {t(`risk.agenda_hint.${risk.agenda}`)}
                    </p>
                </div>
            </div>

            <div className="grid gap-3 p-5 sm:grid-cols-2">
                {risk.cards.map((card, i) => (
                    <DeptTile
                        key={card.dept}
                        card={card}
                        index={i}
                        onOpen={() => setOpen(card.dept)}
                    />
                ))}
            </div>

            <FinalBlock caseId={caseId} risk={risk} />
            <ChangeBlock caseId={caseId} risk={risk} />

            {openCard && (
                <DeptDialog
                    key={openCard.dept}
                    caseId={caseId}
                    card={openCard}
                    risk={risk}
                    aiEnabled={aiEnabled}
                    onClose={() => setOpen(null)}
                />
            )}
        </section>
    );
}

function ChangeBlock({ caseId, risk }: { caseId: number; risk: ExistingRisk }) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const types = risk.changeTypes ?? [];
    const changes = risk.changes ?? [];
    const canRecord =
        risk.status === 'final' && !!risk.canRecordChange && types.length > 0;

    if (!canRecord && changes.length === 0) {
        return null;
    }

    return (
        <div className="border-t p-5">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h3 className="flex items-center gap-2 text-sm font-semibold">
                    <History className="size-4 text-muted-foreground" />
                    {t('risk.change.history')}
                </h3>
                {canRecord && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => setOpen(true)}
                    >
                        {t('risk.change.button')}
                    </Button>
                )}
            </div>
            {changes.length > 0 && (
                <ul className="mt-3 space-y-2">
                    {changes.map((c) => (
                        <li
                            key={c.id}
                            className="rounded-lg border bg-muted/20 p-3 text-sm"
                        >
                            <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                <span className="rounded bg-amber-500/15 px-1.5 py-0.5 font-semibold text-amber-700 dark:text-amber-300">
                                    {t(`risk.change.types.${c.type}`)}
                                </span>
                                <span>{c.recorded_at}</span>
                                {c.by && <span>· {c.by}</span>}
                                {c.previous_final_risk && (
                                    <span>
                                        ·{' '}
                                        {t('risk.change.previous', {
                                            risk: c.previous_final_risk,
                                        })}
                                    </span>
                                )}
                            </div>
                            <p className="mt-1 whitespace-pre-line">{c.note}</p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {t('risk.change.impacts')}:{' '}
                                {c.impacted
                                    .map((d) => t(`risk.depts.${d}.name`))
                                    .join(', ')}
                            </p>
                        </li>
                    ))}
                </ul>
            )}
            {open && (
                <Dialog open onOpenChange={(o) => !o && setOpen(false)}>
                    <DialogContent className="sm:max-w-lg">
                        <DialogHeader>
                            <DialogTitle>{t('risk.change.title')}</DialogTitle>
                        </DialogHeader>
                        <p className="text-sm text-muted-foreground">
                            {t('risk.change.hint')}
                        </p>
                        <Form
                            {...ValidationRiskAssessmentController.change.form(
                                caseId,
                            )}
                            options={{ preserveScroll: true }}
                            onSuccess={() => setOpen(false)}
                            className="grid gap-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-1.5">
                                        <Label htmlFor="change_type">
                                            {t('risk.change.type')}
                                        </Label>
                                        <select
                                            id="change_type"
                                            name="change_type"
                                            defaultValue={types[0]}
                                            className={SELECT_CLASS}
                                        >
                                            {types.map((ty) => (
                                                <option key={ty} value={ty}>
                                                    {t(
                                                        `risk.change.types.${ty}`,
                                                    )}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError
                                            message={errors.change_type}
                                        />
                                    </div>
                                    <div className="grid gap-1.5">
                                        <Label htmlFor="change_note">
                                            {t('risk.change.note')}
                                        </Label>
                                        <AssistedTextarea
                                            id="change_note"
                                            name="note"
                                            rows={4}
                                        />
                                        <InputError message={errors.note} />
                                    </div>
                                    <DialogFooter>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() => setOpen(false)}
                                        >
                                            {t('risk.actions.cancel')}
                                        </Button>
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            {t('risk.change.submit')}
                                        </Button>
                                    </DialogFooter>
                                </>
                            )}
                        </Form>
                    </DialogContent>
                </Dialog>
            )}
        </div>
    );
}

function tileSummary(card: RiskCard): string {
    const d = card.details;
    const parts: string[] = [];

    if (card.same_as_existing === true && card.existing_sku) {
        parts.push(card.existing_sku);
    } else if (card.same_as_existing === false && card.description) {
        parts.push(card.description);
    }

    for (const key of [
        'material_source',
        'spec_sg',
        'spec_viscosity',
        'ct_summary',
        'tooling_note',
    ]) {
        if (d[key]) {
            parts.push(d[key]);
        }
    }

    return parts.join(' · ');
}

function RiskSegment({
    value,
    onChange,
}: {
    value: string;
    onChange: (v: string) => void;
}) {
    const tone: Record<string, string> = {
        Low: 'bg-emerald-500 text-white',
        Medium: 'bg-amber-500 text-white',
        High: 'bg-rose-500 text-white',
    };

    return (
        <>
            <input type="hidden" name="risk" value={value} />
            <div className="grid grid-cols-3 gap-1 rounded-lg border p-1">
                {['Low', 'Medium', 'High'].map((l) => (
                    <button
                        key={l}
                        type="button"
                        onClick={() => onChange(l)}
                        className={cn(
                            'rounded-md py-1.5 text-sm font-semibold transition-all duration-200',
                            value === l
                                ? `${tone[l]} shadow`
                                : 'text-muted-foreground hover:bg-muted',
                        )}
                    >
                        {l}
                    </button>
                ))}
            </div>
        </>
    );
}

function DeptTile({
    card,
    index,
    onOpen,
}: {
    card: RiskCard;
    index: number;
    onOpen: () => void;
}) {
    const { t } = useTranslation();
    const Icon = ICONS[card.dept];
    const started =
        card.risk ||
        card.trial_recommendation ||
        card.description ||
        card.existing_sku ||
        Object.keys(card.details).length > 0;
    const status = card.closed ? 'closed' : started ? 'draft' : 'empty';

    return (
        <button
            type="button"
            onClick={onOpen}
            style={{ animationDelay: `${index * 70}ms` }}
            className={cn(
                'group relative flex animate-in flex-col gap-2 rounded-xl border p-4 text-left transition-all duration-300 fill-mode-backwards fade-in slide-in-from-bottom-2',
                'hover:-translate-y-0.5 hover:border-brand/50 hover:shadow-md focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none',
                card.closed && 'bg-emerald-500/5',
                card.waiting_me && 'border-brand/60 ring-1 ring-brand/30',
            )}
        >
            {card.needs_review && (
                <span className="absolute -top-2 left-3 rounded-full bg-amber-500 px-2 py-0.5 text-[10px] font-semibold text-white shadow">
                    {t('risk.change.needs_review')}
                </span>
            )}
            {card.waiting_me && (
                <span className="absolute -top-2 right-3 animate-pulse rounded-full bg-brand px-2 py-0.5 text-[10px] font-semibold text-white shadow">
                    {t('risk.waiting.badge')}
                </span>
            )}
            <div className="flex items-center justify-between">
                <span className="flex items-center gap-2.5">
                    <span
                        className={cn(
                            'flex size-9 items-center justify-center rounded-lg transition-colors',
                            card.closed
                                ? 'bg-emerald-500/15 text-emerald-600'
                                : 'bg-muted text-muted-foreground group-hover:bg-brand/10 group-hover:text-brand',
                        )}
                    >
                        <Icon className="size-4" />
                    </span>
                    <span>
                        <span className="block text-sm leading-tight font-semibold">
                            {t(`risk.depts.${card.dept}.name`)}
                        </span>
                        <span className="block text-xs text-muted-foreground">
                            {t(`risk.depts.${card.dept}.role`)}
                        </span>
                    </span>
                </span>
                <RiskPill risk={card.risk} />
            </div>
            <div className="flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
                {card.closed ? (
                    <CheckCircle2 className="size-3.5 text-emerald-600" />
                ) : (
                    <Clock className="size-3.5" />
                )}
                {t(`risk.status.${status}`)}
                {card.dept === 'rni_ct' && card.details.ct_conclusion && (
                    <span className="ml-auto rounded bg-muted px-1.5 py-0.5">
                        {t(`risk.ct_values.${card.details.ct_conclusion}`)}
                    </span>
                )}
                {card.dept === 'pie' && card.details.tooling_result && (
                    <span className="ml-auto rounded bg-muted px-1.5 py-0.5">
                        {t(
                            `risk.tooling_values.${card.details.tooling_result}`,
                        )}
                    </span>
                )}
            </div>
            {tileSummary(card) && (
                <p className="line-clamp-2 text-xs text-muted-foreground">
                    {tileSummary(card)}
                </p>
            )}
            <span className="mt-auto flex items-center justify-between gap-2 border-t pt-2 text-xs font-semibold text-brand">
                <span className="truncate font-normal text-muted-foreground">
                    {card.trial_recommendation ?? ''}
                </span>
                <span className="shrink-0 transition-transform duration-200 group-hover:translate-x-0.5">
                    {card.canFill
                        ? t('risk.actions.fill')
                        : t('risk.actions.view')}{' '}
                    →
                </span>
            </span>
        </button>
    );
}

function FinalBlock({ caseId, risk }: { caseId: number; risk: ExistingRisk }) {
    const { t } = useTranslation();
    const allClosed = risk.cards.every((c) => c.closed);

    if (risk.status === 'final') {
        return (
            <div className="animate-in border-t bg-emerald-500/5 p-5 duration-500 fade-in">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-2">
                        <Lock className="size-4 text-emerald-600" />
                        <h3 className="font-semibold">
                            {t('risk.actions.final_title')}
                        </h3>
                        <RiskPill risk={risk.final_risk} />
                    </div>
                    {risk.canConfirm && (
                        <Form
                            {...ValidationRiskAssessmentController.reopen.form(
                                caseId,
                            )}
                            options={{ preserveScroll: true }}
                        >
                            {({ processing }) => (
                                <Button
                                    type="submit"
                                    variant="outline"
                                    size="sm"
                                    disabled={processing}
                                >
                                    {t('risk.actions.reopen')}
                                </Button>
                            )}
                        </Form>
                    )}
                </div>
                {risk.final_trial_scope && (
                    <p className="mt-3 text-sm whitespace-pre-line">
                        <span className="font-medium">
                            {t('risk.actions.final_scope')}:{' '}
                        </span>
                        {risk.final_trial_scope}
                    </p>
                )}
                {risk.final_note && (
                    <p className="mt-1 text-sm text-muted-foreground">
                        {risk.final_note}
                    </p>
                )}
            </div>
        );
    }

    if (!allClosed || !risk.canConfirm) {
        return null;
    }

    return (
        <div className="animate-in border-t bg-muted/30 p-5 duration-500 fade-in slide-in-from-bottom-2">
            <h3 className="mb-3 font-semibold">
                {t('risk.actions.final_title')}
            </h3>
            <Form
                {...ValidationRiskAssessmentController.confirm.form(caseId)}
                options={{ preserveScroll: true }}
                className="grid gap-4 sm:grid-cols-2"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="final_risk">
                                {t('risk.actions.final_risk')}
                            </Label>
                            <select
                                id="final_risk"
                                name="final_risk"
                                defaultValue={risk.suggested_risk ?? ''}
                                className={SELECT_CLASS}
                            >
                                {['Low', 'Medium', 'High'].map((l) => (
                                    <option key={l} value={l}>
                                        {l}
                                    </option>
                                ))}
                            </select>
                            {risk.suggested_risk && (
                                <p className="text-xs text-muted-foreground">
                                    {t('risk.actions.suggested')}:{' '}
                                    {risk.suggested_risk}
                                </p>
                            )}
                        </div>
                        <label className="flex items-center gap-2 self-end pb-2 text-sm">
                            <input
                                type="checkbox"
                                name="via_meeting"
                                value="1"
                                defaultChecked={risk.agenda === 'meeting'}
                                className="size-4 accent-[var(--brand)]"
                            />
                            {t('risk.actions.via_meeting')}
                        </label>
                        <div className="grid gap-2 sm:col-span-2">
                            <Label htmlFor="final_trial_scope">
                                {t('risk.actions.final_scope')}
                            </Label>
                            <AssistedTextarea
                                id="final_trial_scope"
                                name="final_trial_scope"
                                defaultValue={risk.scope_draft ?? ''}
                                rows={3}
                            />
                            <p className="text-xs text-muted-foreground">
                                {t('risk.actions.scope_draft')}
                            </p>
                            <InputError message={errors.final_trial_scope} />
                            <InputError message={errors.risk} />
                        </div>
                        <div className="grid gap-2 sm:col-span-2">
                            <Label htmlFor="final_note">
                                {t('risk.actions.final_note')}
                            </Label>
                            <Input id="final_note" name="final_note" />
                        </div>
                        <div className="sm:col-span-2">
                            <Button
                                type="submit"
                                disabled={processing}
                                className="transition-transform active:scale-95"
                            >
                                <CheckCircle2 className="size-4" />
                                {t('risk.actions.confirm')}
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </div>
    );
}

function Field({
    label,
    error,
    children,
    wide = false,
}: {
    label: string;
    error?: string;
    children: ReactNode;
    wide?: boolean;
}) {
    return (
        <div className={cn('grid gap-1.5', wide && 'sm:col-span-2')}>
            <Label className="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase">
                {label}
            </Label>
            {children}
            <InputError message={error} />
        </div>
    );
}

function Choice({
    name,
    value,
    options,
    errors,
    label,
}: {
    name: string;
    value: string;
    options: string[];
    errors: Record<string, string>;
    label: (v: string) => string;
}) {
    return (
        <>
            <select name={name} defaultValue={value} className={SELECT_CLASS}>
                <option value="">—</option>
                {options.map((v) => (
                    <option key={v} value={v}>
                        {label(v)}
                    </option>
                ))}
            </select>
            <InputError message={errors[name]} />
        </>
    );
}

const INVEST_LABEL: Record<string, string> = {
    YES: 'risk.tooling_values.NEED INVEST',
    NO: 'risk.tooling_values.NO NEED INVEST',
};

/**
 * One door for Check Tooling: the PIE card shows the linked requests and takes
 * the Need invest answer from them. It only asks for the answer by hand when
 * the Journey has no Check Tooling at all.
 */
function ToolingBlock({
    caseId,
    risk,
    detail,
    editable,
    errors,
}: {
    caseId: number;
    risk: ExistingRisk;
    detail: Record<string, string>;
    editable: boolean;
    errors: Record<string, string>;
}) {
    const { t } = useTranslation();
    const [preview, setPreview] = useState<number | null>(null);
    const linked = risk.tooling_derived;

    const link = (id: number) => {
        router.post(
            ValidationCaseToolingController.store.url(caseId),
            { tooling_id: id },
            { preserveScroll: true, onSuccess: () => setPreview(null) },
        );
    };

    return (
        <>
            <Field label={t('risk.fields.toolings')} wide>
                {linked ? (
                    <ul className="grid gap-2">
                        {risk.toolings.map((x) => (
                            <li
                                key={x.id}
                                className="flex flex-wrap items-center gap-2 rounded-lg border bg-muted/30 px-3 py-2 text-sm"
                            >
                                <button
                                    type="button"
                                    onClick={() => setPreview(x.id)}
                                    className="font-medium underline underline-offset-2"
                                >
                                    {x.label}
                                </button>
                                {x.status && (
                                    <span className="text-xs text-muted-foreground">
                                        · {x.status}
                                    </span>
                                )}
                                <span className="ml-auto rounded-full bg-background px-2 py-0.5 text-xs font-semibold ring-1 ring-border">
                                    {INVEST_LABEL[x.need_invest]
                                        ? t(INVEST_LABEL[x.need_invest])
                                        : t('risk.fields.tooling_pending')}
                                </span>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        {t('risk.fields.no_tooling')}
                    </p>
                )}
            </Field>

            {linked ? (
                <p className="col-span-full text-xs text-muted-foreground">
                    {risk.tooling_outcome
                        ? t('risk.fields.tooling_auto', {
                              result: t(
                                  `risk.tooling_values.${risk.tooling_outcome}`,
                              ),
                          })
                        : t('risk.fields.tooling_waiting')}
                </p>
            ) : (
                editable && (
                    <>
                        <div className="col-span-full flex flex-wrap items-center gap-2">
                            {risk.canCreateTooling && (
                                <Button asChild type="button" size="sm">
                                    <a
                                        href={
                                            ToolingController.create({
                                                query: { case: caseId },
                                            }).url
                                        }
                                    >
                                        {t('risk.fields.tooling_create')}
                                    </a>
                                </Button>
                            )}
                            {risk.available_toolings.length > 0 && (
                                <Combobox
                                    options={risk.available_toolings.map(
                                        (x) => ({
                                            value: String(x.id),
                                            label: x.label,
                                        }),
                                    )}
                                    value=""
                                    onChange={(v) => setPreview(Number(v))}
                                    placeholder={t('risk.tooling_preview.pick')}
                                    searchPlaceholder={t(
                                        'risk.tooling_preview.search',
                                    )}
                                    emptyMessage={t(
                                        'risk.tooling_preview.empty',
                                    )}
                                    className="min-w-0 flex-1"
                                />
                            )}
                        </div>
                        <details className="col-span-full rounded-lg border border-dashed p-3 text-sm">
                            <summary className="cursor-pointer text-muted-foreground">
                                {t('risk.fields.tooling_manual')}
                            </summary>
                            <div className="mt-3 grid gap-3 sm:grid-cols-2">
                                <Field label={t('risk.fields.tooling_result')}>
                                    <Choice
                                        name="tooling_result"
                                        value={detail.tooling_result ?? ''}
                                        options={[
                                            'NEED INVEST',
                                            'NO NEED INVEST',
                                        ]}
                                        errors={errors}
                                        label={(v) =>
                                            t(`risk.tooling_values.${v}`)
                                        }
                                    />
                                </Field>
                                <Field label={t('risk.fields.tooling_note')}>
                                    <Input
                                        name="tooling_note"
                                        defaultValue={detail.tooling_note ?? ''}
                                    />
                                </Field>
                            </div>
                        </details>
                    </>
                )
            )}
            {preview !== null && (
                <ToolingPreviewDialog
                    caseId={caseId}
                    toolingId={preview}
                    onClose={() => setPreview(null)}
                    onLink={editable ? link : undefined}
                />
            )}
        </>
    );
}

function DeptDialog({
    caseId,
    card,
    risk,
    aiEnabled,
    onClose,
}: {
    caseId: number;
    card: RiskCard;
    risk: ExistingRisk;
    aiEnabled: boolean;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const closeRef = useRef<HTMLInputElement>(null);
    const dept = card.dept;
    const hasSame = dept === 'prni' || dept === 'rni_formulator';
    const [same, setSame] = useState<string>(
        card.same_as_existing === null ? '' : card.same_as_existing ? '1' : '0',
    );
    const editable = card.canFill;
    const d = card.details;
    const [riskValue, setRiskValue] = useState<string>(card.risk ?? '');

    const setClose = (v: string) => {
        if (closeRef.current) {
            closeRef.current.value = v;
        }
    };

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[92vh] gap-0 overflow-y-auto p-0 sm:max-w-2xl">
                <DialogHeader className="sticky top-0 z-10 border-b bg-gradient-to-r from-brand/10 via-background to-background px-6 py-4">
                    <DialogTitle className="flex flex-wrap items-center gap-2">
                        {t(`risk.depts.${dept}.name`)}
                        <span className="text-sm font-normal text-muted-foreground">
                            · {t(`risk.depts.${dept}.role`)}
                        </span>
                        <RiskPill risk={card.risk} />
                    </DialogTitle>
                </DialogHeader>
                <Form
                    {...ValidationRiskAssessmentController.save.form({
                        case: caseId,
                        dept,
                    })}
                    options={{ preserveScroll: true }}
                    onSuccess={onClose}
                    className="space-y-4 px-6 pt-5"
                >
                    {({ errors, processing }) => (
                        <>
                            <input
                                ref={closeRef}
                                type="hidden"
                                name="close"
                                defaultValue="0"
                            />
                            {aiEnabled && editable && (
                                <AiDraftBox
                                    runUrl={`/journey/${caseId}/risk-assessment/depts/${dept}/ai-history`}
                                    rateUrl={(draftId) =>
                                        `/journey/${caseId}/risk-assessment/ai-history/${draftId}/rate`
                                    }
                                    i18nPrefix="risk.ai"
                                />
                            )}
                            <fieldset
                                disabled={!editable}
                                className="grid gap-x-5 gap-y-4 sm:grid-cols-2 [&>*]:animate-in [&>*]:duration-300 [&>*]:fade-in [&>*]:slide-in-from-bottom-1"
                            >
                                {hasSame && (
                                    <>
                                        <Field
                                            label={t(
                                                'risk.fields.same_as_existing',
                                            )}
                                            error={errors.same_as_existing}
                                            wide
                                        >
                                            <input
                                                type="hidden"
                                                name="same_as_existing"
                                                value={same}
                                            />
                                            <div className="inline-flex w-fit rounded-lg border p-0.5">
                                                {[
                                                    ['1', 'yes'],
                                                    ['0', 'no'],
                                                ].map(([v, k]) => (
                                                    <button
                                                        key={v}
                                                        type="button"
                                                        onClick={() =>
                                                            setSame(v)
                                                        }
                                                        className={cn(
                                                            'rounded-md px-5 py-1.5 text-sm font-medium transition-all duration-200',
                                                            same === v
                                                                ? 'bg-brand text-white shadow'
                                                                : 'text-muted-foreground hover:bg-muted',
                                                        )}
                                                    >
                                                        {t(`risk.fields.${k}`)}
                                                    </button>
                                                ))}
                                            </div>
                                        </Field>
                                        {same === '1' && (
                                            <Field
                                                label={t(
                                                    'risk.fields.existing_sku',
                                                )}
                                                error={errors.existing_sku}
                                                wide
                                            >
                                                <Input
                                                    name="existing_sku"
                                                    defaultValue={
                                                        card.existing_sku ?? ''
                                                    }
                                                />
                                            </Field>
                                        )}
                                        {same === '0' && (
                                            <Field
                                                label={t(
                                                    'risk.fields.description',
                                                )}
                                                error={errors.description}
                                                wide
                                            >
                                                <AssistedTextarea
                                                    name="description"
                                                    rows={2}
                                                    defaultValue={
                                                        card.description ?? ''
                                                    }
                                                />
                                            </Field>
                                        )}
                                    </>
                                )}

                                {dept === 'prni' && (
                                    <>
                                        <Field
                                            label={t(
                                                'risk.fields.material_source',
                                            )}
                                        >
                                            <Input
                                                name="material_source"
                                                defaultValue={
                                                    d.material_source ?? ''
                                                }
                                            />
                                        </Field>
                                        <Field
                                            label={t(
                                                'risk.fields.material_source_note',
                                            )}
                                        >
                                            <Input
                                                name="material_source_note"
                                                defaultValue={
                                                    d.material_source_note ?? ''
                                                }
                                            />
                                        </Field>
                                    </>
                                )}

                                {dept === 'rni_formulator' && (
                                    <>
                                        <Field label={t('risk.fields.spec_sg')}>
                                            <Input
                                                name="spec_sg"
                                                defaultValue={d.spec_sg ?? ''}
                                            />
                                        </Field>
                                        <Field
                                            label={t(
                                                'risk.fields.spec_viscosity',
                                            )}
                                        >
                                            <Input
                                                name="spec_viscosity"
                                                defaultValue={
                                                    d.spec_viscosity ?? ''
                                                }
                                            />
                                        </Field>
                                        <Field
                                            label={t(
                                                'risk.fields.bulk_handling',
                                            )}
                                            wide
                                        >
                                            <AssistedTextarea
                                                name="bulk_handling"
                                                rows={2}
                                                defaultValue={
                                                    d.bulk_handling ?? ''
                                                }
                                            />
                                        </Field>
                                    </>
                                )}

                                {dept === 'rni_ct' && (
                                    <>
                                        <Field
                                            label={t(
                                                'risk.fields.ct_conclusion',
                                            )}
                                        >
                                            <Choice
                                                name="ct_conclusion"
                                                value={d.ct_conclusion ?? ''}
                                                options={[
                                                    'COMPATIBLE',
                                                    'COMPATIBLE WITH NOTE',
                                                    'NOT COMPATIBLE',
                                                ]}
                                                errors={errors}
                                                label={(v) =>
                                                    t(`risk.ct_values.${v}`)
                                                }
                                            />
                                        </Field>
                                        <Field
                                            label={t(
                                                'risk.fields.ct_report_ref',
                                            )}
                                        >
                                            <Input
                                                name="ct_report_ref"
                                                defaultValue={
                                                    d.ct_report_ref ?? ''
                                                }
                                            />
                                        </Field>
                                        <Field
                                            label={t('risk.fields.ct_summary')}
                                            wide
                                        >
                                            <AssistedTextarea
                                                name="ct_summary"
                                                rows={2}
                                                defaultValue={
                                                    d.ct_summary ?? ''
                                                }
                                            />
                                        </Field>
                                    </>
                                )}

                                {dept === 'pie' && (
                                    <ToolingBlock
                                        caseId={caseId}
                                        risk={risk}
                                        detail={d}
                                        editable={editable}
                                        errors={errors}
                                    />
                                )}

                                <Field
                                    label={t(
                                        'risk.fields.trial_recommendation',
                                    )}
                                    error={errors.trial_recommendation}
                                    wide
                                >
                                    <AssistedTextarea
                                        name="trial_recommendation"
                                        rows={2}
                                        defaultValue={
                                            card.trial_recommendation ?? ''
                                        }
                                    />
                                </Field>
                                <Field
                                    label={t('risk.fields.risk')}
                                    error={errors.risk}
                                    wide
                                >
                                    <RiskSegment
                                        value={riskValue}
                                        onChange={setRiskValue}
                                    />
                                </Field>
                            </fieldset>

                            <DialogFooter className="sticky bottom-0 -mx-6 border-t bg-background/90 px-6 py-3 backdrop-blur">
                                {editable ? (
                                    <>
                                        <Button
                                            type="submit"
                                            variant="outline"
                                            disabled={processing}
                                            onClick={() => setClose('0')}
                                        >
                                            {t('risk.actions.save_draft')}
                                        </Button>
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                            className="transition-transform active:scale-95"
                                            onClick={() => setClose('1')}
                                        >
                                            {t('risk.actions.close')}
                                        </Button>
                                    </>
                                ) : (
                                    <p className="mr-auto text-xs text-muted-foreground">
                                        {t('risk.actions.read_only')}
                                    </p>
                                )}
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
