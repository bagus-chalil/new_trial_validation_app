import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Check, Plus, Trash2 } from 'lucide-react';
import { Fragment, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import ValidationFase3Controller from '@/actions/App/Http/Controllers/ValidationFase3Controller';
import { FgPicker } from '@/components/fg-picker';
import type { FgOption } from '@/components/fg-picker';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { FgFormDialog } from '@/components/master-data/fg-form-dialog';
import type { MultiSelectOption } from '@/components/multi-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import type { CustomerOption } from '@/components/validation/customer-brand-fields';
import {
    JourneyStages,
    STAGE_KEYS,
} from '@/components/validation/journey-stages';
import type { JourneyStage } from '@/components/validation/journey-stages';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import { index as journeyIndex, show as journeyShow } from '@/routes/journey';
import { store, update } from '@/routes/validation/qco-forms';

type PmRow = { name: string; source: string; risk: string; note: string };
type StageRow = {
    key: string;
    label: string;
    team: string;
    checked?: boolean;
    done?: boolean;
    due_date?: string;
    need_risk?: string;
    note?: string;
    link?: string;
};
type ApprovalRow = {
    key: string;
    label: string;
    status: string;
    postpone_until: string;
    comment: string;
    signed_by: string;
    signed_at: string;
};

type Blocks = {
    pm_items: Record<string, PmRow[]>;
    certifications: StageRow[];
    validation_stage: StageRow[];
    manufacturing_stage: StageRow[];
    category: Record<string, string>;
    approvals: ApprovalRow[];
    final_status: ApprovalRow[];
};

type QcoFormData = {
    id: number;
    case_id: number;
    case_no: string | null;
    qco_number: string;
    type_of_order: string;
    issue_date: string | null;
    mkt_staff_name: string;
    mkt_staff_email: string;
    team_leader_name: string;
    team_leader_email: string;
    client_name: string;
    client_code: string;
    pic_name: string;
    client_phone: string;
    client_email: string;
    business_type: string;
    brand: string;
    product_name: string;
    fg_code: string | null;
    fg_name: string | null;
    product_type: string;
    packaging_type: string;
    netto_weight: string;
    order_qty: string;
    yearly_forecast: string;
    target_launching: string | null;
    destination: string;
    monthly_closing: string | null;
    notes: string | null;
};

type PageProps = {
    form: QcoFormData | null;
    blocks: Blocks;
    template: {
        orderTypes: string[];
        businessTypes: string[];
        sources: string[];
        risks: string[];
        approvalStatuses: string[];
        categoryFields: { key: string; label: string }[];
        pmSections: string[];
    };
    customers: CustomerOption[];
    packagingTypes: string[];
    canEdit: boolean;
    defaults: { issue_date: string };
};

const NONE = '__none__';

type StageBlock = 'certifications' | 'validation_stage' | 'manufacturing_stage';

const LABEL =
    'flex items-center bg-sky-100 px-2 py-1.5 text-xs font-medium text-sky-900 dark:bg-sky-950/50 dark:text-sky-100';
const HEAD =
    'flex items-center justify-center bg-cyan-200/80 px-2 py-1 text-center text-xs font-bold text-slate-800 dark:bg-cyan-900/50 dark:text-slate-100';
const CELL_INPUT =
    'h-8 w-full rounded-none border-0 bg-transparent px-2 text-sm shadow-none focus-visible:ring-1 focus-visible:ring-inset focus-visible:ring-brand disabled:opacity-100';

/** Section bar, like the coloured bars of the paper form. */
function Band({ children }: { children: ReactNode }) {
    return (
        <div className="border border-slate-400/60 bg-cyan-200/80 px-2 py-1 text-xs font-bold tracking-wide text-slate-800 uppercase dark:border-slate-600/60 dark:bg-cyan-900/50 dark:text-slate-100">
            {children}
        </div>
    );
}

/** Grid whose 1px gaps draw the cell borders of the sheet. */
function SheetGrid({
    className,
    children,
}: {
    className?: string;
    children: ReactNode;
}) {
    return (
        <div
            className={cn(
                'grid gap-px border border-slate-400/60 bg-slate-400/60 dark:border-slate-600/60 dark:bg-slate-600/60',
                className,
            )}
        >
            {children}
        </div>
    );
}

export type QcoPanelProps = PageProps & {
    /**
     * `qco` = the form itself, `confirmation` = Formula & NPD Confirmation rows,
     * `all` = both in one form (the Journey QCO tab; one Save for everything).
     */
    section: 'qco' | 'confirmation' | 'all';
    /** Inside the Journey flow: no page title, the Journey has its own header. */
    embedded?: boolean;
};

export function QcoFormPanel({
    form,
    blocks,
    template,
    customers,
    packagingTypes,
    canEdit,
    defaults,
    section,
    embedded = false,
}: QcoPanelProps) {
    const { t } = useTranslation();
    const isNew = form === null;

    const { data, setData, post, put, processing, errors } = useForm({
        type_of_order: form?.type_of_order ?? 'BSTS',
        issue_date: form?.issue_date ?? defaults.issue_date,
        mkt_staff_name: form?.mkt_staff_name ?? '',
        mkt_staff_email: form?.mkt_staff_email ?? '',
        team_leader_name: form?.team_leader_name ?? '',
        team_leader_email: form?.team_leader_email ?? '',
        client_name: form?.client_name ?? '',
        client_code: form?.client_code ?? '',
        pic_name: form?.pic_name ?? '',
        client_phone: form?.client_phone ?? '',
        client_email: form?.client_email ?? '',
        business_type: form?.business_type ?? '',
        brand: form?.brand ?? '',
        product_name: form?.product_name ?? '',
        fg_code: form?.fg_code ?? '',
        product_type: form?.product_type ?? '',
        packaging_type: form?.packaging_type ?? '',
        netto_weight: form?.netto_weight ?? '',
        order_qty: form?.order_qty ?? '',
        yearly_forecast: form?.yearly_forecast ?? '',
        target_launching: form?.target_launching ?? '',
        destination: form?.destination ?? '',
        monthly_closing: form?.monthly_closing ?? '',
        notes: form?.notes ?? '',
        pm_items: blocks.pm_items,
        certifications: blocks.certifications,
        validation_stage: blocks.validation_stage,
        manufacturing_stage: blocks.manufacturing_stage,
        category: blocks.category,
        approvals: blocks.approvals,
        final_status: blocks.final_status,
    });

    const err = errors as Record<string, string | undefined>;
    const readOnly = !canEdit;

    const brands =
        customers.find((c) => c.name === data.client_name)?.brands ?? [];

    function pickClient(name: string) {
        const match = customers.find((c) => c.name === name);

        setData((prev) => ({
            ...prev,
            client_name: name,
            client_code: match ? match.code : prev.client_code,
        }));
    }

    // "FG not there yet?": the FG form opens on top of this sheet (same as the
    // Assessment dialog), and the saved FG is picked at once.
    const sharedProps = usePage<{
        canManageMasterData?: boolean;
        fgPmOptions?: MultiSelectOption[];
    }>().props;
    const [fgDialogOpen, setFgDialogOpen] = useState(false);
    const [fgLabel, setFgLabel] = useState<string | null>(
        form?.fg_name ?? null,
    );

    function openFgDialog() {
        setFgDialogOpen(true);

        if (sharedProps.fgPmOptions === undefined) {
            router.reload({ only: ['fgPmOptions'] });
        }
    }

    function pickFg(fg: FgOption | null) {
        setFgLabel(fg?.name ?? null);
        setData((prev) => ({
            ...prev,
            fg_code: fg?.fg_code ?? '',
            product_name:
                fg && prev.product_name.trim() === ''
                    ? fg.name
                    : prev.product_name,
        }));
    }

    function patchRow(
        block: StageBlock,
        index: number,
        patch: Partial<StageRow>,
    ) {
        setData(
            block,
            data[block].map((row, i) =>
                i === index ? { ...row, ...patch } : row,
            ),
        );
    }

    function patchApproval(
        block: 'approvals' | 'final_status',
        index: number,
        patch: Partial<ApprovalRow>,
    ) {
        setData(
            block,
            data[block].map((row, i) =>
                i === index ? { ...row, ...patch } : row,
            ),
        );
    }

    function patchPm(section: string, index: number, patch: Partial<PmRow>) {
        setData('pm_items', {
            ...data.pm_items,
            [section]: data.pm_items[section].map((row, i) =>
                i === index ? { ...row, ...patch } : row,
            ),
        });
    }

    function submit(e: FormEvent) {
        e.preventDefault();

        if (form === null) {
            post(store().url);
        } else {
            put(update(form.id).url, { preserveScroll: true });
        }
    }

    type TextKey =
        | 'issue_date'
        | 'mkt_staff_name'
        | 'mkt_staff_email'
        | 'team_leader_name'
        | 'team_leader_email'
        | 'client_code'
        | 'pic_name'
        | 'client_phone'
        | 'client_email'
        | 'product_name'
        | 'product_type'
        | 'netto_weight'
        | 'order_qty'
        | 'yearly_forecast'
        | 'target_launching'
        | 'destination'
        | 'monthly_closing';

    const cell = (key: TextKey, type = 'text'): ReactNode => (
        <div className="bg-background">
            <Input
                id={key}
                type={type}
                value={data[key]}
                disabled={readOnly}
                className={CELL_INPUT}
                onChange={(e) => setData(key, e.target.value)}
                aria-invalid={Boolean(err[key])}
            />
            <InputError message={err[key]} />
        </div>
    );

    const cellSelect = (
        value: string,
        options: string[],
        onChange: (v: string) => void,
        placeholder = '-',
        labelOf: (o: string) => string = (o) => o,
    ): ReactNode => (
        <Select
            value={value || NONE}
            disabled={readOnly}
            onValueChange={(v) => onChange(v === NONE ? '' : v)}
        >
            <SelectTrigger className="h-8 w-full rounded-none border-0 bg-transparent px-2 shadow-none focus:ring-1 focus:ring-brand focus:ring-inset disabled:opacity-100">
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value={NONE}>{placeholder}</SelectItem>
                {options.map((o) => (
                    <SelectItem key={o} value={o}>
                        {labelOf(o)}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );

    const sectionTitles: Record<string, string> = {
        primary: t('qco_form.pm.primary'),
        secondary: t('qco_form.pm.secondary'),
        tertiary: t('qco_form.pm.tertiary'),
    };

    const stageCheck = (block: StageBlock, row: StageRow, i: number) => (
        <label className="flex items-center gap-2 text-sm">
            <Checkbox
                checked={Boolean(row.checked)}
                disabled={readOnly}
                onCheckedChange={(v) =>
                    patchRow(block, i, { checked: v === true })
                }
            />
            {row.label}
        </label>
    );

    return (
        <>
            {!embedded && <Head title={t('qco_form.title_new')} />}

            <form onSubmit={submit} className="space-y-6">
                {!embedded && (
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <Heading
                            title={
                                form === null
                                    ? t('qco_form.title_new')
                                    : t('qco_form.title_edit', {
                                          number: form.qco_number,
                                      })
                            }
                            description={
                                form === null
                                    ? t('qco_form.description')
                                    : t('qco_form.issued', {
                                          number: form.qco_number,
                                          journey: form.case_no ?? '-',
                                      })
                            }
                        />
                        {form !== null && (
                            <Button asChild variant="outline">
                                <Link href={journeyShow(form.case_id).url}>
                                    {t('qco_form.back')}
                                </Link>
                            </Button>
                        )}
                    </div>
                )}

                {readOnly && (
                    <p className="rounded-md border bg-muted/40 p-3 text-sm">
                        {t('qco_form.view_only')}
                    </p>
                )}

                {section !== 'confirmation' && (
                    <div className="space-y-3 overflow-x-auto rounded-md border bg-card p-3 shadow-sm">
                        <div className="min-w-[860px] space-y-3">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div className="flex items-center gap-2">
                                    <span className="rounded bg-red-600 px-2 py-0.5 text-sm font-bold tracking-wide text-white">
                                        COSMAX
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        PT COSMAX INDONESIA
                                    </span>
                                </div>
                                <h2 className="text-center text-xl font-bold">
                                    {t('qco_form.sheet.title')}
                                </h2>
                                <div className="text-right text-xs">
                                    <p className="font-semibold text-red-600">
                                        FR.MKT.003.08
                                    </p>
                                    {form && (
                                        <p className="font-mono text-muted-foreground">
                                            {form.qco_number}
                                        </p>
                                    )}
                                </div>
                            </div>

                            <SheetGrid className="grid-cols-[1.1fr_2fr_2fr_1.2fr_2.2fr]">
                                <div className={HEAD}>COSMAX IDN MKT</div>
                                <div className={HEAD}>NAME</div>
                                <div className={HEAD}>E-mail Address</div>
                                <div className={HEAD}>
                                    {t('qco_form.field.issue_date')}
                                </div>
                                <div className={cn(HEAD, 'text-red-600')}>
                                    {t('qco_form.field.type_of_order')}
                                </div>

                                <div className={LABEL}>
                                    {t('qco_form.field.mkt_staff_name')}
                                </div>
                                {cell('mkt_staff_name')}
                                {cell('mkt_staff_email', 'email')}
                                <div className="row-span-2 bg-background">
                                    {cell('issue_date', 'date')}
                                </div>
                                <div className="row-span-2 space-y-1 bg-background px-2 py-2">
                                    {template.orderTypes.map((type) => (
                                        <label
                                            key={type}
                                            className="flex items-center gap-2 text-xs"
                                        >
                                            <input
                                                type="radio"
                                                name="type_of_order"
                                                value={type}
                                                checked={
                                                    data.type_of_order === type
                                                }
                                                disabled={readOnly}
                                                onChange={() =>
                                                    setData(
                                                        'type_of_order',
                                                        type,
                                                    )
                                                }
                                            />
                                            {t(`qco_form.order_type.${type}`)}
                                        </label>
                                    ))}
                                    <InputError message={err.type_of_order} />
                                </div>

                                <div className={LABEL}>
                                    {t('qco_form.field.team_leader_name')}
                                </div>
                                {cell('team_leader_name')}
                                {cell('team_leader_email', 'email')}
                            </SheetGrid>

                            <Band>{t('qco_form.section.client')}</Band>
                            <SheetGrid className="-mt-3 grid-cols-[1fr_2fr_1fr_2fr]">
                                <div className={LABEL}>
                                    {t('qco_form.field.client_name')}
                                </div>
                                <div className="bg-background">
                                    <Input
                                        list="qco-customers"
                                        value={data.client_name}
                                        disabled={readOnly}
                                        className={CELL_INPUT}
                                        onChange={(e) =>
                                            pickClient(e.target.value)
                                        }
                                    />
                                    <datalist id="qco-customers">
                                        {customers.map((c) => (
                                            <option key={c.id} value={c.name} />
                                        ))}
                                    </datalist>
                                    <InputError message={err.client_name} />
                                </div>
                                <div className={LABEL}>
                                    {t('qco_form.field.pic_name')}
                                </div>
                                {cell('pic_name')}

                                <div className={LABEL}>
                                    {t('qco_form.field.client_code')}
                                </div>
                                {cell('client_code')}
                                <div className={LABEL}>
                                    {t('qco_form.field.client_phone')}
                                </div>
                                {cell('client_phone')}

                                <div className={LABEL}>
                                    {t('qco_form.field.business_type')}
                                </div>
                                <div className="bg-background">
                                    {cellSelect(
                                        data.business_type,
                                        template.businessTypes,
                                        (v) => setData('business_type', v),
                                    )}
                                    <InputError message={err.business_type} />
                                </div>
                                <div className={LABEL}>
                                    {t('qco_form.field.client_email')}
                                </div>
                                {cell('client_email', 'email')}
                            </SheetGrid>

                            <Band>{t('qco_form.section.product')}</Band>
                            <SheetGrid className="-mt-3 grid-cols-[1fr_2fr_1fr_2fr]">
                                <div className={LABEL}>
                                    {t('qco_form.field.brand')}
                                </div>
                                <div className="bg-background">
                                    <Input
                                        list="qco-brands"
                                        value={data.brand}
                                        disabled={readOnly}
                                        className={CELL_INPUT}
                                        onChange={(e) =>
                                            setData('brand', e.target.value)
                                        }
                                    />
                                    <datalist id="qco-brands">
                                        {brands.map((b) => (
                                            <option key={b} value={b} />
                                        ))}
                                    </datalist>
                                    <InputError message={err.brand} />
                                </div>
                                <div className={LABEL}>
                                    {t('qco_form.field.product_name')}
                                </div>
                                {cell('product_name')}

                                <div className={LABEL}>
                                    {t('qco_form.field.fg')}
                                </div>
                                <div className="col-span-3 bg-background px-1 py-1">
                                    {readOnly ? (
                                        <p className="px-1 text-sm">
                                            {form?.fg_code
                                                ? `${form.fg_code} - ${form.fg_name ?? ''}`
                                                : '-'}
                                        </p>
                                    ) : (
                                        <FgPicker
                                            value={data.fg_code}
                                            selectedLabel={fgLabel}
                                            onChange={pickFg}
                                            searchUrl={
                                                ValidationFase3Controller.fgSearch()
                                                    .url
                                            }
                                            invalid={Boolean(err.fg_code)}
                                        />
                                    )}
                                    <p className="px-1 pt-1 text-[11px] text-muted-foreground">
                                        {t('qco_form.field.fg_hint')}
                                    </p>
                                    {!readOnly &&
                                        (sharedProps.canManageMasterData ? (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                className="mt-1 ml-1 w-fit border-primary/40 text-primary"
                                                onClick={openFgDialog}
                                            >
                                                <Plus className="size-4" />
                                                {t(
                                                    'central_master.add_from_assessment',
                                                )}
                                            </Button>
                                        ) : (
                                            <p className="px-1 pt-1 text-[11px] text-muted-foreground">
                                                {t(
                                                    'central_master.add_from_assessment_ask',
                                                )}
                                            </p>
                                        ))}
                                    <InputError message={err.fg_code} />
                                    {fgDialogOpen && (
                                        <FgFormDialog
                                            open
                                            onOpenChange={setFgDialogOpen}
                                            row={null}
                                            pmOptions={
                                                sharedProps.fgPmOptions ?? []
                                            }
                                            idPrefix="qco_new_fg"
                                            errorBag="qcoNewFg"
                                            onSaved={(fg) =>
                                                pickFg({
                                                    ...fg,
                                                    is_verified: false,
                                                })
                                            }
                                        />
                                    )}
                                </div>

                                <div className={LABEL}>
                                    {t('qco_form.field.product_type')}
                                </div>
                                {cell('product_type')}
                                <div className={LABEL}>
                                    {t('qco_form.field.packaging_type')}
                                </div>
                                <div className="bg-background">
                                    {cellSelect(
                                        data.packaging_type,
                                        packagingTypes,
                                        (v) => setData('packaging_type', v),
                                    )}
                                </div>

                                <div className={LABEL}>
                                    {t('qco_form.field.netto_weight')}
                                </div>
                                {cell('netto_weight')}
                                <div className={LABEL}>
                                    {t('qco_form.field.order_qty')}
                                </div>
                                {cell('order_qty')}

                                <div className={LABEL}>
                                    {t('qco_form.field.yearly_forecast')}
                                </div>
                                {cell('yearly_forecast')}
                                <div className={LABEL}>
                                    {t('qco_form.field.target_launching')}
                                </div>
                                {cell('target_launching', 'date')}

                                <div className={LABEL}>
                                    {t('qco_form.field.destination')}
                                </div>
                                {cell('destination')}
                                <div className={LABEL}>
                                    {t('qco_form.field.monthly_closing')}
                                </div>
                                {cell('monthly_closing', 'date')}
                            </SheetGrid>

                            <Band>{t('qco_form.section.pm')}</Band>
                            <SheetGrid className="-mt-3 grid-cols-[2.5rem_2fr_4.5rem_4.5rem_5.5rem_5rem_2fr_2.5rem]">
                                <div className={HEAD}>No.</div>
                                <div className={HEAD}>
                                    {t('qco_form.pm.item')}
                                </div>
                                <div className={HEAD}>
                                    {t('qco_form.pm.local')}
                                </div>
                                <div className={HEAD}>
                                    {t('qco_form.pm.import')}
                                </div>
                                <div className={HEAD}>
                                    {t('qco_form.pm.customer')}
                                </div>
                                <div className={HEAD}>H/M/L</div>
                                <div className={HEAD}>
                                    {t('qco_form.pm.note')}
                                </div>
                                <div className={HEAD} />
                                {template.pmSections.map((pmSection, si) => (
                                    <Fragment key={pmSection}>
                                        <div className={LABEL}>
                                            {['I', 'II', 'III'][si] ?? si + 1}
                                        </div>
                                        <div
                                            className={cn(
                                                LABEL,
                                                'col-span-7 font-bold uppercase',
                                            )}
                                        >
                                            {sectionTitles[pmSection]}
                                        </div>
                                        {(data.pm_items[pmSection] ?? []).map(
                                            (row, i) => (
                                                <Fragment key={i}>
                                                    <div className="flex items-center justify-center bg-background text-xs text-muted-foreground">
                                                        {i + 1}
                                                    </div>
                                                    <div className="bg-background">
                                                        <Input
                                                            value={row.name}
                                                            disabled={readOnly}
                                                            className={
                                                                CELL_INPUT
                                                            }
                                                            onChange={(e) =>
                                                                patchPm(
                                                                    pmSection,
                                                                    i,
                                                                    {
                                                                        name: e
                                                                            .target
                                                                            .value,
                                                                    },
                                                                )
                                                            }
                                                        />
                                                    </div>
                                                    {template.sources.map(
                                                        (src) => (
                                                            <button
                                                                key={src}
                                                                type="button"
                                                                disabled={
                                                                    readOnly
                                                                }
                                                                aria-pressed={
                                                                    row.source ===
                                                                    src
                                                                }
                                                                className="flex items-center justify-center bg-background text-brand hover:bg-sky-50 disabled:cursor-default dark:hover:bg-sky-950/40"
                                                                onClick={() =>
                                                                    patchPm(
                                                                        pmSection,
                                                                        i,
                                                                        {
                                                                            source:
                                                                                row.source ===
                                                                                src
                                                                                    ? ''
                                                                                    : src,
                                                                        },
                                                                    )
                                                                }
                                                            >
                                                                {row.source ===
                                                                    src && (
                                                                    <Check className="size-4" />
                                                                )}
                                                            </button>
                                                        ),
                                                    )}
                                                    <div className="bg-background">
                                                        {cellSelect(
                                                            row.risk,
                                                            template.risks,
                                                            (v) =>
                                                                patchPm(
                                                                    pmSection,
                                                                    i,
                                                                    {
                                                                        risk: v,
                                                                    },
                                                                ),
                                                            'H/M/L',
                                                        )}
                                                    </div>
                                                    <div className="bg-background">
                                                        <Input
                                                            value={row.note}
                                                            disabled={readOnly}
                                                            className={
                                                                CELL_INPUT
                                                            }
                                                            onChange={(e) =>
                                                                patchPm(
                                                                    pmSection,
                                                                    i,
                                                                    {
                                                                        note: e
                                                                            .target
                                                                            .value,
                                                                    },
                                                                )
                                                            }
                                                        />
                                                    </div>
                                                    <div className="flex items-center justify-center bg-background">
                                                        {!readOnly && (
                                                            <button
                                                                type="button"
                                                                aria-label={t(
                                                                    'qco_form.pm.remove',
                                                                )}
                                                                className="text-muted-foreground hover:text-destructive"
                                                                onClick={() =>
                                                                    setData(
                                                                        'pm_items',
                                                                        {
                                                                            ...data.pm_items,
                                                                            [pmSection]:
                                                                                data.pm_items[
                                                                                    pmSection
                                                                                ].filter(
                                                                                    (
                                                                                        _,
                                                                                        j,
                                                                                    ) =>
                                                                                        j !==
                                                                                        i,
                                                                                ),
                                                                        },
                                                                    )
                                                                }
                                                            >
                                                                <Trash2 className="size-4" />
                                                            </button>
                                                        )}
                                                    </div>
                                                </Fragment>
                                            ),
                                        )}
                                        {!readOnly && (
                                            <button
                                                type="button"
                                                className="col-span-full flex items-center gap-1.5 bg-background px-3 py-1.5 text-xs text-muted-foreground hover:text-foreground"
                                                onClick={() =>
                                                    setData('pm_items', {
                                                        ...data.pm_items,
                                                        [pmSection]: [
                                                            ...(data.pm_items[
                                                                pmSection
                                                            ] ?? []),
                                                            {
                                                                name: '',
                                                                source: '',
                                                                risk: '',
                                                                note: '',
                                                            },
                                                        ],
                                                    })
                                                }
                                            >
                                                <Plus className="size-3.5" />
                                                {t('qco_form.pm.add')}
                                            </button>
                                        )}
                                    </Fragment>
                                ))}
                            </SheetGrid>

                            <Band>{t('qco_form.section.cert')}</Band>
                            <SheetGrid className="-mt-3 grid-cols-[2fr_1fr_9rem_3fr]">
                                <div className={HEAD}>
                                    {t('qco_form.row.requirement')}
                                </div>
                                <div className={HEAD}>
                                    {t('qco_form.row.team')}
                                </div>
                                <div className={HEAD}>
                                    {t('qco_form.row.due_date')}
                                </div>
                                <div className={HEAD}>
                                    {t('qco_form.row.risk_identification')}
                                </div>
                                {data.certifications.map((row, i) => (
                                    <Fragment key={row.key}>
                                        <div className="bg-background px-2 py-1.5">
                                            {stageCheck(
                                                'certifications',
                                                row,
                                                i,
                                            )}
                                        </div>
                                        <div className="flex items-center bg-background px-2 text-xs text-muted-foreground">
                                            {row.team}
                                        </div>
                                        <div className="bg-background">
                                            <Input
                                                type="date"
                                                value={row.due_date ?? ''}
                                                disabled={readOnly}
                                                className={CELL_INPUT}
                                                onChange={(e) =>
                                                    patchRow(
                                                        'certifications',
                                                        i,
                                                        {
                                                            due_date:
                                                                e.target.value,
                                                        },
                                                    )
                                                }
                                            />
                                        </div>
                                        <div className="bg-background">
                                            <Input
                                                value={row.note ?? ''}
                                                disabled={readOnly}
                                                className={CELL_INPUT}
                                                onChange={(e) =>
                                                    patchRow(
                                                        'certifications',
                                                        i,
                                                        {
                                                            note: e.target
                                                                .value,
                                                        },
                                                    )
                                                }
                                            />
                                        </div>
                                    </Fragment>
                                ))}
                            </SheetGrid>

                            <Band>{t('qco_form.section.manufacturing')}</Band>
                            <SheetGrid className="-mt-3 grid-cols-[2fr_1fr_8rem_3fr]">
                                <div className={HEAD}>
                                    {t('qco_form.row.requirement')}
                                </div>
                                <div className={HEAD}>
                                    {t('qco_form.row.team')}
                                </div>
                                <div className={HEAD}>
                                    {t('qco_form.row.need_risk')}
                                </div>
                                <div className={HEAD}>
                                    {t('qco_form.row.risk_identification')}
                                </div>
                                {data.manufacturing_stage.map((row, i) => (
                                    <Fragment key={row.key}>
                                        <div className="bg-background px-2 py-1.5">
                                            {stageCheck(
                                                'manufacturing_stage',
                                                row,
                                                i,
                                            )}
                                        </div>
                                        <div className="flex items-center bg-background px-2 text-xs text-muted-foreground">
                                            {row.team}
                                        </div>
                                        <div className="bg-background">
                                            {cellSelect(
                                                row.need_risk ?? '',
                                                ['YES', 'NO'],
                                                (v) =>
                                                    patchRow(
                                                        'manufacturing_stage',
                                                        i,
                                                        { need_risk: v },
                                                    ),
                                                'YES / NO',
                                            )}
                                        </div>
                                        <div className="bg-background">
                                            <Input
                                                value={row.note ?? ''}
                                                disabled={readOnly}
                                                className={CELL_INPUT}
                                                onChange={(e) =>
                                                    patchRow(
                                                        'manufacturing_stage',
                                                        i,
                                                        {
                                                            note: e.target
                                                                .value,
                                                        },
                                                    )
                                                }
                                            />
                                        </div>
                                    </Fragment>
                                ))}
                            </SheetGrid>

                            <Band>{t('qco_form.section.category')}</Band>
                            <SheetGrid className="-mt-3 grid-cols-[1fr_2fr_1fr_2fr]">
                                {template.categoryFields.map((c) => (
                                    <Fragment key={c.key}>
                                        <div className={LABEL}>{c.label}</div>
                                        <div className="bg-background">
                                            <Input
                                                value={
                                                    data.category[c.key] ?? ''
                                                }
                                                disabled={readOnly}
                                                className={CELL_INPUT}
                                                onChange={(e) =>
                                                    setData('category', {
                                                        ...data.category,
                                                        [c.key]: e.target.value,
                                                    })
                                                }
                                            />
                                        </div>
                                    </Fragment>
                                ))}
                            </SheetGrid>

                            {(['approvals', 'final_status'] as const).map(
                                (block) => (
                                    <Fragment key={block}>
                                        <Band>
                                            {t(
                                                block === 'approvals'
                                                    ? 'qco_form.section.approvals'
                                                    : 'qco_form.section.final',
                                            )}
                                        </Band>
                                        {block === 'approvals' && (
                                            <p className="-mt-2 text-xs text-muted-foreground">
                                                {t('qco_form.approval_note')}
                                            </p>
                                        )}
                                        <SheetGrid className="-mt-3 grid-cols-[1.6fr_8rem_9rem_2fr_1.4fr_9rem]">
                                            <div className={HEAD}>
                                                {t('qco_form.approval.team')}
                                            </div>
                                            <div className={HEAD}>
                                                {t('qco_form.approval.status')}
                                            </div>
                                            <div className={HEAD}>
                                                {t(
                                                    'qco_form.approval.postpone_until',
                                                )}
                                            </div>
                                            <div className={HEAD}>
                                                {t('qco_form.approval.comment')}
                                            </div>
                                            <div className={HEAD}>
                                                {t(
                                                    'qco_form.approval.signed_by',
                                                )}
                                            </div>
                                            <div className={HEAD}>
                                                {t(
                                                    'qco_form.approval.signed_at',
                                                )}
                                            </div>
                                            {data[block].map((row, i) => (
                                                <Fragment key={row.key}>
                                                    <div className={LABEL}>
                                                        {row.label}
                                                    </div>
                                                    <div className="bg-background">
                                                        {cellSelect(
                                                            row.status,
                                                            template.approvalStatuses,
                                                            (v) =>
                                                                patchApproval(
                                                                    block,
                                                                    i,
                                                                    {
                                                                        status: v,
                                                                    },
                                                                ),
                                                            t(
                                                                'qco_form.approval.status',
                                                            ),
                                                            (s) =>
                                                                t(
                                                                    `qco_form.approval.${s}`,
                                                                ),
                                                        )}
                                                    </div>
                                                    <div className="bg-background">
                                                        <Input
                                                            type="date"
                                                            value={
                                                                row.postpone_until
                                                            }
                                                            disabled={
                                                                readOnly ||
                                                                row.status !==
                                                                    'Postpone'
                                                            }
                                                            className={
                                                                CELL_INPUT
                                                            }
                                                            onChange={(e) =>
                                                                patchApproval(
                                                                    block,
                                                                    i,
                                                                    {
                                                                        postpone_until:
                                                                            e
                                                                                .target
                                                                                .value,
                                                                    },
                                                                )
                                                            }
                                                        />
                                                    </div>
                                                    <div className="bg-background">
                                                        <Input
                                                            value={row.comment}
                                                            disabled={readOnly}
                                                            className={
                                                                CELL_INPUT
                                                            }
                                                            onChange={(e) =>
                                                                patchApproval(
                                                                    block,
                                                                    i,
                                                                    {
                                                                        comment:
                                                                            e
                                                                                .target
                                                                                .value,
                                                                    },
                                                                )
                                                            }
                                                        />
                                                    </div>
                                                    <div className="bg-background">
                                                        <Input
                                                            value={
                                                                row.signed_by
                                                            }
                                                            disabled={readOnly}
                                                            className={
                                                                CELL_INPUT
                                                            }
                                                            onChange={(e) =>
                                                                patchApproval(
                                                                    block,
                                                                    i,
                                                                    {
                                                                        signed_by:
                                                                            e
                                                                                .target
                                                                                .value,
                                                                    },
                                                                )
                                                            }
                                                        />
                                                    </div>
                                                    <div className="bg-background">
                                                        <Input
                                                            type="date"
                                                            value={
                                                                row.signed_at
                                                            }
                                                            disabled={readOnly}
                                                            className={
                                                                CELL_INPUT
                                                            }
                                                            onChange={(e) =>
                                                                patchApproval(
                                                                    block,
                                                                    i,
                                                                    {
                                                                        signed_at:
                                                                            e
                                                                                .target
                                                                                .value,
                                                                    },
                                                                )
                                                            }
                                                        />
                                                    </div>
                                                </Fragment>
                                            ))}
                                        </SheetGrid>
                                    </Fragment>
                                ),
                            )}

                            <Band>{t('qco_form.section.notes')}</Band>
                            <div className="-mt-3 border border-slate-400/60 dark:border-slate-600/60">
                                <Textarea
                                    value={data.notes}
                                    disabled={readOnly}
                                    className="rounded-none border-0 shadow-none focus-visible:ring-1 focus-visible:ring-brand focus-visible:ring-inset"
                                    onChange={(e) =>
                                        setData('notes', e.target.value)
                                    }
                                />
                                <InputError message={err.notes} />
                            </div>
                        </div>
                    </div>
                )}

                {section !== 'qco' && (
                    <div className="space-y-3 overflow-x-auto rounded-md border bg-card p-3 shadow-sm">
                        <div className="min-w-[860px] space-y-3">
                            <Band>{t('qco_form.section.confirmation')}</Band>
                            <SheetGrid className="-mt-3 grid-cols-[2.2fr_1.2fr_5rem_2fr_2fr]">
                                <div className={HEAD}>
                                    {t('qco_form.row.requirement')}
                                </div>
                                <div className={HEAD}>
                                    {t('qco_form.row.team')}
                                </div>
                                <div className={HEAD}>
                                    {t('qco_form.row.done')}
                                </div>
                                <div className={HEAD}>
                                    {t('qco_form.row.risk_identification')}
                                </div>
                                <div className={HEAD}>
                                    {t('qco_form.row.link')}
                                </div>
                                {data.validation_stage.map((row, i) => (
                                    <Fragment key={row.key}>
                                        <div className={cn(LABEL, 'py-2')}>
                                            {stageCheck(
                                                'validation_stage',
                                                row,
                                                i,
                                            )}
                                        </div>
                                        <div className="flex items-center bg-background px-2 text-xs text-muted-foreground">
                                            {row.team}
                                        </div>
                                        <div className="flex items-center justify-center bg-background">
                                            <Checkbox
                                                checked={Boolean(row.done)}
                                                disabled={readOnly}
                                                onCheckedChange={(v) =>
                                                    patchRow(
                                                        'validation_stage',
                                                        i,
                                                        { done: v === true },
                                                    )
                                                }
                                            />
                                        </div>
                                        <div className="bg-background">
                                            <Input
                                                value={row.note ?? ''}
                                                disabled={readOnly}
                                                className={CELL_INPUT}
                                                onChange={(e) =>
                                                    patchRow(
                                                        'validation_stage',
                                                        i,
                                                        {
                                                            note: e.target
                                                                .value,
                                                        },
                                                    )
                                                }
                                            />
                                        </div>
                                        <div className="bg-background">
                                            <Input
                                                value={row.link ?? ''}
                                                disabled={readOnly}
                                                className={CELL_INPUT}
                                                onChange={(e) =>
                                                    patchRow(
                                                        'validation_stage',
                                                        i,
                                                        {
                                                            link: e.target
                                                                .value,
                                                        },
                                                    )
                                                }
                                            />
                                        </div>
                                    </Fragment>
                                ))}
                            </SheetGrid>
                        </div>
                    </div>
                )}

                {canEdit && (
                    <div className="sticky bottom-0 flex justify-end gap-2 border-t bg-background/95 p-3 backdrop-blur">
                        <Button type="submit" disabled={processing}>
                            {isNew
                                ? t('qco_form.save_new')
                                : t('qco_form.save')}
                        </Button>
                    </div>
                )}
            </form>
        </>
    );
}

/**
 * Entry of the flow: the new QCO form inside the Journey tabs. The other
 * tabs wait until the form is saved (saving creates the Journey).
 */
export default function QcoFormPage(props: PageProps) {
    const { t } = useTranslation();
    const preview: JourneyStage[] = STAGE_KEYS.map((key) => ({
        key,
        status: key === 'qco' ? 'action' : 'todo',
        count: 0,
    }));

    return (
        <>
            <Head title={t('qco_form.title_new')} />

            <div className="space-y-6 p-4">
                <Heading
                    title={t('qco_form.title_new')}
                    description={t('qco_form.description')}
                />
                <JourneyStages stages={preview} active="qco" />
                <QcoFormPanel {...props} section="qco" embedded />
            </div>
        </>
    );
}

QcoFormPage.layout = {
    breadcrumbs: [{ title: 'Product Journey', href: journeyIndex() }],
};
