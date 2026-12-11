import { Head, Link, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import ValidationFase3Controller from '@/actions/App/Http/Controllers/ValidationFase3Controller';
import { FgPicker } from '@/components/fg-picker';
import type { FgOption } from '@/components/fg-picker';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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

export type QcoPanelProps = PageProps & {
    /** `qco` = the form itself, `confirmation` = Formula & NPD Confirmation rows. */
    section: 'qco' | 'confirmation';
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

    function pickFg(fg: FgOption | null) {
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

    const field = (key: TextKey, label: string, type = 'text'): ReactNode => (
        <div className="space-y-1.5">
            <Label htmlFor={key}>{label}</Label>
            <Input
                id={key}
                type={type}
                value={data[key]}
                disabled={readOnly}
                onChange={(e) => setData(key, e.target.value)}
                aria-invalid={Boolean(err[key])}
            />
            <InputError message={err[key]} />
        </div>
    );

    const optionSelect = (
        value: string,
        options: string[],
        onChange: (v: string) => void,
    ): ReactNode => (
        <Select
            value={value || NONE}
            disabled={readOnly}
            onValueChange={(v) => onChange(v === NONE ? '' : v)}
        >
            <SelectTrigger>
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value={NONE}>-</SelectItem>
                {options.map((o) => (
                    <SelectItem key={o} value={o}>
                        {o}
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

                {section === 'qco' && (
                    <>
                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    {t('qco_form.section.header')}
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-4 md:grid-cols-2">
                                <div className="space-y-1.5 md:col-span-2">
                                    <Label>
                                        {t('qco_form.field.type_of_order')}
                                    </Label>
                                    <div className="flex flex-wrap gap-4">
                                        {template.orderTypes.map((type) => (
                                            <label
                                                key={type}
                                                className="flex items-center gap-2 text-sm"
                                            >
                                                <input
                                                    type="radio"
                                                    name="type_of_order"
                                                    value={type}
                                                    checked={
                                                        data.type_of_order ===
                                                        type
                                                    }
                                                    disabled={readOnly}
                                                    onChange={() =>
                                                        setData(
                                                            'type_of_order',
                                                            type,
                                                        )
                                                    }
                                                />
                                                {t(
                                                    `qco_form.order_type.${type}`,
                                                )}
                                            </label>
                                        ))}
                                    </div>
                                    <InputError message={err.type_of_order} />
                                </div>
                                {field(
                                    'issue_date',
                                    t('qco_form.field.issue_date'),
                                    'date',
                                )}
                                <div />
                                {field(
                                    'mkt_staff_name',
                                    t('qco_form.field.mkt_staff_name'),
                                )}
                                {field(
                                    'mkt_staff_email',
                                    t('qco_form.field.mkt_staff_email'),
                                    'email',
                                )}
                                {field(
                                    'team_leader_name',
                                    t('qco_form.field.team_leader_name'),
                                )}
                                {field(
                                    'team_leader_email',
                                    t('qco_form.field.team_leader_email'),
                                    'email',
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    {t('qco_form.section.client')}
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-4 md:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label htmlFor="client_name">
                                        {t('qco_form.field.client_name')}
                                    </Label>
                                    <Input
                                        id="client_name"
                                        list="qco-customers"
                                        value={data.client_name}
                                        disabled={readOnly}
                                        onChange={(e) =>
                                            pickClient(e.target.value)
                                        }
                                        aria-invalid={Boolean(err.client_name)}
                                    />
                                    <datalist id="qco-customers">
                                        {customers.map((c) => (
                                            <option key={c.id} value={c.name} />
                                        ))}
                                    </datalist>
                                    <p className="text-xs text-muted-foreground">
                                        {t('qco_form.field.client_name_hint')}
                                    </p>
                                    <InputError message={err.client_name} />
                                </div>
                                {field(
                                    'client_code',
                                    t('qco_form.field.client_code'),
                                )}
                                {field(
                                    'pic_name',
                                    t('qco_form.field.pic_name'),
                                )}
                                {field(
                                    'client_phone',
                                    t('qco_form.field.client_phone'),
                                )}
                                {field(
                                    'client_email',
                                    t('qco_form.field.client_email'),
                                    'email',
                                )}
                                <div className="space-y-1.5">
                                    <Label>
                                        {t('qco_form.field.business_type')}
                                    </Label>
                                    {optionSelect(
                                        data.business_type,
                                        template.businessTypes,
                                        (v) => setData('business_type', v),
                                    )}
                                    <InputError message={err.business_type} />
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    {t('qco_form.section.product')}
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-4 md:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label htmlFor="brand">
                                        {t('qco_form.field.brand')}
                                    </Label>
                                    <Input
                                        id="brand"
                                        list="qco-brands"
                                        value={data.brand}
                                        disabled={readOnly}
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
                                {field(
                                    'product_name',
                                    t('qco_form.field.product_name'),
                                )}
                                <div className="space-y-1.5 md:col-span-2">
                                    <Label>{t('qco_form.field.fg')}</Label>
                                    {readOnly ? (
                                        <p className="text-sm">
                                            {form?.fg_code
                                                ? `${form.fg_code} - ${form.fg_name ?? ''}`
                                                : '-'}
                                        </p>
                                    ) : (
                                        <FgPicker
                                            value={data.fg_code}
                                            selectedLabel={
                                                form?.fg_name ?? null
                                            }
                                            onChange={pickFg}
                                            searchUrl={
                                                ValidationFase3Controller.fgSearch()
                                                    .url
                                            }
                                            invalid={Boolean(err.fg_code)}
                                        />
                                    )}
                                    <p className="text-xs text-muted-foreground">
                                        {t('qco_form.field.fg_hint')}
                                    </p>
                                    <InputError message={err.fg_code} />
                                </div>
                                {field(
                                    'product_type',
                                    t('qco_form.field.product_type'),
                                )}
                                <div className="space-y-1.5">
                                    <Label>
                                        {t('qco_form.field.packaging_type')}
                                    </Label>
                                    {optionSelect(
                                        data.packaging_type,
                                        packagingTypes,
                                        (v) => setData('packaging_type', v),
                                    )}
                                </div>
                                {field(
                                    'netto_weight',
                                    t('qco_form.field.netto_weight'),
                                )}
                                {field(
                                    'order_qty',
                                    t('qco_form.field.order_qty'),
                                )}
                                {field(
                                    'yearly_forecast',
                                    t('qco_form.field.yearly_forecast'),
                                )}
                                {field(
                                    'target_launching',
                                    t('qco_form.field.target_launching'),
                                    'date',
                                )}
                                {field(
                                    'destination',
                                    t('qco_form.field.destination'),
                                )}
                                {field(
                                    'monthly_closing',
                                    t('qco_form.field.monthly_closing'),
                                    'date',
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    {t('qco_form.section.pm')}
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-5">
                                {template.pmSections.map((section) => (
                                    <div key={section} className="space-y-2">
                                        <p className="text-sm font-semibold">
                                            {sectionTitles[section]}
                                        </p>
                                        {(data.pm_items[section] ?? []).map(
                                            (row, i) => (
                                                <div
                                                    key={i}
                                                    className="grid gap-2 md:grid-cols-[2fr_1fr_1fr_2fr_auto]"
                                                >
                                                    <Input
                                                        value={row.name}
                                                        placeholder={t(
                                                            'qco_form.pm.item',
                                                        )}
                                                        disabled={readOnly}
                                                        onChange={(e) =>
                                                            patchPm(
                                                                section,
                                                                i,
                                                                {
                                                                    name: e
                                                                        .target
                                                                        .value,
                                                                },
                                                            )
                                                        }
                                                    />
                                                    <Select
                                                        value={
                                                            row.source || NONE
                                                        }
                                                        disabled={readOnly}
                                                        onValueChange={(v) =>
                                                            patchPm(
                                                                section,
                                                                i,
                                                                {
                                                                    source:
                                                                        v ===
                                                                        NONE
                                                                            ? ''
                                                                            : v,
                                                                },
                                                            )
                                                        }
                                                    >
                                                        <SelectTrigger>
                                                            <SelectValue />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem
                                                                value={NONE}
                                                            >
                                                                {t(
                                                                    'qco_form.pm.source',
                                                                )}
                                                            </SelectItem>
                                                            {template.sources.map(
                                                                (s) => (
                                                                    <SelectItem
                                                                        key={s}
                                                                        value={
                                                                            s
                                                                        }
                                                                    >
                                                                        {t(
                                                                            `qco_form.pm.${s}`,
                                                                        )}
                                                                    </SelectItem>
                                                                ),
                                                            )}
                                                        </SelectContent>
                                                    </Select>
                                                    <Select
                                                        value={row.risk || NONE}
                                                        disabled={readOnly}
                                                        onValueChange={(v) =>
                                                            patchPm(
                                                                section,
                                                                i,
                                                                {
                                                                    risk:
                                                                        v ===
                                                                        NONE
                                                                            ? ''
                                                                            : v,
                                                                },
                                                            )
                                                        }
                                                    >
                                                        <SelectTrigger>
                                                            <SelectValue />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem
                                                                value={NONE}
                                                            >
                                                                H/M/L
                                                            </SelectItem>
                                                            {template.risks.map(
                                                                (r) => (
                                                                    <SelectItem
                                                                        key={r}
                                                                        value={
                                                                            r
                                                                        }
                                                                    >
                                                                        {r}
                                                                    </SelectItem>
                                                                ),
                                                            )}
                                                        </SelectContent>
                                                    </Select>
                                                    <Input
                                                        value={row.note}
                                                        placeholder={t(
                                                            'qco_form.pm.note',
                                                        )}
                                                        disabled={readOnly}
                                                        onChange={(e) =>
                                                            patchPm(
                                                                section,
                                                                i,
                                                                {
                                                                    note: e
                                                                        .target
                                                                        .value,
                                                                },
                                                            )
                                                        }
                                                    />
                                                    {!readOnly && (
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="icon"
                                                            aria-label={t(
                                                                'qco_form.pm.remove',
                                                            )}
                                                            onClick={() =>
                                                                setData(
                                                                    'pm_items',
                                                                    {
                                                                        ...data.pm_items,
                                                                        [section]:
                                                                            data.pm_items[
                                                                                section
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
                                                        </Button>
                                                    )}
                                                </div>
                                            ),
                                        )}
                                        {!readOnly && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                className="gap-1.5"
                                                onClick={() =>
                                                    setData('pm_items', {
                                                        ...data.pm_items,
                                                        [section]: [
                                                            ...(data.pm_items[
                                                                section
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
                                                <Plus className="size-4" />
                                                {t('qco_form.pm.add')}
                                            </Button>
                                        )}
                                    </div>
                                ))}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    {t('qco_form.section.cert')}
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-2">
                                {data.certifications.map((row, i) => (
                                    <div
                                        key={row.key}
                                        className="grid items-center gap-2 md:grid-cols-[2fr_1fr_1fr_3fr]"
                                    >
                                        {stageCheck('certifications', row, i)}
                                        <span className="text-xs text-muted-foreground">
                                            {row.team}
                                        </span>
                                        <Input
                                            type="date"
                                            value={row.due_date ?? ''}
                                            disabled={readOnly}
                                            aria-label={t(
                                                'qco_form.row.due_date',
                                            )}
                                            onChange={(e) =>
                                                patchRow('certifications', i, {
                                                    due_date: e.target.value,
                                                })
                                            }
                                        />
                                        <Input
                                            value={row.note ?? ''}
                                            placeholder={t(
                                                'qco_form.row.risk_identification',
                                            )}
                                            disabled={readOnly}
                                            onChange={(e) =>
                                                patchRow('certifications', i, {
                                                    note: e.target.value,
                                                })
                                            }
                                        />
                                    </div>
                                ))}
                            </CardContent>
                        </Card>
                    </>
                )}

                {section === 'confirmation' && (
                    <Card>
                        <CardHeader>
                            <CardTitle>
                                {t('qco_form.section.confirmation')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-2">
                            {data.validation_stage.map((row, i) => (
                                <div
                                    key={row.key}
                                    className="grid items-center gap-2 md:grid-cols-[2fr_1.2fr_auto_2fr_2fr]"
                                >
                                    {stageCheck('validation_stage', row, i)}
                                    <span className="text-xs text-muted-foreground">
                                        {row.team}
                                    </span>
                                    <label className="flex items-center gap-1.5 text-xs">
                                        <Checkbox
                                            checked={Boolean(row.done)}
                                            disabled={readOnly}
                                            onCheckedChange={(v) =>
                                                patchRow(
                                                    'validation_stage',
                                                    i,
                                                    {
                                                        done: v === true,
                                                    },
                                                )
                                            }
                                        />
                                        {t('qco_form.row.done')}
                                    </label>
                                    <Input
                                        value={row.note ?? ''}
                                        placeholder={t(
                                            'qco_form.row.risk_identification',
                                        )}
                                        disabled={readOnly}
                                        onChange={(e) =>
                                            patchRow('validation_stage', i, {
                                                note: e.target.value,
                                            })
                                        }
                                    />
                                    <Input
                                        value={row.link ?? ''}
                                        placeholder={t('qco_form.row.link')}
                                        disabled={readOnly}
                                        onChange={(e) =>
                                            patchRow('validation_stage', i, {
                                                link: e.target.value,
                                            })
                                        }
                                    />
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                )}

                {section === 'qco' && (
                    <>
                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    {t('qco_form.section.manufacturing')}
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-2">
                                {data.manufacturing_stage.map((row, i) => (
                                    <div
                                        key={row.key}
                                        className="grid items-center gap-2 md:grid-cols-[2fr_1.2fr_1fr_3fr]"
                                    >
                                        {stageCheck(
                                            'manufacturing_stage',
                                            row,
                                            i,
                                        )}
                                        <span className="text-xs text-muted-foreground">
                                            {row.team}
                                        </span>
                                        <Select
                                            value={row.need_risk || NONE}
                                            disabled={readOnly}
                                            onValueChange={(v) =>
                                                patchRow(
                                                    'manufacturing_stage',
                                                    i,
                                                    {
                                                        need_risk:
                                                            v === NONE ? '' : v,
                                                    },
                                                )
                                            }
                                        >
                                            <SelectTrigger>
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value={NONE}>
                                                    {t(
                                                        'qco_form.row.need_risk',
                                                    )}
                                                </SelectItem>
                                                <SelectItem value="YES">
                                                    YES
                                                </SelectItem>
                                                <SelectItem value="NO">
                                                    NO
                                                </SelectItem>
                                            </SelectContent>
                                        </Select>
                                        <Input
                                            value={row.note ?? ''}
                                            placeholder={t(
                                                'qco_form.row.risk_identification',
                                            )}
                                            disabled={readOnly}
                                            onChange={(e) =>
                                                patchRow(
                                                    'manufacturing_stage',
                                                    i,
                                                    {
                                                        note: e.target.value,
                                                    },
                                                )
                                            }
                                        />
                                    </div>
                                ))}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    {t('qco_form.section.category')}
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-4 md:grid-cols-2">
                                {template.categoryFields.map((c) => (
                                    <div key={c.key} className="space-y-1.5">
                                        <Label>{c.label}</Label>
                                        <Input
                                            value={data.category[c.key] ?? ''}
                                            disabled={readOnly}
                                            onChange={(e) =>
                                                setData('category', {
                                                    ...data.category,
                                                    [c.key]: e.target.value,
                                                })
                                            }
                                        />
                                    </div>
                                ))}
                            </CardContent>
                        </Card>

                        {(['approvals', 'final_status'] as const).map(
                            (block) => (
                                <Card key={block}>
                                    <CardHeader>
                                        <CardTitle>
                                            {t(
                                                block === 'approvals'
                                                    ? 'qco_form.section.approvals'
                                                    : 'qco_form.section.final',
                                            )}
                                        </CardTitle>
                                        {block === 'approvals' && (
                                            <p className="text-xs text-muted-foreground">
                                                {t('qco_form.approval_note')}
                                            </p>
                                        )}
                                    </CardHeader>
                                    <CardContent className="space-y-3">
                                        {data[block].map((row, i) => (
                                            <div
                                                key={row.key}
                                                className="grid items-center gap-2 border-b pb-3 md:grid-cols-[2fr_1.2fr_1.2fr_3fr_1.5fr_1.2fr]"
                                            >
                                                <span className="text-sm font-medium">
                                                    {row.label}
                                                </span>
                                                <Select
                                                    value={row.status || NONE}
                                                    disabled={readOnly}
                                                    onValueChange={(v) =>
                                                        patchApproval(
                                                            block,
                                                            i,
                                                            {
                                                                status:
                                                                    v === NONE
                                                                        ? ''
                                                                        : v,
                                                            },
                                                        )
                                                    }
                                                >
                                                    <SelectTrigger>
                                                        <SelectValue />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        <SelectItem
                                                            value={NONE}
                                                        >
                                                            {t(
                                                                'qco_form.approval.status',
                                                            )}
                                                        </SelectItem>
                                                        {template.approvalStatuses.map(
                                                            (s) => (
                                                                <SelectItem
                                                                    key={s}
                                                                    value={s}
                                                                >
                                                                    {t(
                                                                        `qco_form.approval.${s}`,
                                                                    )}
                                                                </SelectItem>
                                                            ),
                                                        )}
                                                    </SelectContent>
                                                </Select>
                                                <Input
                                                    type="date"
                                                    value={row.postpone_until}
                                                    disabled={
                                                        readOnly ||
                                                        row.status !==
                                                            'Postpone'
                                                    }
                                                    aria-label={t(
                                                        'qco_form.approval.postpone_until',
                                                    )}
                                                    onChange={(e) =>
                                                        patchApproval(
                                                            block,
                                                            i,
                                                            {
                                                                postpone_until:
                                                                    e.target
                                                                        .value,
                                                            },
                                                        )
                                                    }
                                                />
                                                <Input
                                                    value={row.comment}
                                                    placeholder={t(
                                                        'qco_form.approval.comment',
                                                    )}
                                                    disabled={readOnly}
                                                    onChange={(e) =>
                                                        patchApproval(
                                                            block,
                                                            i,
                                                            {
                                                                comment:
                                                                    e.target
                                                                        .value,
                                                            },
                                                        )
                                                    }
                                                />
                                                <Input
                                                    value={row.signed_by}
                                                    placeholder={t(
                                                        'qco_form.approval.signed_by',
                                                    )}
                                                    disabled={readOnly}
                                                    onChange={(e) =>
                                                        patchApproval(
                                                            block,
                                                            i,
                                                            {
                                                                signed_by:
                                                                    e.target
                                                                        .value,
                                                            },
                                                        )
                                                    }
                                                />
                                                <Input
                                                    type="date"
                                                    value={row.signed_at}
                                                    aria-label={t(
                                                        'qco_form.approval.signed_at',
                                                    )}
                                                    disabled={readOnly}
                                                    onChange={(e) =>
                                                        patchApproval(
                                                            block,
                                                            i,
                                                            {
                                                                signed_at:
                                                                    e.target
                                                                        .value,
                                                            },
                                                        )
                                                    }
                                                />
                                            </div>
                                        ))}
                                    </CardContent>
                                </Card>
                            ),
                        )}

                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    {t('qco_form.section.notes')}
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <Textarea
                                    value={data.notes}
                                    disabled={readOnly}
                                    onChange={(e) =>
                                        setData('notes', e.target.value)
                                    }
                                />
                                <InputError message={err.notes} />
                            </CardContent>
                        </Card>
                    </>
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
