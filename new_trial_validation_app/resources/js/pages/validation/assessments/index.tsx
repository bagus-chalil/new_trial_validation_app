import { Form, Head, Link, router } from '@inertiajs/react';
import { ClipboardList, Pencil, Plus, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import ValidationAssessmentController from '@/actions/App/Http/Controllers/ValidationAssessmentController';
import ValidationFase3Controller from '@/actions/App/Http/Controllers/ValidationFase3Controller';
import { Combobox } from '@/components/combobox';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { FgPicker, FgVerifiedBadge } from '@/components/fg-picker';
import type { FgDetail, FgOption } from '@/components/fg-picker';
import { FilterBar, FilterField, FilterSelect } from '@/components/filter-bar';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { FgFormDialog } from '@/components/master-data/fg-form-dialog';
import { MultiSelect } from '@/components/multi-select';
import type { MultiSelectOption } from '@/components/multi-select';
import { PaginationFooter } from '@/components/pagination-footer';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { CustomerBrandFields } from '@/components/validation/customer-brand-fields';
import type { CustomerOption } from '@/components/validation/customer-brand-fields';
import { useTranslation } from '@/hooks/use-translation';
import { journeyTypeLabel } from '@/lib/journey';
import { show as journeyShow } from '@/routes/journey';
import { index as assessmentsIndex } from '@/routes/validation/assessments';
import type { Paginated } from '@/types';

type Row = {
    id: number;
    case_id: number;
    case_no: string | null;
    case_type: string | null;
    product_id: number | null;
    product_name: string;
    finish_good_code: string | null;
    receive_date: string | null;
    client: string;
    brand: string | null;
    sales_date: string | null;
    sales_month: string | null;
    qty_po: number | null;
    qty_po_text: string | null;
    qco_no: string | null;
    qco_link: string | null;
    pm_received_date: string | null;
    bulk_received_date: string | null;
    bulk_na: boolean;
    packaging_type: string;
    validation_scope: string[];
    recommended_machine: string;
    sku_name: string;
    fg_code: string | null;
    fg_name: string | null;
    fg_verified: boolean | null;
    pm_codes: string[];
    bulk_codes: string[];
    risk_locked: boolean;
    risk_level: string;
    notes: string | null;
    trial_count: number;
};

type Filters = {
    q: string;
    case_type: string;
    risk_level: string;
    client: string;
    packaging_type: string;
    sales_month: string;
    receive_from: string;
    receive_to: string;
};

type PageProps = {
    assessments: Paginated<Row>;
    filters: Filters;
    products: { id: number; product_name: string; finish_good_code: string }[];
    customers: CustomerOption[];
    masterOptions: {
        product_type: string[];
        validation_scope: string[];
        machine_used: string[];
    };
    caseTypes: string[];
    riskLevels: string[];
    can: { create: boolean; delete: boolean; manageMasterData: boolean };
    fgPmOptions?: MultiSelectOption[];
    completeCase: {
        id: number;
        case_no: string;
        case_type: string;
        product_id: number | null;
        product_name: string;
    } | null;
    // "Buat Assessment dari Check Tooling / Improvement".
    source: AssessmentSource | null;
    // "Mulai Journey Baru" opens the create dialog at once.
    startNew?: boolean;
};

type AssessmentSource = {
    kind: 'tooling' | 'improvement';
    id: number;
    label: string;
    existing_case_id: number | null;
    values: {
        sku_name: string;
        client: string;
        receive_date: string | null;
        qty_po: number | null;
        packaging_type: string;
        recommended_machine: string;
        risk_level: string;
        notes: string;
    };
};

function riskClassName(risk: string): string {
    switch (risk) {
        case 'High':
            return 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-200';
        case 'Medium':
            return 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200';
        default:
            return 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-200';
    }
}

type CompleteCase = NonNullable<PageProps['completeCase']>;

function AssessmentDialog({
    editing,
    forCase,
    source,
    open,
    onOpenChange,
    masterOptions,
    caseTypes,
    riskLevels,
    customers,
    canManageMasterData,
    fgPmOptions,
}: {
    canManageMasterData: boolean;
    fgPmOptions: MultiSelectOption[] | undefined;
    editing: Row | null;
    forCase: CompleteCase | null;
    source: AssessmentSource | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    masterOptions: PageProps['masterOptions'];
    caseTypes: string[];
    riskLevels: string[];
    customers: CustomerOption[];
}) {
    const { t } = useTranslation();
    // The product follows the FG on the server; an existing one is only kept
    // while the FG is left as it was (editing / completing a Case).
    const productId = String(editing?.product_id ?? forCase?.product_id ?? '');
    const [skuName, setSkuName] = useState(
        editing?.sku_name ??
            editing?.product_name ??
            source?.values.sku_name ??
            '',
    );
    const [packaging, setPackaging] = useState(
        editing?.packaging_type ?? source?.values.packaging_type ?? '',
    );
    const [scope, setScope] = useState<string[]>(
        editing?.validation_scope ?? [],
    );
    const [fgCode, setFgCode] = useState(editing?.fg_code ?? '');
    const [fgLabel, setFgLabel] = useState<string | null>(
        editing?.fg_name ?? null,
    );
    const [fgVerified, setFgVerified] = useState<boolean | null>(
        editing?.fg_verified ?? null,
    );
    // Piloting #6: Bulk / PM codes are no longer asked here. Old values are
    // kept as hidden inputs while the FG stays the same.
    const [bulkCodes, setBulkCodes] = useState<string[]>(
        editing?.bulk_codes ?? [],
    );
    const [pmCodes, setPmCodes] = useState<string[]>(editing?.pm_codes ?? []);
    // Piloting #8: Bulk may be N/A (no new bulk for this trial).
    const [bulkNa, setBulkNa] = useState<boolean>(editing?.bulk_na ?? false);
    const [fgDetail, setFgDetail] = useState<FgDetail | null>(null);
    const [fgRefresh, setFgRefresh] = useState(0);
    const fgMissing = (fgDetail?.missing ?? []).filter(
        (m) => !(m === 'bulk' && bulkNa),
    );

    useEffect(() => {
        if (fgCode === '') {
            return;
        }

        fetch(ValidationFase3Controller.fgDetail(fgCode).url, {
            headers: { Accept: 'application/json' },
        })
            .then((r) => (r.ok ? r.json() : null))
            .then((d: FgDetail | null) => {
                if (d) {
                    setFgLabel(d.name);
                    setFgVerified(d.is_verified);
                    setFgDetail(d);
                }
            })
            .catch(() => undefined);
    }, [fgCode, fgRefresh]);

    function pickFg(fg: FgOption | null) {
        setFgCode(fg?.fg_code ?? '');
        setFgDetail(null);

        if (fg && skuName.trim() === '') {
            setSkuName(fg.name);
        }

        setFgLabel(fg?.name ?? null);
        setFgVerified(fg ? fg.is_verified : null);
        setBulkCodes([]);
        setPmCodes([]);
    }

    const keepProduct =
        productId !== '' &&
        (fgCode === '' || fgCode === (editing?.fg_code ?? ''));

    const formProps = editing
        ? ValidationAssessmentController.update.form(editing.id)
        : ValidationAssessmentController.store.form();
    // "FG not there yet?" — the FG form opens on top of this dialog, no new tab.
    const [fgDialogOpen, setFgDialogOpen] = useState(false);
    // Completing an existing FG that lacks product type / Bulk / PM in the master.
    const [fgEditOpen, setFgEditOpen] = useState(false);

    function openFgDialog() {
        setFgDialogOpen(true);

        if (fgPmOptions === undefined) {
            router.reload({ only: ['fgPmOptions'] });
        }
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[92vh] gap-0 overflow-y-auto p-0 sm:max-w-4xl">
                <DialogHeader className="sticky top-0 z-10 flex-row items-center gap-3 border-b bg-gradient-to-r from-brand/10 via-background to-background px-6 py-4 backdrop-blur">
                    <span className="flex size-10 shrink-0 animate-in items-center justify-center rounded-xl bg-brand text-white shadow-sm duration-300 zoom-in-50">
                        <ClipboardList className="size-5" />
                    </span>
                    <DialogTitle className="text-lg font-semibold tracking-tight">
                        {editing
                            ? t('assessment.edit')
                            : forCase
                              ? t('assessment.complete.title', {
                                    case: forCase.case_no,
                                })
                              : t('assessment.add')}
                    </DialogTitle>
                </DialogHeader>
                <Form
                    {...formProps}
                    options={{ preserveScroll: true }}
                    onSuccess={() => onOpenChange(false)}
                    className="space-y-5 px-6 pt-5"
                >
                    {({ errors, processing }) => (
                        <>
                            {forCase && (
                                <input
                                    type="hidden"
                                    name="case_id"
                                    value={forCase.id}
                                />
                            )}
                            {source && (
                                <input
                                    type="hidden"
                                    name={`from_${source.kind}_id`}
                                    value={source.id}
                                />
                            )}
                            {source && (
                                <p className="rounded-md border bg-muted/40 p-3 text-sm">
                                    {t(
                                        `assessment.from_source.${source.kind}`,
                                        {
                                            label: source.label,
                                        },
                                    )}
                                </p>
                            )}
                            <InputError
                                message={
                                    errors.from_tooling_id ??
                                    errors.from_improvement_id
                                }
                            />
                            {keepProduct && (
                                <input
                                    type="hidden"
                                    name="product_id"
                                    value={productId}
                                />
                            )}
                            <input
                                type="hidden"
                                name="packaging_type"
                                value={packaging}
                            />
                            <input
                                type="hidden"
                                name="recommended_machine"
                                value={
                                    editing?.recommended_machine ??
                                    source?.values.recommended_machine ??
                                    ''
                                }
                            />
                            {scope.map((value) => (
                                <input
                                    key={value}
                                    type="hidden"
                                    name="validation_scope[]"
                                    value={value}
                                />
                            ))}
                            <input
                                type="hidden"
                                name="fg_code"
                                value={fgCode}
                            />
                            {bulkCodes.map((code) => (
                                <input
                                    key={code}
                                    type="hidden"
                                    name="bulk_codes[]"
                                    value={code}
                                />
                            ))}
                            {pmCodes.map((code) => (
                                <input
                                    key={code}
                                    type="hidden"
                                    name="pm_codes[]"
                                    value={code}
                                />
                            ))}
                            {editing?.risk_locked && (
                                <input
                                    type="hidden"
                                    name="risk_level"
                                    value={editing.risk_level}
                                />
                            )}

                            <div className="grid gap-x-5 gap-y-4 sm:grid-cols-2 [&_input]:transition-all [&_input:focus-visible]:shadow-md [&_label]:text-[11px] [&_label]:font-semibold [&_label]:tracking-wide [&_label]:text-muted-foreground [&_label]:uppercase [&>*]:animate-in [&>*]:content-start [&>*]:transition-shadow [&>*]:duration-300 [&>*]:fill-mode-backwards [&>*]:fade-in [&>*]:slide-in-from-bottom-2">
                                {!editing && !forCase && (
                                    <div className="grid gap-2 sm:col-span-2">
                                        <Label htmlFor="case_type">
                                            {t('assessment.form.case_type')}
                                        </Label>
                                        <Select
                                            name="case_type"
                                            defaultValue={caseTypes[0]}
                                        >
                                            <SelectTrigger
                                                id="case_type"
                                                className="w-full"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {caseTypes.map((type) => (
                                                    <SelectItem
                                                        key={type}
                                                        value={type}
                                                    >
                                                        {journeyTypeLabel(
                                                            t,
                                                            type,
                                                        )}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <p className="text-xs text-muted-foreground">
                                            {t(
                                                'assessment.form.case_type_hint',
                                            )}
                                        </p>
                                        <InputError
                                            message={errors.case_type}
                                        />
                                    </div>
                                )}

                                <div className="grid min-w-0 grid-cols-[minmax(0,1fr)] gap-2 sm:col-span-2">
                                    <Label>
                                        {t('assessment.form.fg')}{' '}
                                        <FgVerifiedBadge
                                            verified={fgVerified}
                                        />
                                    </Label>
                                    <FgPicker
                                        value={fgCode}
                                        selectedLabel={fgLabel}
                                        onChange={pickFg}
                                        searchUrl={
                                            ValidationFase3Controller.fgSearch()
                                                .url
                                        }
                                        invalid={Boolean(errors.fg_code)}
                                    />
                                    <p className="text-xs text-muted-foreground">
                                        {t('assessment.form.fg_hint')}
                                    </p>
                                    {canManageMasterData ? (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            className="w-fit border-primary/40 text-primary"
                                            onClick={openFgDialog}
                                        >
                                            <Plus className="size-4" />
                                            {t(
                                                'central_master.add_from_assessment',
                                            )}
                                        </Button>
                                    ) : (
                                        <p className="text-xs text-muted-foreground">
                                            {t(
                                                'central_master.add_from_assessment_ask',
                                            )}
                                        </p>
                                    )}
                                    {fgCode !== '' &&
                                        fgDetail?.ierp_item_type && (
                                            <p className="text-sm">
                                                <span className="text-muted-foreground">
                                                    {t(
                                                        'assessment.form.product_type_ierp',
                                                    )}
                                                    :{' '}
                                                </span>
                                                {fgDetail.ierp_item_type}
                                            </p>
                                        )}
                                    {fgCode !== '' && fgMissing.length > 0 && (
                                        <div className="flex flex-wrap items-center gap-2 rounded-md border border-amber-300 bg-amber-50 p-2 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100">
                                            <span>
                                                {t(
                                                    'central_master.incomplete',
                                                    {
                                                        fields: fgMissing
                                                            .map((m) =>
                                                                t(
                                                                    `central_master.missing.${m}`,
                                                                ),
                                                            )
                                                            .join(', '),
                                                    },
                                                )}
                                            </span>
                                            {canManageMasterData ? (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() => {
                                                        setFgEditOpen(true);

                                                        if (
                                                            fgPmOptions ===
                                                            undefined
                                                        ) {
                                                            router.reload({
                                                                only: [
                                                                    'fgPmOptions',
                                                                ],
                                                            });
                                                        }
                                                    }}
                                                >
                                                    {t(
                                                        'central_master.complete_now',
                                                    )}
                                                </Button>
                                            ) : (
                                                <span>
                                                    {t(
                                                        'central_master.complete_ask',
                                                    )}
                                                </span>
                                            )}
                                        </div>
                                    )}
                                    <InputError message={errors.fg_code} />
                                </div>

                                <div className="grid gap-2 sm:col-span-2">
                                    <Label htmlFor="sku_name">
                                        {t('assessment.form.sku_name')}
                                    </Label>
                                    <Input
                                        id="sku_name"
                                        name="sku_name"
                                        value={skuName}
                                        onChange={(e) =>
                                            setSkuName(e.target.value)
                                        }
                                    />
                                    <p className="text-xs text-muted-foreground">
                                        {t('assessment.form.sku_name_hint')}
                                    </p>
                                    <InputError message={errors.sku_name} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="receive_date">
                                        {t('assessment.form.receive_date')}
                                    </Label>
                                    <Input
                                        id="receive_date"
                                        name="receive_date"
                                        type="date"
                                        defaultValue={
                                            editing?.receive_date ??
                                            source?.values.receive_date ??
                                            ''
                                        }
                                    />
                                    <InputError message={errors.receive_date} />
                                </div>

                                <CustomerBrandFields
                                    customers={customers}
                                    customerName="client"
                                    defaultCustomer={
                                        editing?.client ??
                                        source?.values.client ??
                                        ''
                                    }
                                    defaultBrand={editing?.brand ?? ''}
                                    errors={errors}
                                />

                                <div className="grid gap-2">
                                    <Label htmlFor="sales_date">
                                        {t('assessment.form.sales_date')}
                                    </Label>
                                    <Input
                                        id="sales_date"
                                        name="sales_date"
                                        type="date"
                                        defaultValue={
                                            editing?.sales_date ??
                                            (editing?.sales_month
                                                ? `${editing.sales_month}-01`
                                                : '')
                                        }
                                    />
                                    <InputError
                                        message={
                                            errors.sales_date ??
                                            errors.sales_month
                                        }
                                    />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="qty_po_text">
                                        {t('assessment.form.qty_po')}
                                    </Label>
                                    <Input
                                        id="qty_po_text"
                                        name="qty_po_text"
                                        maxLength={60}
                                        placeholder="5,000/sku"
                                        defaultValue={
                                            editing?.qty_po_text ??
                                            (source?.values.qty_po != null
                                                ? String(source.values.qty_po)
                                                : '')
                                        }
                                    />
                                    <p className="text-xs text-muted-foreground">
                                        {t('assessment.form.qty_po_hint')}
                                    </p>
                                    <InputError message={errors.qty_po_text} />
                                </div>

                                <div className="grid min-w-0 gap-2">
                                    <Label>
                                        {t('assessment.form.packaging_type')}
                                    </Label>
                                    <Combobox
                                        options={masterOptions.product_type.map(
                                            (name) => ({
                                                value: name,
                                                label: name,
                                            }),
                                        )}
                                        value={packaging}
                                        onChange={setPackaging}
                                        aria-invalid={Boolean(
                                            errors.packaging_type,
                                        )}
                                    />
                                    <InputError
                                        message={errors.packaging_type}
                                    />
                                </div>

                                <div className="grid min-w-0 gap-2 sm:col-span-2">
                                    <Label>
                                        {t('assessment.form.validation_scope')}
                                    </Label>
                                    <MultiSelect
                                        options={masterOptions.validation_scope.map(
                                            (name) => ({
                                                value: name,
                                                label: name,
                                            }),
                                        )}
                                        value={scope}
                                        onChange={setScope}
                                        aria-invalid={Boolean(
                                            errors.validation_scope,
                                        )}
                                    />
                                    <InputError
                                        message={errors.validation_scope}
                                    />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="qco_no">
                                        {t('assessment.form.qco_no')}
                                    </Label>
                                    <Input
                                        id="qco_no"
                                        name="qco_no"
                                        maxLength={80}
                                        defaultValue={editing?.qco_no ?? ''}
                                    />
                                    <InputError message={errors.qco_no} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="qco_link">
                                        {t('assessment.form.qco_link')}
                                    </Label>
                                    <Input
                                        id="qco_link"
                                        name="qco_link"
                                        maxLength={500}
                                        defaultValue={editing?.qco_link ?? ''}
                                    />
                                    <InputError message={errors.qco_link} />
                                </div>

                                <div className="grid content-start gap-2">
                                    <Label htmlFor="pm_received_date">
                                        {t('assessment.form.pm_received_date')}
                                    </Label>
                                    <Input
                                        id="pm_received_date"
                                        name="pm_received_date"
                                        type="date"
                                        defaultValue={
                                            editing?.pm_received_date ?? ''
                                        }
                                    />
                                    <InputError
                                        message={errors.pm_received_date}
                                    />
                                </div>

                                <div className="grid content-start gap-2">
                                    <Label htmlFor="bulk_received_date">
                                        {t(
                                            'assessment.form.bulk_received_date',
                                        )}
                                    </Label>
                                    <Input
                                        id="bulk_received_date"
                                        name={
                                            bulkNa
                                                ? undefined
                                                : 'bulk_received_date'
                                        }
                                        type="date"
                                        disabled={bulkNa}
                                        defaultValue={
                                            editing?.bulk_received_date ?? ''
                                        }
                                    />
                                    <label className="flex items-center gap-2 text-sm">
                                        <Checkbox
                                            checked={bulkNa}
                                            onCheckedChange={(v) =>
                                                setBulkNa(v === true)
                                            }
                                        />
                                        {t('assessment.form.bulk_na')}
                                    </label>
                                    <input
                                        type="hidden"
                                        name="bulk_na"
                                        value={bulkNa ? '1' : '0'}
                                    />
                                    <InputError
                                        message={errors.bulk_received_date}
                                    />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="risk_level">
                                        {t('assessment.form.risk_level')}
                                    </Label>
                                    <Select
                                        name={
                                            editing?.risk_locked
                                                ? undefined
                                                : 'risk_level'
                                        }
                                        disabled={editing?.risk_locked}
                                        defaultValue={
                                            editing?.risk_level ??
                                            source?.values.risk_level ??
                                            'Medium'
                                        }
                                    >
                                        <SelectTrigger
                                            id="risk_level"
                                            className="w-full"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {riskLevels.map((level) => (
                                                <SelectItem
                                                    key={level}
                                                    value={level}
                                                >
                                                    {t(
                                                        `assessment.risk.${level}`,
                                                    )}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <p className="text-xs text-muted-foreground">
                                        {editing?.risk_locked
                                            ? t('assessment.form.risk_locked')
                                            : t('assessment.form.risk_hint')}
                                    </p>
                                    <InputError message={errors.risk_level} />
                                </div>

                                <p className="text-xs text-muted-foreground sm:col-span-2">
                                    {t('assessment.form.received_hint')}
                                </p>

                                <div className="grid gap-2 sm:col-span-2">
                                    <Label htmlFor="notes">
                                        {t('assessment.form.notes')}
                                    </Label>
                                    <Textarea
                                        id="notes"
                                        name="notes"
                                        defaultValue={
                                            editing?.notes ??
                                            source?.values.notes ??
                                            ''
                                        }
                                    />
                                    <InputError message={errors.notes} />
                                </div>
                            </div>

                            <DialogFooter className="sticky bottom-0 -mx-6 border-t bg-background/90 px-6 py-3 backdrop-blur">
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    className="min-w-32 transition-transform active:scale-95"
                                >
                                    {t('assessment.form.save')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
                {fgEditOpen && fgDetail && (
                    <FgFormDialog
                        open
                        onOpenChange={(o) => {
                            setFgEditOpen(o);

                            if (!o) {
                                setFgRefresh((n) => n + 1);
                            }
                        }}
                        row={{
                            id: fgDetail.id,
                            fg_code: fgDetail.fg_code,
                            name: fgDetail.name,
                            product_type: fgDetail.product_type,
                            bulks: fgDetail.bulks.map((b) => ({
                                code: b.code,
                                primary: Boolean(b.primary),
                            })),
                            pm_codes: fgDetail.pms.map((p) => p.code),
                        }}
                        pmOptions={fgPmOptions ?? []}
                        idPrefix="assessment_edit_fg"
                        errorBag="assessmentEditFg"
                    />
                )}
                {fgDialogOpen && (
                    <FgFormDialog
                        open
                        onOpenChange={setFgDialogOpen}
                        row={null}
                        pmOptions={fgPmOptions ?? []}
                        idPrefix="assessment_new_fg"
                        errorBag="assessmentNewFg"
                        onSaved={(fg) => pickFg({ ...fg, is_verified: false })}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}

export default function AssessmentsIndex({
    assessments,
    filters,
    masterOptions,
    caseTypes,
    riskLevels,
    customers,
    can,
    completeCase,
    startNew,
    source,
    fgPmOptions,
}: PageProps) {
    const { t, formatDateOnly } = useTranslation();
    const [form, setForm] = useState<Filters>(filters);
    const [dialog, setDialog] = useState<{
        row: Row | null;
        forCase: CompleteCase | null;
        source: AssessmentSource | null;
    } | null>(() => {
        if (!can.create) {
            return null;
        }

        if (completeCase) {
            return { row: null, forCase: completeCase, source: null };
        }

        if (source || startNew) {
            return { row: null, forCase: null, source };
        }

        return null;
    });
    const url = assessmentsIndex().url;

    function submit(e: FormEvent) {
        e.preventDefault();
        router.get(url, form, { preserveState: true, replace: true });
    }

    return (
        <>
            <Head title={t('assessment.title')} />

            <div className="space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title={t('assessment.title')}
                        description={t('assessment.description')}
                    />
                    {can.create && (
                        <Button
                            className="gap-1.5"
                            onClick={() =>
                                setDialog({
                                    row: null,
                                    forCase: null,
                                    source: null,
                                })
                            }
                        >
                            <Plus className="size-4" />
                            {t('assessment.add')}
                        </Button>
                    )}
                </div>

                <FilterBar
                    searchValue={form.q}
                    onSearchChange={(value) => setForm({ ...form, q: value })}
                    searchPlaceholder={t('assessment.search_placeholder')}
                    onSubmit={submit}
                    onReset={() => router.get(url)}
                    hasActiveFilters={Object.values(filters).some(Boolean)}
                >
                    <FilterSelect
                        label={t('assessment.form.case_type')}
                        value={form.case_type}
                        onChange={(case_type) =>
                            setForm({ ...form, case_type })
                        }
                        placeholder={t('assessment.filters.all_types')}
                        options={caseTypes.map((type) => ({
                            value: type,
                            label: journeyTypeLabel(t, type),
                        }))}
                    />
                    <FilterSelect
                        label={t('assessment.form.risk_level')}
                        value={form.risk_level}
                        onChange={(risk_level) =>
                            setForm({ ...form, risk_level })
                        }
                        placeholder={t('assessment.filters.all_risks')}
                        options={riskLevels.map((level) => ({
                            value: level,
                            label: t(`assessment.risk.${level}`),
                        }))}
                    />
                    <FilterSelect
                        label={t('assessment.filters.packaging')}
                        value={form.packaging_type}
                        onChange={(packaging_type) =>
                            setForm({ ...form, packaging_type })
                        }
                        placeholder={t('assessment.filters.all_types')}
                        options={masterOptions.product_type.map((name) => ({
                            value: name,
                            label: name,
                        }))}
                    />
                    <FilterField label={t('assessment.filters.client')}>
                        <Input
                            value={form.client}
                            onChange={(e) =>
                                setForm({ ...form, client: e.target.value })
                            }
                        />
                    </FilterField>
                    <FilterField label={t('assessment.filters.sales_month')}>
                        <Input
                            type="month"
                            value={form.sales_month}
                            onChange={(e) =>
                                setForm({
                                    ...form,
                                    sales_month: e.target.value,
                                })
                            }
                        />
                    </FilterField>
                    <FilterField label={t('assessment.filters.receive_from')}>
                        <Input
                            type="date"
                            value={form.receive_from}
                            onChange={(e) =>
                                setForm({
                                    ...form,
                                    receive_from: e.target.value,
                                })
                            }
                        />
                    </FilterField>
                    <FilterField label={t('assessment.filters.receive_to')}>
                        <Input
                            type="date"
                            value={form.receive_to}
                            onChange={(e) =>
                                setForm({
                                    ...form,
                                    receive_to: e.target.value,
                                })
                            }
                        />
                    </FilterField>
                </FilterBar>

                <Card>
                    <CardContent>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>
                                        {t('assessment.columns.case_no')}
                                    </TableHead>
                                    <TableHead>
                                        {t('assessment.columns.product')}
                                    </TableHead>
                                    <TableHead>
                                        {t('assessment.columns.client')}
                                    </TableHead>
                                    <TableHead>
                                        {t('assessment.columns.receive_date')}
                                    </TableHead>
                                    <TableHead>
                                        {t('assessment.columns.sales_month')}
                                    </TableHead>
                                    <TableHead>
                                        {t('assessment.columns.qty_po')}
                                    </TableHead>
                                    <TableHead>
                                        {t('assessment.columns.packaging')}
                                    </TableHead>
                                    <TableHead>
                                        {t('assessment.columns.risk')}
                                    </TableHead>
                                    <TableHead>
                                        {t('assessment.columns.pm_received')}
                                    </TableHead>
                                    <TableHead>
                                        {t('assessment.columns.bulk_received')}
                                    </TableHead>
                                    <TableHead>
                                        {t('assessment.columns.qco')}
                                    </TableHead>
                                    <TableHead>
                                        {t('assessment.columns.trials')}
                                    </TableHead>
                                    <TableHead>
                                        {t('assessment.columns.actions')}
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {assessments.data.map((row) => (
                                    <TableRow key={row.id}>
                                        <TableCell className="font-medium">
                                            <Link
                                                href={
                                                    journeyShow(row.case_id).url
                                                }
                                                className="text-primary underline-offset-4 hover:underline"
                                            >
                                                {row.case_no}
                                            </Link>
                                        </TableCell>
                                        <TableCell>
                                            <div>{row.product_name}</div>
                                            {row.finish_good_code && (
                                                <div className="text-xs text-muted-foreground">
                                                    {row.finish_good_code}
                                                </div>
                                            )}
                                        </TableCell>
                                        <TableCell>{row.client}</TableCell>
                                        <TableCell>
                                            {row.receive_date
                                                ? formatDateOnly(
                                                      row.receive_date,
                                                  )
                                                : '-'}
                                        </TableCell>
                                        <TableCell>
                                            {row.sales_month ?? '-'}
                                        </TableCell>
                                        <TableCell>
                                            {row.qty_po_text ?? '-'}
                                        </TableCell>
                                        <TableCell>
                                            {row.packaging_type}
                                        </TableCell>
                                        <TableCell>
                                            <Badge
                                                variant="secondary"
                                                className={riskClassName(
                                                    row.risk_level,
                                                )}
                                            >
                                                {t(
                                                    `assessment.risk.${row.risk_level}`,
                                                )}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="text-xs">
                                            {row.pm_received_date
                                                ? formatDateOnly(
                                                      row.pm_received_date,
                                                  )
                                                : '-'}
                                        </TableCell>
                                        <TableCell className="text-xs">
                                            {row.bulk_na
                                                ? t('assessment.form.na')
                                                : row.bulk_received_date
                                                  ? formatDateOnly(
                                                        row.bulk_received_date,
                                                    )
                                                  : '-'}
                                        </TableCell>
                                        <TableCell className="text-xs text-muted-foreground">
                                            {t('assessment.coming_soon')}
                                        </TableCell>
                                        <TableCell>{row.trial_count}</TableCell>
                                        <TableCell>
                                            <div className="flex gap-1">
                                                {can.create && (
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={t(
                                                            'assessment.edit',
                                                        )}
                                                        onClick={() =>
                                                            setDialog({
                                                                row,
                                                                forCase: null,
                                                                source: null,
                                                            })
                                                        }
                                                    >
                                                        <Pencil className="size-4" />
                                                    </Button>
                                                )}
                                                {can.delete && (
                                                    <ConfirmDialog
                                                        trigger={
                                                            <Button
                                                                variant="ghost"
                                                                size="icon"
                                                                aria-label={t(
                                                                    'assessment.delete.confirm',
                                                                )}
                                                            >
                                                                <Trash2 className="size-4" />
                                                            </Button>
                                                        }
                                                        title={t(
                                                            'assessment.delete.title',
                                                        )}
                                                        description={t(
                                                            'assessment.delete.description',
                                                        )}
                                                        confirmLabel={t(
                                                            'assessment.delete.confirm',
                                                        )}
                                                        formProps={ValidationAssessmentController.destroy.form(
                                                            row.id,
                                                        )}
                                                    />
                                                )}
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))}
                                {assessments.data.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={13}
                                            className="p-4 text-center text-muted-foreground"
                                        >
                                            {t('assessment.empty')}
                                        </TableCell>
                                    </TableRow>
                                )}
                            </TableBody>
                        </Table>

                        <PaginationFooter
                            url={url}
                            query={{ ...filters }}
                            currentPage={assessments.current_page}
                            lastPage={assessments.last_page}
                            total={assessments.total}
                            itemLabel={t('trials.table.item_label')}
                        />
                    </CardContent>
                </Card>
            </div>

            {dialog && (
                <AssessmentDialog
                    key={dialog.row?.id ?? 'new'}
                    editing={dialog.row}
                    forCase={dialog.forCase}
                    source={dialog.source}
                    open
                    onOpenChange={(open) => {
                        if (!open) {
                            setDialog(null);
                        }
                    }}
                    masterOptions={masterOptions}
                    caseTypes={caseTypes}
                    riskLevels={riskLevels}
                    customers={customers}
                    canManageMasterData={can.manageMasterData}
                    fgPmOptions={fgPmOptions}
                />
            )}
        </>
    );
}

AssessmentsIndex.layout = {
    breadcrumbs: [{ title: 'Validation Assessment', href: assessmentsIndex() }],
};
