import InputError from '@/components/input-error';
import { AccordionCard } from '@/components/ipc/accordion-card';
import { BatchNavList } from '@/components/ipc/batch-nav-list';
import { CameraCaptureDialog } from '@/components/ipc/camera-capture-dialog';
import { ChipToggleGroup } from '@/components/ipc/chip-toggle-group';
import { GuidedLabel as Label } from '@/components/ipc/guided-label';
import { ImMasterCard, type ImCheck } from '@/components/ipc/im-master-card';
import { PhotoLightbox } from '@/components/ipc/photo-lightbox';
import { ShelfLifeInput } from '@/components/ipc/shelf-life-input';
import { StartupAiCard, type Status as StartupAiStatus } from '@/components/ipc/startup-ai-card';
import { StickySaveBar } from '@/components/ipc/sticky-save-bar';
import { Toast, useToast } from '@/components/ipc/toast';
import { TwoPane } from '@/components/ipc/two-pane';
import { WorkflowForm } from '@/components/ipc/workflow-form';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { IpcShell } from '@/layouts/ipc-shell';
import { limitDecimals } from '@/lib/decimal';
import { type RecentBatch, type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Camera, CheckCircle2, ClipboardList, Lock, Trash2 } from 'lucide-react';
import { FormEventHandler, useEffect, useMemo, useState } from 'react';

interface Batch {
    id: number;
    no_batch: string;
    flow_type?: string | null;
    bulk_code: string;
    mixing_date: string | null;
    exp_date: string | null;
    shelf_life_months?: number | null;
    primary_packaging_type?: string | null;
    master_line_id: number | null;
    created_at: string;
    master_product: { product_name: string; fg_code: string; shelf_life_months?: number | null };
    master_line: { name: string; code: string } | null;
}

interface MasterLine {
    id: number;
    category: string;
    area: string;
    code: string;
    name: string;
}

interface StartupCheckData {
    id: number;
    completed_at: string | null;
    user?: { name: string } | null;
    [key: string]: unknown;
}

const PHOTO_FIELDS: { key: string; label: string; multi?: boolean }[] = [
    { key: 'im_number', label: 'IM Number' },
    { key: 'date_bulk', label: 'Label Bulk' },
    { key: 'color', label: 'Color' },
    { key: 'temperature_setting', label: 'Temperature Setting', multi: true },
];

// Photo fields that have an advisory "Baca AI" button (coding_primary is rendered in the coding block below).
// Photos the Vision Service reads in the background (see StartupAiCard).
const AI_PHOTO_FIELDS = ['im_number', 'date_bulk', 'coding_primary', 'coding_primary_2'];

// "Pemeriksaan Format Coding" block, one stacked row per tier: free-text format + actual-coding photo.
const CODING_TIERS: { tier: 'primary' | 'secondary' | 'tersier'; title: string }[] = [
    { tier: 'primary', title: 'Primer' },
    { tier: 'secondary', title: 'Sekunder' },
    { tier: 'tersier', title: 'Tersier' },
];

// EXP date = mixing date + shelf-life (months), same day of month. Mirrors
// ExpDateCalculator::expDateFromMixing() on the server (which is authoritative). The system fills EXP
// completely: when the day doesn't exist in the target month (31 Jan + 1 month, 29 Feb + 3 years) it is
// clamped to the last day of that month, never rolled into the next one.
function expFromMixing(mixing: string | null | undefined, months: number | null | undefined): string | null {
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(mixing ?? '');
    if (!match || !months || months < 1) return null;
    const [year, month, day] = [Number(match[1]), Number(match[2]), Number(match[3])];
    if (new Date(year, month - 1, day).getDate() !== day) return null;
    const total = year * 12 + (month - 1) + months;
    const targetYear = Math.floor(total / 12);
    const targetMonth = (total % 12) + 1;
    const targetDay = Math.min(day, new Date(targetYear, targetMonth, 0).getDate());
    return `${targetYear}-${String(targetMonth).padStart(2, '0')}-${String(targetDay).padStart(2, '0')}`;
}

function cameraTitle(field: string | null): string {
    const base = PHOTO_FIELDS.find((f) => f.key === field)?.label;
    if (base) return base;
    const tier = CODING_TIERS.find((c) => `coding_${c.tier}` === field);
    return tier ? `Operator (Actual Coding) ${tier.title}` : '';
}

function formatDateTime(value: string): string {
    return new Date(value).toLocaleString('id-ID', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
}

interface ChecklistGroup {
    key: string;
    fields: Record<string, string>;
    options: string[];
}

const GROUP_TITLES: Record<string, string> = {
    availability: 'Ketersediaan',
    conform: 'Conform / Not Conform',
    conform_na: 'Conform / Not Conform',
    pm_bom_match: 'PM / BOM Match',
    bulk_status: 'Status Bulk',
    identity_line_board: 'Identity Line Board',
};

const inputClass =
    'h-[46px] rounded-xl border-[1.5px] border-border bg-background px-3.5 text-[14.5px] font-semibold text-foreground placeholder:text-muted-foreground/50';

const errorBorder = 'border-destructive ring-1 ring-destructive';

export default function StartupCheckEdit({
    batch,
    startupCheck,
    isReadOnly,
    checklistGroups,
    productCheckFields,
    productCheckOptions,
    validationReportOptions,
    lines,
    photoUrls,
    startupInspectionComplete,
    visionAiEnabled,
    imCheck,
}: {
    batch: Batch;
    startupCheck: StartupCheckData | null;
    isReadOnly: boolean;
    checklistGroups: ChecklistGroup[];
    productCheckFields: Record<string, string>;
    productCheckOptions: string[];
    validationReportOptions: string[];
    lines: MasterLine[];
    photoUrls: Record<string, string | null | { id: number; url: string }[]>;
    startupInspectionComplete: boolean;
    visionAiEnabled: boolean;
    imCheck: ImCheck;
}) {
    const { props } = usePage<SharedData>();
    const recentBatches = (props.recentBatches ?? []) as RecentBatch[];
    const { message, toast } = useToast();
    const [errorFields, setErrorFields] = useState<Set<string>>(new Set());
    const [cameraField, setCameraField] = useState<string | null>(null);

    const uploadPhoto = (field: string, file: File) => {
        router.post(`/batches/${batch.id}/startup-check/photo/${field}`, { photo: file }, { forceFormData: true, preserveScroll: true });
    };

    const deletePhoto = (attachmentId: number) => {
        router.delete(`/batches/${batch.id}/startup-check/photo/${attachmentId}`, { preserveScroll: true });
    };

    const inspectorName = startupCheck?.user?.name ?? props.auth.user.name;

    const initialChecklistValues = checklistGroups.reduce<Record<string, string>>((acc, group) => {
        Object.keys(group.fields).forEach((key) => {
            acc[key] = (startupCheck?.[key] as string) ?? '';
        });
        return acc;
    }, {});

    const { data, setData, put, processing, errors } = useForm<Record<string, string | null>>({
        ...initialChecklistValues,
        mixing_date: batch.mixing_date ? batch.mixing_date.slice(0, 10) : '',
        exp_date: batch.exp_date ? batch.exp_date.slice(0, 10) : '',
        im_document_number: (startupCheck?.im_document_number as string) ?? '',
        shelf_life_months: String(batch.shelf_life_months ?? batch.master_product.shelf_life_months ?? ''),
        primary_packaging_type: batch.primary_packaging_type ?? '',
        master_line_id: batch.master_line_id ? String(batch.master_line_id) : '',
        // Comma-separated form fields filled through "Pakai saran"; lets the server label AI accuracy
        // feedback so a copied suggestion is not counted as proof the AI was right.
        ai_applied: '',
        validation_report_status: (startupCheck?.validation_report_status as string) ?? '',
        filling_range_min: (startupCheck?.filling_range_min as string) ?? '',
        filling_range_max: (startupCheck?.filling_range_max as string) ?? '',
        density: (startupCheck?.density as string) ?? '',
        density_not_applicable: startupCheck?.density_not_applicable ? '1' : '0',
        average_of_empty_bottle_weight: (startupCheck?.average_of_empty_bottle_weight as string) ?? '',
        heating: (startupCheck?.heating as string) ?? '',
        coding_format_primary: (startupCheck?.coding_format_primary as string) ?? '',
        coding_format_secondary: (startupCheck?.coding_format_secondary as string) ?? '',
        coding_format_tersier: (startupCheck?.coding_format_tersier as string) ?? '',
        coding_operator_na_primary: startupCheck?.coding_operator_na_primary ? '1' : '0',
        coding_operator_na_secondary: startupCheck?.coding_operator_na_secondary ? '1' : '0',
        coding_operator_na_tersier: startupCheck?.coding_operator_na_tersier ? '1' : '0',
        product_appearance_status: (startupCheck?.product_appearance_status as string) ?? '',
        product_leakage_test_status: (startupCheck?.product_leakage_test_status as string) ?? '',
        line_leader_name: (startupCheck?.line_leader_name as string) ?? '',
        operator_name: (startupCheck?.operator_name as string) ?? '',
        remarks: (startupCheck?.remarks as string) ?? '',
    });

    // Values typed on the form so far (not saved yet) — the advisory "Baca AI" compares against these.
    // EXP date is calculated by the system (mixing + shelf-life typed here / at batch creation) so the form
    // still works when the IM photo / AI is unavailable; OCR is only a cross-check. It is read-only, and only
    // falls back to a manual input in the rare case the date can't exist (e.g. 29 Feb + whole years).
    const shelfLifeMonths = Number(data.shelf_life_months) > 0 ? Number(data.shelf_life_months) : null;
    const computedExp = expFromMixing(data.mixing_date, shelfLifeMonths);
    const expAuto = computedExp !== null;
    useEffect(() => {
        if (computedExp !== null && data.exp_date !== computedExp) setData('exp_date', computedExp);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [computedExp]);
    const expClamped = expAuto && data.mixing_date ? data.mixing_date.slice(8, 10) !== computedExp!.slice(8, 10) : false;
    const expHint = expAuto
        ? `Dihitung sistem: Mixing Date + ${shelfLifeMonths} bulan.${expClamped ? ' Tanggal yang sama tidak ada di bulan tujuan, dipakai akhir bulan.' : ''}`
        : !shelfLifeMonths
          ? 'Isi Shelf Life dan Mixing Date, Exp Date dihitung otomatis.'
          : 'Isi Mixing Date, Exp Date dihitung otomatis.';

    const getEntered = () => ({
        mixing_date: data.mixing_date || undefined,
        exp_date: computedExp ?? undefined,
        shelf_life_months: shelfLifeMonths ?? undefined,
        packaging_type: data.primary_packaging_type || undefined,
        im_document_number: data.im_document_number?.trim() || undefined,
    });

    // Nomor IM: once the AI reads it with confidence the form fills it in and the input becomes read-only.
    // The input only stays open (manual typing) while there is no photo, the photo is unclear, or the AI is down.
    const [imLocked, setImLocked] = useState(false);
    const handleAiStatus = (status: StartupAiStatus) => {
        const imItem = status.fields.flatMap((f) => f.items ?? []).find((i) => i.key === 'im_number');
        setImLocked(imItem?.lock === true);
        const suggestion = status.fields.flatMap((f) => f.suggestions ?? []).find((s) => s.field === 'im_document_number');
        if (suggestion && !isReadOnly) {
            setData((prev) =>
                (prev.im_document_number ?? '').trim() !== ''
                    ? prev
                    : {
                          ...prev,
                          im_document_number: String(suggestion.value),
                          ai_applied: Array.from(new Set([...(prev.ai_applied ?? '').split(',').filter(Boolean), 'im_document_number'])).join(','),
                      },
            );
        }
    };

    // Packing + FG has no filling: the 4 filling parameters aren't asked and the card is "Parameter Packing".
    const isPackingFg = batch.flow_type === 'packing_fg';
    const densityNotApplicable = data.density_not_applicable === '1';
    // Heating is free text; "N/A" is stored as that literal value.
    const heatingNotApplicable = data.heating === 'N/A';
    const naButtonClass = (active: boolean) =>
        `h-[46px] shrink-0 rounded-xl border-[1.5px] px-4 text-[13.5px] font-bold transition-colors disabled:opacity-60 ${
            active ? 'border-primary bg-primary text-primary-foreground' : 'border-border bg-background text-muted-foreground hover:text-foreground'
        }`;

    const allChecklistKeys = useMemo(() => checklistGroups.flatMap((group) => Object.keys(group.fields)), [checklistGroups]);
    const answeredCount = allChecklistKeys.filter((key) => data[key]).length;
    const progressPct = allChecklistKeys.length > 0 ? Math.round((answeredCount / allChecklistKeys.length) * 100) : 0;

    // Only the fields SaveStartupCheckRequest actually requires — used to decide whether
    // this card can safely default to collapsed without hiding an unfilled required field.
    const parameterFillingComplete =
        Boolean(data.mixing_date?.trim()) &&
        Boolean(shelfLifeMonths) &&
        Boolean(data.primary_packaging_type) &&
        expAuto &&
        Boolean(data.master_line_id?.trim()) &&
        (isPackingFg || Boolean(data.average_of_empty_bottle_weight?.toString().trim())) &&
        Boolean(data.validation_report_status?.trim()) &&
        Object.keys(productCheckFields).every((key) => Boolean(data[key]));

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const empty = new Set<string>();
        if (!data.mixing_date?.trim()) empty.add('mixing_date');
        if (!data.im_document_number?.trim()) empty.add('im_document_number');
        if (!shelfLifeMonths) empty.add('shelf_life_months');
        if (!data.primary_packaging_type) empty.add('primary_packaging_type');
        if (!data.master_line_id?.trim()) empty.add('master_line_id');
        if (!data.validation_report_status?.trim()) empty.add('validation_report_status');
        if (!isPackingFg && !data.average_of_empty_bottle_weight?.toString().trim()) empty.add('average_of_empty_bottle_weight');
        Object.keys(productCheckFields).forEach((key) => {
            if (!data[key]) empty.add(key);
        });
        allChecklistKeys.forEach((key) => {
            if (!data[key]) empty.add(key);
        });
        if (!photoUrls.date_bulk) empty.add('date_bulk');
        CODING_TIERS.forEach(({ tier }) => {
            if (!String(data[`coding_format_${tier}`] ?? '').trim()) empty.add(`coding_format_${tier}`);
            if (data[`coding_operator_na_${tier}`] !== '1' && !photoUrls[`coding_${tier}`]) empty.add(`coding_${tier}`);
        });
        if (empty.size) {
            setErrorFields(empty);
            toast(`${empty.size} field wajib belum diisi`);
            return;
        }
        setErrorFields(new Set());
        put(`/batches/${batch.id}/startup-check`);
    };

    const listPane = <BatchNavList batches={recentBatches} activeId={batch.id} />;

    return (
        <IpcShell
            title="Startup Check"
            subtitle={`${batch.no_batch} · ${batch.master_product.product_name}`}
            backHref={`/batches/${batch.id}`}
            progressPct={isReadOnly ? undefined : progressPct}
            headerActions={
                isReadOnly ? (
                    <Link
                        href={`/batches/${batch.id}/${batch.flow_type === 'packing_fg' ? 'packing-check' : 'filling-check'}`}
                        className="flex h-10 items-center gap-1.5 rounded-full bg-green-100 px-3.5 text-[12.5px] font-bold text-green-800"
                    >
                        Selesai · Lanjut ke {batch.flow_type === 'packing_fg' ? 'Packing' : 'Filling'}
                    </Link>
                ) : (
                    <span className="bg-primary/[0.08] text-primary rounded-full px-3 py-1.5 text-[12.5px] font-bold whitespace-nowrap">
                        {answeredCount}/{allChecklistKeys.length}
                    </span>
                )
            }
        >
            <Head title={`Startup Check — ${batch.no_batch}`} />
            <Toast message={message} />
            <TwoPane list={listPane}>
                <WorkflowForm
                    title="Persiapan sebelum produksi"
                    description="Periksa kesiapan material dan mesin, lalu lengkapi parameter produksi. Gunakan navigasi bagian untuk berpindah tanpa mencari di seluruh form."
                    readOnly={isReadOnly}
                    onSubmit={submit}
                    className="flex flex-1 flex-col"
                >
                    <div className="flex flex-1 flex-col gap-3.5 px-5 pt-1 pb-2 md:px-8">
                        {/* Info header — mirrors the legacy screen's top info block so QC has full
                            context (product/batch/line) without navigating away. */}
                        <div className="border-border-soft bg-card grid grid-cols-2 gap-3 rounded-[20px] border p-[18px] md:grid-cols-4 md:gap-4">
                            <InfoField label="Tanggal" value={formatDateTime(batch.created_at)} />
                            <InfoField label="FG Code" value={batch.master_product.fg_code} />
                            <InfoField label="No. Batch" value={batch.no_batch} />
                            <InfoField label="Bulk Code" value={batch.bulk_code} />
                            <InfoField label="IPC ID" value={inspectorName} />
                            <InfoField label="Nama Produk" value={batch.master_product.product_name} full />
                        </div>

                        {/* Start_Inspection is a separate sub-screen reached from inside Start_Check in the
                            real legacy flow (saves independently, doesn't require this form to be saved first). */}
                        <Link
                            href={`/batches/${batch.id}/startup-inspection`}
                            className={`flex items-center justify-between rounded-[20px] border px-[18px] py-4 ${
                                startupInspectionComplete ? 'border-green-200 bg-green-50' : 'border-border-soft bg-card'
                            }`}
                        >
                            <span className="flex items-center gap-2.5">
                                <ClipboardList
                                    className={startupInspectionComplete ? 'size-[18px] text-green-700' : 'text-primary size-[18px]'}
                                    strokeWidth={2.2}
                                />
                                <span className="text-[14.5px] font-bold">Start Inspection</span>
                            </span>
                            {startupInspectionComplete ? (
                                <span className="flex items-center gap-1 text-xs font-semibold text-green-700">
                                    <CheckCircle2 className="size-3.5" strokeWidth={2.2} />
                                    Selesai
                                </span>
                            ) : (
                                <span className="text-muted-foreground/70 text-xs font-medium">Checklist OK / Partial OK / Not OK →</span>
                            )}
                        </Link>

                        {checklistGroups.map((group) => {
                            const groupTotal = Object.keys(group.fields).length;
                            const groupAnswered = Object.keys(group.fields).filter((key) => data[key]).length;
                            return (
                                <AccordionCard
                                    key={group.key}
                                    title={GROUP_TITLES[group.key] ?? group.key}
                                    progress={`${groupAnswered}/${groupTotal} terisi`}
                                    complete={groupAnswered === groupTotal}
                                >
                                    {Object.entries(group.fields).map(([key, label]) => (
                                        <div key={key} className="flex flex-col gap-2">
                                            <Label className="text-foreground text-[13px] font-semibold">{label}</Label>
                                            <div className={errorFields.has(key) ? 'outline-destructive rounded-xl outline outline-2' : ''}>
                                                <ChipToggleGroup
                                                    name={label}
                                                    options={group.options}
                                                    value={data[key] ?? ''}
                                                    onChange={(value) => {
                                                        setData(key, value);
                                                        setErrorFields((prev) => {
                                                            const n = new Set(prev);
                                                            n.delete(key);
                                                            return n;
                                                        });
                                                    }}
                                                    disabled={isReadOnly}
                                                />
                                            </div>
                                            <InputError
                                                message={
                                                    errors[key] || (errorFields.has(key) ? 'Pilih hasil pemeriksaan untuk item ini.' : undefined)
                                                }
                                            />
                                        </div>
                                    ))}
                                </AccordionCard>
                            );
                        })}

                        <AccordionCard
                            title={isPackingFg ? 'Parameter Packing' : 'Parameter Filling'}
                            complete={parameterFillingComplete}
                            defaultOpen={!parameterFillingComplete}
                        >
                            {!isPackingFg && (
                                <>
                                    <div className="flex flex-col gap-2">
                                        <Label htmlFor="filling_range_min" className="text-muted-foreground text-xs font-semibold">
                                            Filling Range Min
                                        </Label>
                                        <Input
                                            id="filling_range_min"
                                            type="number"
                                            step="0.01"
                                            className={inputClass}
                                            value={data.filling_range_min ?? ''}
                                            onChange={(e) => setData('filling_range_min', limitDecimals(e.target.value))}
                                            disabled={isReadOnly}
                                        />
                                        <InputError
                                            message={
                                                errors.filling_range_min ||
                                                (errorFields.has('filling_range_min') ? 'Wajib diisi sebelum melanjutkan.' : undefined)
                                            }
                                        />
                                    </div>
                                    <div className="flex flex-col gap-2">
                                        <Label htmlFor="filling_range_max" className="text-muted-foreground text-xs font-semibold">
                                            Filling Range Max
                                        </Label>
                                        <Input
                                            id="filling_range_max"
                                            type="number"
                                            step="0.01"
                                            className={inputClass}
                                            value={data.filling_range_max ?? ''}
                                            onChange={(e) => setData('filling_range_max', limitDecimals(e.target.value))}
                                            disabled={isReadOnly}
                                        />
                                        <InputError
                                            message={
                                                errors.filling_range_max ||
                                                (errorFields.has('filling_range_max') ? 'Wajib diisi sebelum melanjutkan.' : undefined)
                                            }
                                        />
                                    </div>
                                    <div className="flex flex-col gap-2">
                                        <Label htmlFor="density" className="text-muted-foreground text-xs font-semibold">
                                            Density
                                        </Label>
                                        <div className="flex gap-2">
                                            <Input
                                                id="density"
                                                type={densityNotApplicable ? 'text' : 'number'}
                                                step="0.0001"
                                                className={`${inputClass} flex-1`}
                                                value={densityNotApplicable ? 'N/A' : (data.density ?? '')}
                                                onChange={(e) => setData('density', limitDecimals(e.target.value, 4))}
                                                disabled={isReadOnly || densityNotApplicable}
                                            />
                                            <button
                                                type="button"
                                                aria-pressed={densityNotApplicable}
                                                onClick={() =>
                                                    setData({ ...data, density_not_applicable: densityNotApplicable ? '0' : '1', density: '' })
                                                }
                                                disabled={isReadOnly}
                                                className={`h-[46px] shrink-0 rounded-xl border-[1.5px] px-4 text-[13.5px] font-bold transition-colors disabled:opacity-60 ${
                                                    densityNotApplicable
                                                        ? 'border-primary bg-primary text-primary-foreground'
                                                        : 'border-border bg-background text-muted-foreground hover:text-foreground'
                                                }`}
                                            >
                                                N/A
                                            </button>
                                        </div>
                                        <InputError
                                            message={errors.density || (errorFields.has('density') ? 'Wajib diisi sebelum melanjutkan.' : undefined)}
                                        />
                                    </div>
                                    <div className="flex flex-col gap-2">
                                        <Label htmlFor="average_of_empty_bottle_weight" className="text-muted-foreground text-xs font-semibold">
                                            Average of Empty Bottle Weight
                                        </Label>
                                        <Input
                                            id="average_of_empty_bottle_weight"
                                            type="number"
                                            step="0.01"
                                            className={`${inputClass} ${errorFields.has('average_of_empty_bottle_weight') ? errorBorder : ''}`}
                                            value={data.average_of_empty_bottle_weight ?? ''}
                                            onChange={(e) => {
                                                setData('average_of_empty_bottle_weight', limitDecimals(e.target.value));
                                                setErrorFields((prev) => {
                                                    const n = new Set(prev);
                                                    n.delete('average_of_empty_bottle_weight');
                                                    return n;
                                                });
                                            }}
                                            disabled={isReadOnly}
                                        />
                                        <InputError
                                            message={
                                                errors.average_of_empty_bottle_weight ||
                                                (errorFields.has('average_of_empty_bottle_weight') ? 'Wajib diisi sebelum melanjutkan.' : undefined)
                                            }
                                        />
                                    </div>
                                </>
                            )}
                            <div className="flex flex-col gap-2">
                                <Label htmlFor="heating" className="text-muted-foreground text-xs font-semibold">
                                    Heating
                                </Label>
                                <div className="flex gap-2">
                                    <Input
                                        id="heating"
                                        className={`${inputClass} flex-1`}
                                        value={data.heating ?? ''}
                                        onChange={(e) => setData('heating', e.target.value)}
                                        disabled={isReadOnly || heatingNotApplicable}
                                    />
                                    <button
                                        type="button"
                                        aria-pressed={heatingNotApplicable}
                                        onClick={() => setData('heating', heatingNotApplicable ? '' : 'N/A')}
                                        disabled={isReadOnly}
                                        className={`h-[46px] shrink-0 rounded-xl border-[1.5px] px-4 text-[13.5px] font-bold transition-colors disabled:opacity-60 ${
                                            heatingNotApplicable
                                                ? 'border-primary bg-primary text-primary-foreground'
                                                : 'border-border bg-background text-muted-foreground hover:text-foreground'
                                        }`}
                                    >
                                        N/A
                                    </button>
                                </div>
                                <InputError
                                    message={errors.heating || (errorFields.has('heating') ? 'Wajib diisi sebelum melanjutkan.' : undefined)}
                                />
                            </div>
                            <div className="flex flex-col gap-2">
                                <Label htmlFor="master_line_id" className="text-muted-foreground text-xs font-semibold">
                                    Line
                                </Label>
                                <Select
                                    value={data.master_line_id ?? ''}
                                    onValueChange={(value) => {
                                        setData('master_line_id', value);
                                        setErrorFields((prev) => {
                                            const n = new Set(prev);
                                            n.delete('master_line_id');
                                            return n;
                                        });
                                    }}
                                    disabled={isReadOnly}
                                >
                                    <SelectTrigger
                                        id="master_line_id"
                                        className={`${inputClass} ${errorFields.has('master_line_id') ? errorBorder : ''}`}
                                    >
                                        <SelectValue placeholder="Pilih line" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {lines.map((line) => (
                                            <SelectItem key={line.id} value={String(line.id)}>
                                                {line.code} — {line.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={
                                        errors.master_line_id || (errorFields.has('master_line_id') ? 'Wajib diisi sebelum melanjutkan.' : undefined)
                                    }
                                />
                            </div>
                            <div className="flex flex-col gap-2">
                                <Label htmlFor="line_leader_name" className="text-muted-foreground text-xs font-semibold">
                                    Line Leader
                                </Label>
                                <Input
                                    id="line_leader_name"
                                    className={inputClass}
                                    value={data.line_leader_name ?? ''}
                                    onChange={(e) => setData('line_leader_name', e.target.value)}
                                    disabled={isReadOnly}
                                />
                                <InputError
                                    message={
                                        errors.line_leader_name ||
                                        (errorFields.has('line_leader_name') ? 'Wajib diisi sebelum melanjutkan.' : undefined)
                                    }
                                />
                            </div>
                            <div className="flex flex-col gap-2">
                                <Label htmlFor="operator_name" className="text-muted-foreground text-xs font-semibold">
                                    Operator
                                </Label>
                                <Input
                                    id="operator_name"
                                    className={inputClass}
                                    value={data.operator_name ?? ''}
                                    onChange={(e) => setData('operator_name', e.target.value)}
                                    disabled={isReadOnly}
                                />
                                <InputError
                                    message={
                                        errors.operator_name || (errorFields.has('operator_name') ? 'Wajib diisi sebelum melanjutkan.' : undefined)
                                    }
                                />
                            </div>
                            <div className="flex flex-col gap-2">
                                <Label htmlFor="mixing_date" className="text-muted-foreground text-xs font-semibold">
                                    Mixing Date
                                </Label>
                                <Input
                                    id="mixing_date"
                                    type="date"
                                    className={`${inputClass} ${errorFields.has('mixing_date') ? errorBorder : ''}`}
                                    value={data.mixing_date ?? ''}
                                    onChange={(e) => {
                                        setData('mixing_date', e.target.value);
                                        setErrorFields((prev) => {
                                            const n = new Set(prev);
                                            n.delete('mixing_date');
                                            return n;
                                        });
                                    }}
                                    disabled={isReadOnly}
                                />
                                <InputError
                                    message={errors.mixing_date || (errorFields.has('mixing_date') ? 'Wajib diisi sebelum melanjutkan.' : undefined)}
                                />
                            </div>
                            <div className="flex flex-col gap-2">
                                <Label htmlFor="shelf_life_months" className="text-muted-foreground text-xs font-semibold">
                                    Shelf Life
                                </Label>
                                <ShelfLifeInput
                                    id="shelf_life_months"
                                    months={data.shelf_life_months ?? ''}
                                    className={`${inputClass} ${errorFields.has('shelf_life_months') ? errorBorder : ''}`}
                                    onChange={(months) => {
                                        setData('shelf_life_months', months);
                                        setErrorFields((prev) => {
                                            const n = new Set(prev);
                                            n.delete('shelf_life_months');
                                            return n;
                                        });
                                    }}
                                    disabled={isReadOnly}
                                />
                                <InputError
                                    message={
                                        errors.shelf_life_months ||
                                        (errorFields.has('shelf_life_months') ? 'Wajib diisi sebelum melanjutkan.' : undefined)
                                    }
                                />
                            </div>
                            <div className="flex flex-col gap-2">
                                <Label htmlFor="exp_date" className="text-muted-foreground text-xs font-semibold">
                                    Exp Date
                                </Label>
                                <Input id="exp_date" type="date" className={inputClass} value={computedExp ?? ''} disabled readOnly />
                                <p className="text-muted-foreground text-[11.5px]">{expHint}</p>
                                <InputError
                                    message={errors.exp_date || (errorFields.has('exp_date') ? 'Wajib diisi sebelum melanjutkan.' : undefined)}
                                />
                            </div>
                            <div className="col-span-full flex flex-col gap-2">
                                <Label className="text-foreground text-[13px] font-semibold">Validation Report</Label>
                                <div
                                    className={errorFields.has('validation_report_status') ? 'outline-destructive rounded-xl outline outline-2' : ''}
                                >
                                    <ChipToggleGroup
                                        name="validation_report_status"
                                        options={validationReportOptions}
                                        value={data.validation_report_status ?? ''}
                                        onChange={(value) => {
                                            setData('validation_report_status', value);
                                            setErrorFields((prev) => {
                                                const n = new Set(prev);
                                                n.delete('validation_report_status');
                                                return n;
                                            });
                                        }}
                                        disabled={isReadOnly}
                                    />
                                </div>
                                <InputError
                                    message={
                                        errors.validation_report_status ||
                                        (errorFields.has('validation_report_status') ? 'Wajib diisi sebelum melanjutkan.' : undefined)
                                    }
                                />
                            </div>
                            <div className="col-span-full flex flex-col gap-3">
                                <Label className="text-foreground text-[13px] font-semibold">Pemeriksaan Produk</Label>
                                {Object.entries(productCheckFields).map(([key, label]) => (
                                    <div key={key} id={key} className="flex flex-col gap-2">
                                        <Label className="text-muted-foreground text-xs font-semibold">{label}</Label>
                                        <div className={errorFields.has(key) ? 'outline-destructive rounded-xl outline outline-2' : ''}>
                                            <ChipToggleGroup
                                                name={label}
                                                options={productCheckOptions}
                                                value={data[key] ?? ''}
                                                onChange={(value) => {
                                                    setData(key, value);
                                                    setErrorFields((prev) => {
                                                        const n = new Set(prev);
                                                        n.delete(key);
                                                        return n;
                                                    });
                                                }}
                                                disabled={isReadOnly}
                                            />
                                        </div>
                                        <InputError
                                            message={errors[key] || (errorFields.has(key) ? 'Pilih hasil pemeriksaan untuk item ini.' : undefined)}
                                        />
                                    </div>
                                ))}
                            </div>
                            <div className="col-span-full flex flex-col gap-2">
                                <Label className="text-foreground text-[13px] font-semibold">Jenis Kemasan Primer</Label>
                                <div className={errorFields.has('primary_packaging_type') ? 'outline-destructive rounded-xl outline outline-2' : ''}>
                                    <ChipToggleGroup
                                        name="primary_packaging_type"
                                        options={['Tube', 'Non-tube']}
                                        value={
                                            data.primary_packaging_type === 'tube'
                                                ? 'Tube'
                                                : data.primary_packaging_type === 'non_tube'
                                                  ? 'Non-tube'
                                                  : ''
                                        }
                                        onChange={(value) => {
                                            setData('primary_packaging_type', value === 'Tube' ? 'tube' : 'non_tube');
                                            setErrorFields((prev) => {
                                                const n = new Set(prev);
                                                n.delete('primary_packaging_type');
                                                return n;
                                            });
                                        }}
                                        disabled={isReadOnly}
                                    />
                                </div>
                                <p className="text-muted-foreground text-[11.5px]">
                                    Menentukan cara baca coding oleh AI. Tube: hasil AI hanya jadi petunjuk (selalu cek manual).
                                </p>
                                <InputError
                                    message={
                                        errors.primary_packaging_type ||
                                        (errorFields.has('primary_packaging_type') ? 'Pilih Tube atau Non-tube.' : undefined)
                                    }
                                />
                            </div>
                            <div className="col-span-full flex flex-col gap-3">
                                <Label className="text-foreground text-[13px] font-semibold">Pemeriksaan Format Coding</Label>
                                {CODING_TIERS.map(({ tier, title }) => {
                                    const formatKey = `coding_format_${tier}`;
                                    const naKey = `coding_operator_na_${tier}`;
                                    const photoKey = `coding_${tier}`;
                                    const photoUrl = photoUrls[photoKey] as string | null;
                                    const formatNa = data[formatKey] === 'N/A';
                                    const photoNa = data[naKey] === '1';

                                    return (
                                        <div key={tier} className="border-border grid gap-4 rounded-xl border p-4 md:grid-cols-2">
                                            <p className="text-sm font-bold md:col-span-2">{title}</p>
                                            <div className="flex flex-col gap-2">
                                                <Label htmlFor={formatKey} className="text-muted-foreground text-xs font-semibold">
                                                    Format Penulisan Coding dan Penjelasan
                                                </Label>
                                                <div className="flex items-start gap-2">
                                                    <Textarea
                                                        id={formatKey}
                                                        rows={4}
                                                        className={`border-border bg-background flex-1 resize-y rounded-xl border-[1.5px] text-[14.5px] font-semibold ${errorFields.has(formatKey) ? errorBorder : ''}`}
                                                        value={data[formatKey] ?? ''}
                                                        onChange={(e) => setData(formatKey, e.target.value)}
                                                        disabled={isReadOnly || formatNa}
                                                    />
                                                    <button
                                                        type="button"
                                                        aria-pressed={formatNa}
                                                        onClick={() => setData(formatKey, formatNa ? '' : 'N/A')}
                                                        disabled={isReadOnly}
                                                        className={naButtonClass(formatNa)}
                                                    >
                                                        N/A
                                                    </button>
                                                </div>
                                                <InputError
                                                    message={
                                                        errors[formatKey] ||
                                                        (errorFields.has(formatKey) ? 'Wajib diisi, atau klik N/A jika kosong.' : undefined)
                                                    }
                                                />
                                            </div>
                                            <div className="flex flex-col gap-2">
                                                <Label className="text-muted-foreground text-xs font-semibold">Operator (Actual Coding)</Label>
                                                <div className="flex gap-2">
                                                    <button
                                                        type="button"
                                                        disabled={isReadOnly || photoNa}
                                                        onClick={() => setCameraField(photoKey)}
                                                        className={`border-border bg-background flex h-[46px] flex-1 items-center justify-center gap-2 rounded-xl border-[1.5px] px-3.5 text-[13.5px] font-bold disabled:cursor-not-allowed disabled:opacity-60 ${errorFields.has(photoKey) ? errorBorder : ''}`}
                                                    >
                                                        <Camera className="size-4" strokeWidth={2.2} />
                                                        {photoUrl ? 'Ganti Foto' : 'Ambil Foto'}
                                                    </button>
                                                    <button
                                                        type="button"
                                                        aria-pressed={photoNa}
                                                        onClick={() => setData(naKey, photoNa ? '0' : '1')}
                                                        disabled={isReadOnly}
                                                        className={naButtonClass(photoNa)}
                                                    >
                                                        N/A
                                                    </button>
                                                </div>
                                                <InputError
                                                    message={
                                                        errors[`photo_${photoKey}`] ||
                                                        (errorFields.has(photoKey) ? 'Ambil foto, atau klik N/A jika tidak ada.' : undefined)
                                                    }
                                                />
                                                {photoUrl && !photoNa && (
                                                    <PhotoLightbox
                                                        src={photoUrl}
                                                        alt={`Foto Operator (Actual Coding) ${title}`}
                                                        triggerClassName="h-24 w-24"
                                                        imageClassName="border-border h-full w-full rounded-xl border object-cover"
                                                    />
                                                )}
                                                {tier === 'primary' && data.primary_packaging_type === 'tube' && !photoNa && (
                                                    <div className="border-border mt-2 flex flex-col gap-2 border-t pt-3">
                                                        <Label className="text-muted-foreground text-xs font-semibold">
                                                            Foto ke-2 (opsional): sisi lain tube (crimp atau badan tube). AI mencari batch dan EXP di
                                                            kedua foto sekaligus
                                                        </Label>
                                                        <button
                                                            type="button"
                                                            disabled={isReadOnly}
                                                            onClick={() => setCameraField('coding_primary_2')}
                                                            className="border-border bg-background flex h-[46px] items-center justify-center gap-2 rounded-xl border-[1.5px] px-3.5 text-[13.5px] font-bold disabled:cursor-not-allowed disabled:opacity-60"
                                                        >
                                                            <Camera className="size-4" strokeWidth={2.2} />
                                                            {(photoUrls['coding_primary_2'] as string | null) ? 'Ganti Foto ke-2' : 'Ambil Foto ke-2'}
                                                        </button>
                                                        {(photoUrls['coding_primary_2'] as string | null) && (
                                                            <PhotoLightbox
                                                                src={photoUrls['coding_primary_2'] as string}
                                                                alt="Foto Operator (Actual Coding) Primer ke-2"
                                                                triggerClassName="h-24 w-24"
                                                                imageClassName="border-border h-full w-full rounded-xl border object-cover"
                                                            />
                                                        )}
                                                    </div>
                                                )}
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                            <div className="col-span-full grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                {PHOTO_FIELDS.map(({ key, label, multi }) => {
                                    const raw = photoUrls[key];
                                    const multiPhotos = multi ? (Array.isArray(raw) ? (raw as { id: number; url: string }[]) : []) : null;
                                    const singleUrl = !multi ? (raw as string | null) : null;

                                    return (
                                        <div key={key} className="flex flex-col gap-2">
                                            <Label className="text-muted-foreground text-xs font-semibold">{label}</Label>
                                            <div className="flex gap-2">
                                                <button
                                                    type="button"
                                                    disabled={isReadOnly}
                                                    onClick={() => setCameraField(key)}
                                                    className={`border-border bg-background flex h-[46px] flex-1 items-center justify-center gap-2 rounded-xl border-[1.5px] px-3.5 text-[13.5px] font-bold disabled:cursor-not-allowed disabled:opacity-60 ${errorFields.has(key) ? errorBorder : ''}`}
                                                >
                                                    <Camera className="size-4" strokeWidth={2.2} />
                                                    {multi ? 'Tambah Foto' : singleUrl ? 'Ganti Foto' : 'Ambil Foto'}
                                                </button>
                                            </div>
                                            {key === 'im_number' && (
                                                <div className="flex flex-col gap-1.5">
                                                    <div className="flex items-center justify-between gap-2">
                                                        <Label htmlFor="im_document_number" className="text-muted-foreground text-xs font-semibold">
                                                            Nomor IM (No instruksi mutu)
                                                        </Label>
                                                        {imLocked && !isReadOnly && (
                                                            <span className="inline-flex shrink-0 items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">
                                                                <Lock className="size-3" strokeWidth={2.4} />
                                                                Terisi dari AI
                                                            </span>
                                                        )}
                                                    </div>
                                                    {/* IM numbers are long product titles: a wrapping textarea (single logical line, Enter blocked)
                                                        keeps the whole number readable in the narrow photo column instead of cutting it off. */}
                                                    <Textarea
                                                        id="im_document_number"
                                                        rows={3}
                                                        className={`border-border bg-background text-foreground placeholder:text-muted-foreground/50 min-h-[46px] resize-none rounded-xl border-[1.5px] px-3.5 py-2.5 text-[13.5px] leading-snug font-semibold break-words md:text-[13.5px] ${imLocked ? 'bg-muted/60 cursor-default' : ''} ${errorFields.has('im_document_number') ? errorBorder : ''}`}
                                                        value={data.im_document_number ?? ''}
                                                        maxLength={150}
                                                        placeholder="Tulis nomor IM dari dokumen"
                                                        autoComplete="off"
                                                        spellCheck={false}
                                                        disabled={isReadOnly}
                                                        readOnly={imLocked}
                                                        title={data.im_document_number ?? undefined}
                                                        onKeyDown={(e) => {
                                                            if (e.key === 'Enter') e.preventDefault();
                                                        }}
                                                        onChange={(e) => {
                                                            setData('im_document_number', e.target.value.replace(/[\r\n]+/g, ' ').toUpperCase());
                                                            setErrorFields((prev) => {
                                                                const n = new Set(prev);
                                                                n.delete('im_document_number');
                                                                return n;
                                                            });
                                                        }}
                                                    />
                                                    <InputError
                                                        message={
                                                            errors.im_document_number ||
                                                            (errorFields.has('im_document_number')
                                                                ? 'Nomor IM wajib diisi (ketik manual bila foto tidak jelas).'
                                                                : undefined)
                                                        }
                                                    />
                                                    <ImMasterCard imCheck={imCheck} typed={data.im_document_number} />
                                                </div>
                                            )}
                                            {key === 'date_bulk' && (
                                                <InputError
                                                    message={
                                                        errors.photo_date_bulk ||
                                                        (errorFields.has(key) ? 'Foto Label Bulk wajib diambil.' : undefined)
                                                    }
                                                />
                                            )}
                                            {multi
                                                ? multiPhotos!.length > 0 && (
                                                      <div className="flex flex-wrap gap-2">
                                                          {multiPhotos!.map((p) => (
                                                              <div key={p.id} className="relative">
                                                                  <PhotoLightbox
                                                                      src={p.url}
                                                                      alt={`Foto ${label}`}
                                                                      triggerClassName="h-24 w-24"
                                                                      imageClassName="border-border h-full w-full rounded-xl border object-cover"
                                                                  />
                                                                  {!isReadOnly && (
                                                                      <button
                                                                          type="button"
                                                                          onClick={() => deletePhoto(p.id)}
                                                                          className="absolute top-1 right-1 flex h-6 w-6 items-center justify-center rounded-full bg-red-500 text-white shadow"
                                                                          title="Hapus foto"
                                                                      >
                                                                          <Trash2 className="size-3" strokeWidth={2.5} />
                                                                      </button>
                                                                  )}
                                                              </div>
                                                          ))}
                                                      </div>
                                                  )
                                                : singleUrl && (
                                                      <PhotoLightbox
                                                          src={singleUrl}
                                                          alt={`Foto ${label}`}
                                                          triggerClassName="h-24 w-24"
                                                          imageClassName="border-border h-full w-full rounded-xl border object-cover"
                                                      />
                                                  )}
                                        </div>
                                    );
                                })}
                            </div>
                            {visionAiEnabled && (
                                <StartupAiCard
                                    batchId={batch.id}
                                    readOnly={isReadOnly}
                                    photoKey={AI_PHOTO_FIELDS.map((k) => String(photoUrls[k] ?? '')).join('|')}
                                    getEntered={getEntered}
                                    onStatus={handleAiStatus}
                                    onApply={(s) => {
                                        setData((prev) => ({
                                            ...prev,
                                            [s.field]: String(s.value),
                                            ai_applied: Array.from(new Set([...(prev.ai_applied ?? '').split(',').filter(Boolean), s.field])).join(
                                                ',',
                                            ),
                                        }));
                                        setErrorFields((prev) => {
                                            const n = new Set(prev);
                                            n.delete(s.field);
                                            return n;
                                        });
                                    }}
                                />
                            )}
                            <div className="col-span-full flex flex-col gap-2">
                                <Label htmlFor="remarks" className="text-muted-foreground text-xs font-semibold">
                                    Catatan / Remarks
                                </Label>
                                <Textarea
                                    id="remarks"
                                    rows={2}
                                    className="border-border bg-background resize-none rounded-xl border-[1.5px] text-[14px]"
                                    value={data.remarks ?? ''}
                                    onChange={(e) => setData('remarks', e.target.value)}
                                    disabled={isReadOnly}
                                />
                                <InputError
                                    message={errors.remarks || (errorFields.has('remarks') ? 'Wajib diisi sebelum melanjutkan.' : undefined)}
                                />
                            </div>
                        </AccordionCard>
                    </div>

                    {!isReadOnly && (
                        <StickySaveBar
                            label="Simpan & Lanjut"
                            processing={processing}
                            note={`${answeredCount} dari ${allChecklistKeys.length} item checklist terisi`}
                        />
                    )}
                </WorkflowForm>
            </TwoPane>

            <CameraCaptureDialog
                open={cameraField !== null}
                onOpenChange={(open) => {
                    if (!open) setCameraField(null);
                }}
                onCapture={(file) => {
                    if (cameraField) uploadPhoto(cameraField, file);
                }}
                title={`Ambil Foto ${cameraTitle(cameraField)}`}
            />
        </IpcShell>
    );
}

function InfoField({ label, value, full }: { label: string; value: string; full?: boolean }) {
    return (
        <div className={full ? 'col-span-2 md:col-span-4' : undefined}>
            <p className="text-muted-foreground/70 text-[10.5px] font-semibold tracking-wide uppercase">{label}</p>
            <p className="mt-0.5 truncate text-[13.5px] font-bold">{value}</p>
        </div>
    );
}
