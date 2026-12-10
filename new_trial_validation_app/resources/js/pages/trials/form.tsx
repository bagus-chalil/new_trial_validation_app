import { Form, Head, Link, router } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import TrialController from '@/actions/App/Http/Controllers/TrialController';
import ValidationFase3Controller from '@/actions/App/Http/Controllers/ValidationFase3Controller';
import { Combobox } from '@/components/combobox';
import type { FgDetail } from '@/components/fg-picker';
import { FgProductPicker } from '@/components/fg-product-picker';
import type { PickedFg } from '@/components/fg-product-picker';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { MultiSelect } from '@/components/multi-select';
import { StickyActionBar } from '@/components/sticky-action-bar';
import { TrialWizardSteps } from '@/components/trial-wizard-steps';
import { BomTable } from '@/components/trials/bom-table';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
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
import { useTranslation } from '@/hooks/use-translation';
import { bomBulkCodes, parseBom } from '@/lib/bom';
import {
    trialStatusBadgeClassName,
    trialStatusLabel,
} from '@/lib/trial-status';
import { dashboard } from '@/routes';

type Product = {
    id: number;
    product_name: string;
    finish_good_code: string;
};

type ValidationRun = {
    scope: string | null;
    trial_date: string;
    pm_date: string | null;
    note: string | null;
};

type TrialData = {
    id: number;
    trial_code: string;
    current_step: string | null;
    attachments_count: number;
    product_id: number | null;
    product_type: string;
    validation_date: string;
    validation_category: string;
    risk_level: string;
    validation_scope: string[];
    machine_used: string[];
    recommendation_line?: string | null;
    estimate_qty: string;
    batch_number: string | null;
    bulk_code: string | null;
    support_team: string | null;
    initiated_person_team: string | null;
    reason: string | null;
    bom: string | null;
    progress_status: string;
    final_decision: string | null;
    pm_ready_date?: string | null;
    bulk_ready_date?: string | null;
    bulk_ready_na?: boolean;
    validation_dates?: ValidationRun[];
};

type PageProps = {
    mode: 'create' | 'edit';
    trial: TrialData | null;
    products: Product[];
    masterOptions: {
        product_type: string[];
        validation_category: string[];
        validation_scope: string[];
        machine_used: string[];
    };
    riskLevels: string[];
    // Projects module Fase 4: set when the form was opened from a Validation stage.
    projectStage?: {
        id: number;
        name: string;
        project_id: number;
        project_name: string;
        project_code: string;
    } | null;
    prefill?: {
        product_id: number | null;
        machine_used: string[];
        recommendation_line?: string | null;
        validation_scope?: string[];
        product_type?: string | null;
        validation_category?: string | null;
        risk_level?: string | null;
        pm_ready_date?: string | null;
        bulk_ready_date?: string | null;
        bulk_ready_na?: boolean;
        bulk_code?: string | null;
        bom?: string | null;
        reason?: string | null;
    } | null;
    // Trial Validation v2.0 Tahap 2: set when opened from a Case.
    caseRef?: { id: number; case_no: string } | null;
    caseOptions?: { value: string; label: string }[];
};

// Re-mount the form body when another Assignment (Case) is picked, so every
// field restarts from that Case's pre-fill.
export default function TrialForm(props: PageProps) {
    return (
        <TrialFormBody
            key={`${props.mode}-${props.caseRef?.id ?? 'none'}`}
            {...props}
        />
    );
}

function TrialFormBody({
    mode,
    trial,
    products,
    masterOptions,
    riskLevels,
    projectStage = null,
    prefill = null,
    caseRef = null,
    caseOptions = [],
}: PageProps) {
    const { t } = useTranslation();
    const title =
        mode === 'edit'
            ? t('wizard.form.title_edit', { code: trial?.trial_code ?? '' })
            : t('wizard.form.title_new');
    const [productId, setProductId] = useState(
        trial?.product_id
            ? String(trial.product_id)
            : prefill?.product_id
              ? String(prefill.product_id)
              : '',
    );
    const [validationScope, setValidationScope] = useState<string[]>(
        trial?.validation_scope ?? prefill?.validation_scope ?? [],
    );
    // Piloting #8: Bulk may be N/A (no new bulk), then no Bulk date is needed.
    const [bulkNa, setBulkNa] = useState<boolean>(
        trial?.bulk_ready_na ?? prefill?.bulk_ready_na ?? false,
    );
    // Piloting #10: dated validation runs (Trial 1 Filling, Trial 2 Sealing, ...).
    const [runs, setRuns] = useState<ValidationRun[]>(() =>
        trial?.validation_dates && trial.validation_dates.length > 0
            ? trial.validation_dates
            : [
                  {
                      scope: null,
                      trial_date: trial?.validation_date?.slice(0, 10) ?? '',
                      pm_date: null,
                      note: null,
                  },
              ],
    );
    const updateRun = (i: number, patch: Partial<ValidationRun>) =>
        setRuns((prev) =>
            prev.map((r, idx) => (idx === i ? { ...r, ...patch } : r)),
        );
    const [recommendationLine, setRecommendationLine] = useState(
        trial?.recommendation_line ?? prefill?.recommendation_line ?? '',
    );
    const [machineUsed, setMachineUsed] = useState<string[]>(
        trial?.machine_used ?? prefill?.machine_used ?? [],
    );

    // Piloting feedback #4: the BOM pasted from iERP is read into Bulk / PM
    // rows as the user types; the Bulk code follows the BOM while it is
    // still empty or a placeholder ("N/A", "-"). The text itself is saved as typed.
    const [bom, setBom] = useState(trial?.bom ?? prefill?.bom ?? '');
    const [bulkCode, setBulkCode] = useState(
        trial?.bulk_code ?? prefill?.bulk_code ?? '',
    );
    const [packagingType, setPackagingType] = useState<string>(
        trial?.product_type ?? prefill?.product_type ?? '',
    );
    // What was filled from the FG master (shown as a hint, never overwrites typed values).
    const [autoFilled, setAutoFilled] = useState<string[]>([]);
    const parsedBom = useMemo(() => parseBom(bom), [bom]);
    const bomBulks = useMemo(() => bomBulkCodes(bom), [bom]);
    const bulkFromBom = bomBulks.join(', ');
    const isPlaceholderBulk = (value: string) =>
        ['', 'n/a', 'na', '-'].includes(value.trim().toLowerCase());
    const changeBom = (value: string) => {
        setBom(value);
        const found = bomBulkCodes(value);

        if (found.length > 0 && isPlaceholderBulk(bulkCode)) {
            setBulkCode(found.join(', '));
        }
    };

    const [pickedFg, setPickedFg] = useState<PickedFg | null>(null);
    const selectedProduct: Product | undefined =
        productId === ''
            ? undefined
            : pickedFg !== null && String(pickedFg.product_id) === productId
              ? {
                    id: pickedFg.product_id,
                    product_name: pickedFg.name,
                    finish_good_code: pickedFg.fg_code,
                }
              : products.find((p) => String(p.id) === productId);
    // Nudge the user to complete the FG in the master data (piloting): what the
    // master lacks for the picked product's FG code.
    const selectedFgCode = selectedProduct?.finish_good_code ?? '';
    const [fgMissing, setFgMissing] = useState<string[]>([]);
    useEffect(() => {
        if (selectedFgCode === '') {
            return;
        }

        let cancelled = false;
        fetch(ValidationFase3Controller.fgDetail(selectedFgCode).url, {
            headers: { Accept: 'application/json' },
        })
            .then((r) => (r.ok ? r.json() : null))
            .then((d: FgDetail | null) => {
                if (cancelled || !d) {
                    return;
                }

                setFgMissing(d.missing ?? []);
                const filled: string[] = [];

                if (
                    packagingType === '' &&
                    d.product_type &&
                    masterOptions.product_type.includes(d.product_type)
                ) {
                    setPackagingType(d.product_type);
                    filled.push('packaging_type');
                }

                if (isPlaceholderBulk(bulkCode) && d.bulks.length > 0) {
                    setBulkCode(d.bulks.map((b) => b.code).join(', '));
                    filled.push('bulk_code');
                }

                if (bom.trim() === '' && d.bulks.length + d.pms.length > 0) {
                    setBom(
                        [...d.bulks, ...d.pms]
                            .map((x) => `${x.code} ${x.name}`.trim())
                            .join('\n'),
                    );
                    filled.push('bom');
                }

                setAutoFilled(filled);
            })
            .catch(() => undefined);

        return () => {
            cancelled = true;
        };
        // Runs only when the FG changes: typed values must never be overwritten later.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [selectedFgCode]);
    const fgIncomplete =
        selectedProduct !== undefined &&
        (selectedFgCode === '' || fgMissing.length > 0);

    const formProps =
        mode === 'edit' && trial
            ? TrialController.update.form(trial.id)
            : TrialController.store.form();

    return (
        <>
            <Head title={title} />

            <div className="mx-auto max-w-6xl space-y-6 p-4">
                <div className="flex items-center justify-between gap-4">
                    <Heading
                        title={title}
                        description={t('wizard.form.description')}
                    />
                    {mode === 'edit' && trial && (
                        <Badge
                            variant="outline"
                            className={trialStatusBadgeClassName(
                                trial.progress_status,
                                trial.final_decision,
                            )}
                        >
                            {trialStatusLabel(t, trial.progress_status)}
                        </Badge>
                    )}
                </div>

                <TrialWizardSteps currentStep={1} trial={trial} />

                {mode === 'create' &&
                    !projectStage &&
                    caseOptions.length > 0 && (
                        <Card>
                            <CardContent className="grid gap-2 pt-6">
                                <Label>
                                    {t(
                                        'assessment.trial_from_case.picker_label',
                                    )}
                                </Label>
                                <Combobox
                                    options={caseOptions}
                                    value={caseRef ? String(caseRef.id) : ''}
                                    onChange={(value) =>
                                        router.get(
                                            TrialController.create.url(),
                                            value ? { case: value } : {},
                                            { preserveScroll: true },
                                        )
                                    }
                                    placeholder={t(
                                        'assessment.trial_from_case.picker_placeholder',
                                    )}
                                />
                                <p className="text-sm text-muted-foreground">
                                    {t(
                                        'assessment.trial_from_case.picker_hint',
                                    )}
                                </p>
                            </CardContent>
                        </Card>
                    )}

                {caseRef && (
                    <Alert>
                        <AlertDescription>
                            {t('assessment.trial_from_case.banner', {
                                case: caseRef.case_no,
                            })}
                        </AlertDescription>
                    </Alert>
                )}

                {projectStage && (
                    <Alert>
                        <AlertDescription>
                            {t('projects.trial_link.form_banner', {
                                stage: projectStage.name,
                                project: projectStage.project_code
                                    ? `${projectStage.project_code} · ${projectStage.project_name}`
                                    : projectStage.project_name,
                            })}
                        </AlertDescription>
                    </Alert>
                )}

                <Form
                    {...formProps}
                    options={{ preserveScroll: true }}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <input
                                type="hidden"
                                name="product_id"
                                value={productId}
                            />
                            {caseRef && (
                                <input
                                    type="hidden"
                                    name="case_id"
                                    value={caseRef.id}
                                />
                            )}
                            {projectStage && (
                                <input
                                    type="hidden"
                                    name="project_stage_id"
                                    value={projectStage.id}
                                />
                            )}
                            {errors.project_stage_id && (
                                <InputError message={errors.project_stage_id} />
                            )}
                            {validationScope.map((value) => (
                                <input
                                    key={value}
                                    type="hidden"
                                    name="validation_scope[]"
                                    value={value}
                                />
                            ))}
                            {machineUsed.map((value) => (
                                <input
                                    key={value}
                                    type="hidden"
                                    name="machine_used[]"
                                    value={value}
                                />
                            ))}

                            <Card>
                                <CardHeader>
                                    <CardTitle>
                                        {t('wizard.form.sections.product')}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid min-w-0 gap-2">
                                        <Label htmlFor="product">
                                            {t('wizard.form.product')}
                                        </Label>
                                        <FgProductPicker
                                            productId={productId}
                                            fgCode={
                                                selectedProduct?.finish_good_code
                                            }
                                            label={
                                                selectedProduct?.product_name
                                            }
                                            onChange={(id, fg) => {
                                                setProductId(id);
                                                setPickedFg(fg);
                                            }}
                                            invalid={Boolean(errors.product_id)}
                                        />
                                        <InputError
                                            message={errors.product_id}
                                        />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="finish_good_code">
                                            {t('report.info.fg_code')}
                                        </Label>
                                        <Input
                                            id="finish_good_code"
                                            value={
                                                selectedProduct?.finish_good_code ??
                                                ''
                                            }
                                            disabled
                                            readOnly
                                        />
                                    </div>

                                    {autoFilled.length > 0 && (
                                        <p className="text-xs text-muted-foreground sm:col-span-2">
                                            {t('central_master.auto_filled', {
                                                fields: autoFilled
                                                    .map((k) =>
                                                        t(
                                                            `central_master.auto.${k}`,
                                                        ),
                                                    )
                                                    .join(', '),
                                            })}
                                        </p>
                                    )}

                                    {fgIncomplete && (
                                        <Alert className="sm:col-span-2">
                                            <AlertDescription>
                                                {selectedFgCode === ''
                                                    ? t(
                                                          'central_master.trial_no_fg',
                                                      )
                                                    : t(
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
                                                      )}{' '}
                                                <a
                                                    href="/master-data"
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="font-medium underline"
                                                >
                                                    {t(
                                                        'central_master.open_master',
                                                    )}
                                                </a>
                                            </AlertDescription>
                                        </Alert>
                                    )}

                                    <div className="grid gap-2">
                                        <Label htmlFor="product_type">
                                            {t('report.info.product_type')}
                                        </Label>
                                        <Select
                                            name="product_type"
                                            value={packagingType || undefined}
                                            onValueChange={setPackagingType}
                                        >
                                            <SelectTrigger
                                                id="product_type"
                                                aria-invalid={Boolean(
                                                    errors.product_type,
                                                )}
                                                className="w-full"
                                            >
                                                <SelectValue
                                                    placeholder={t(
                                                        'wizard.form.placeholders.product_type',
                                                    )}
                                                />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {masterOptions.product_type.map(
                                                    (type) => (
                                                        <SelectItem
                                                            key={type}
                                                            value={type}
                                                        >
                                                            {type}
                                                        </SelectItem>
                                                    ),
                                                )}
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={errors.product_type}
                                        />
                                    </div>

                                    <div className="grid gap-2 sm:col-span-2">
                                        <Label>
                                            {t('wizard.form.runs.title')}
                                        </Label>
                                        <datalist id="run-scopes">
                                            {masterOptions.validation_scope.map(
                                                (scope) => (
                                                    <option
                                                        key={scope}
                                                        value={scope}
                                                    />
                                                ),
                                            )}
                                        </datalist>
                                        <div className="space-y-2">
                                            {runs.map((run, i) => (
                                                <div
                                                    key={i}
                                                    className="grid items-end gap-2 rounded-md border p-3 sm:grid-cols-[auto_1fr_1fr_1fr_1fr_auto]"
                                                >
                                                    <span className="text-sm font-medium">
                                                        {t(
                                                            'wizard.form.runs.trial_n',
                                                            { n: i + 1 },
                                                        )}
                                                    </span>
                                                    <div className="grid gap-1">
                                                        <Label className="text-xs text-muted-foreground">
                                                            {t(
                                                                'wizard.form.runs.scope',
                                                            )}
                                                        </Label>
                                                        <Input
                                                            name={`validation_dates[${i}][scope]`}
                                                            list="run-scopes"
                                                            maxLength={100}
                                                            value={
                                                                run.scope ?? ''
                                                            }
                                                            onChange={(e) =>
                                                                updateRun(i, {
                                                                    scope: e
                                                                        .target
                                                                        .value,
                                                                })
                                                            }
                                                        />
                                                    </div>
                                                    <div className="grid gap-1">
                                                        <Label className="text-xs text-muted-foreground">
                                                            {t(
                                                                'wizard.form.runs.trial_date',
                                                            )}
                                                        </Label>
                                                        <Input
                                                            name={`validation_dates[${i}][trial_date]`}
                                                            type="date"
                                                            value={
                                                                run.trial_date
                                                            }
                                                            onChange={(e) =>
                                                                updateRun(i, {
                                                                    trial_date:
                                                                        e.target
                                                                            .value,
                                                                })
                                                            }
                                                            aria-invalid={Boolean(
                                                                errors[
                                                                    `validation_dates.${i}.trial_date`
                                                                ],
                                                            )}
                                                        />
                                                        <InputError
                                                            message={
                                                                errors[
                                                                    `validation_dates.${i}.trial_date`
                                                                ]
                                                            }
                                                        />
                                                    </div>
                                                    <div className="grid gap-1">
                                                        <Label className="text-xs text-muted-foreground">
                                                            {t(
                                                                'wizard.form.runs.pm_date',
                                                            )}
                                                        </Label>
                                                        <Input
                                                            name={`validation_dates[${i}][pm_date]`}
                                                            type="date"
                                                            value={
                                                                run.pm_date ??
                                                                ''
                                                            }
                                                            onChange={(e) =>
                                                                updateRun(i, {
                                                                    pm_date:
                                                                        e.target
                                                                            .value,
                                                                })
                                                            }
                                                        />
                                                    </div>
                                                    <div className="grid gap-1">
                                                        <Label className="text-xs text-muted-foreground">
                                                            {t(
                                                                'wizard.form.runs.note',
                                                            )}
                                                        </Label>
                                                        <Input
                                                            name={`validation_dates[${i}][note]`}
                                                            maxLength={255}
                                                            value={
                                                                run.note ?? ''
                                                            }
                                                            onChange={(e) =>
                                                                updateRun(i, {
                                                                    note: e
                                                                        .target
                                                                        .value,
                                                                })
                                                            }
                                                        />
                                                    </div>
                                                    {runs.length > 1 ? (
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() =>
                                                                setRuns(
                                                                    (prev) =>
                                                                        prev.filter(
                                                                            (
                                                                                _,
                                                                                idx,
                                                                            ) =>
                                                                                idx !==
                                                                                i,
                                                                        ),
                                                                )
                                                            }
                                                        >
                                                            {t(
                                                                'wizard.form.runs.remove',
                                                            )}
                                                        </Button>
                                                    ) : (
                                                        <span />
                                                    )}
                                                </div>
                                            ))}
                                        </div>
                                        <div className="flex items-center gap-3">
                                            {runs.length < 10 && (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() =>
                                                        setRuns((prev) => [
                                                            ...prev,
                                                            {
                                                                scope: null,
                                                                trial_date: '',
                                                                pm_date: null,
                                                                note: null,
                                                            },
                                                        ])
                                                    }
                                                >
                                                    {t('wizard.form.runs.add')}
                                                </Button>
                                            )}
                                            <p className="text-xs text-muted-foreground">
                                                {t('wizard.form.runs.hint')}
                                            </p>
                                        </div>
                                        <InputError
                                            message={errors.validation_date}
                                        />
                                    </div>

                                    <div className="grid content-start gap-2">
                                        <Label htmlFor="pm_ready_date">
                                            {t('journey.form.pm_ready_date')}
                                        </Label>
                                        <Input
                                            id="pm_ready_date"
                                            name="pm_ready_date"
                                            type="date"
                                            defaultValue={
                                                trial?.pm_ready_date ??
                                                prefill?.pm_ready_date ??
                                                ''
                                            }
                                        />
                                        <InputError
                                            message={errors.pm_ready_date}
                                        />
                                    </div>

                                    <div className="grid content-start gap-2">
                                        <Label htmlFor="bulk_ready_date">
                                            {t('journey.form.bulk_ready_date')}
                                        </Label>
                                        <Input
                                            id="bulk_ready_date"
                                            name={
                                                bulkNa
                                                    ? undefined
                                                    : 'bulk_ready_date'
                                            }
                                            type="date"
                                            disabled={bulkNa}
                                            defaultValue={
                                                trial?.bulk_ready_date ??
                                                prefill?.bulk_ready_date ??
                                                ''
                                            }
                                        />
                                        <label className="flex items-center gap-2 text-sm">
                                            <Checkbox
                                                checked={bulkNa}
                                                onCheckedChange={(v) =>
                                                    setBulkNa(v === true)
                                                }
                                            />
                                            {t('journey.form.bulk_ready_na')}
                                        </label>
                                        <input
                                            type="hidden"
                                            name="bulk_ready_na"
                                            value={bulkNa ? '1' : '0'}
                                        />
                                        <InputError
                                            message={errors.bulk_ready_date}
                                        />
                                    </div>

                                    <p className="text-xs text-muted-foreground sm:col-span-2">
                                        {t('journey.form.received_hint')}
                                    </p>

                                    <div className="grid gap-2">
                                        <Label htmlFor="validation_category">
                                            {t(
                                                'report.info.validation_category',
                                            )}
                                        </Label>
                                        <Select
                                            name="validation_category"
                                            defaultValue={
                                                trial?.validation_category ??
                                                prefill?.validation_category ??
                                                undefined
                                            }
                                        >
                                            <SelectTrigger
                                                id="validation_category"
                                                aria-invalid={Boolean(
                                                    errors.validation_category,
                                                )}
                                                className="w-full"
                                            >
                                                <SelectValue
                                                    placeholder={t(
                                                        'wizard.form.placeholders.validation_category',
                                                    )}
                                                />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {masterOptions.validation_category.map(
                                                    (category) => (
                                                        <SelectItem
                                                            key={category}
                                                            value={category}
                                                        >
                                                            {category}
                                                        </SelectItem>
                                                    ),
                                                )}
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={errors.validation_category}
                                        />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="risk_level">
                                            {t('report.info.risk_level')}
                                        </Label>
                                        <Select
                                            name="risk_level"
                                            defaultValue={
                                                trial?.risk_level ??
                                                prefill?.risk_level ??
                                                undefined
                                            }
                                        >
                                            <SelectTrigger
                                                id="risk_level"
                                                aria-invalid={Boolean(
                                                    errors.risk_level,
                                                )}
                                                className="w-full"
                                            >
                                                <SelectValue
                                                    placeholder={t(
                                                        'wizard.form.placeholders.risk_level',
                                                    )}
                                                />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {riskLevels.map((level) => (
                                                    <SelectItem
                                                        key={level}
                                                        value={level}
                                                    >
                                                        {level}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={errors.risk_level}
                                        />
                                    </div>
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <CardTitle>
                                        {t('wizard.form.sections.scope')}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid min-w-0 gap-2">
                                        <Label htmlFor="validation_scope">
                                            {t('report.info.validation_scope')}
                                        </Label>
                                        <MultiSelect
                                            options={masterOptions.validation_scope.map(
                                                (value) => ({
                                                    value,
                                                    label: value,
                                                }),
                                            )}
                                            value={validationScope}
                                            onChange={setValidationScope}
                                            placeholder={t(
                                                'wizard.form.placeholders.validation_scope',
                                            )}
                                            searchPlaceholder={t(
                                                'wizard.form.placeholders.validation_scope_search',
                                            )}
                                            aria-invalid={Boolean(
                                                errors.validation_scope,
                                            )}
                                        />
                                        <InputError
                                            message={errors.validation_scope}
                                        />
                                    </div>

                                    <div className="grid min-w-0 gap-2">
                                        <Label htmlFor="recommendation_line">
                                            {t(
                                                'report.info.recommendation_line',
                                            )}
                                        </Label>
                                        <input
                                            type="hidden"
                                            name="recommendation_line"
                                            value={recommendationLine}
                                        />
                                        <Combobox
                                            options={[
                                                ...new Set([
                                                    ...masterOptions.machine_used,
                                                    ...(recommendationLine !==
                                                    ''
                                                        ? [recommendationLine]
                                                        : []),
                                                ]),
                                            ].map((value) => ({
                                                value,
                                                label: value,
                                            }))}
                                            value={recommendationLine}
                                            onChange={setRecommendationLine}
                                            placeholder={t(
                                                'wizard.form.placeholders.machine_used',
                                            )}
                                            searchPlaceholder={t(
                                                'wizard.form.placeholders.machine_used_search',
                                            )}
                                        />
                                        <InputError
                                            message={errors.recommendation_line}
                                        />
                                    </div>

                                    <div className="grid min-w-0 gap-2">
                                        <Label htmlFor="machine_used">
                                            {t('report.info.machine_used')}
                                        </Label>
                                        <MultiSelect
                                            options={[
                                                ...new Set([
                                                    ...masterOptions.machine_used,
                                                    // legacy free text stays selectable until replaced from the master
                                                    ...(trial?.machine_used ??
                                                        []),
                                                ]),
                                            ].map((value) => ({
                                                value,
                                                label: value,
                                            }))}
                                            value={machineUsed}
                                            onChange={setMachineUsed}
                                            placeholder={t(
                                                'wizard.form.placeholders.machine_used',
                                            )}
                                            searchPlaceholder={t(
                                                'wizard.form.placeholders.machine_used_search',
                                            )}
                                            aria-invalid={Boolean(
                                                errors.machine_used,
                                            )}
                                        />
                                        <InputError
                                            message={errors.machine_used}
                                        />
                                    </div>
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <CardTitle>
                                        {t('wizard.form.sections.batch')}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="estimate_qty">
                                            {t('report.header.estimate_qty')}
                                        </Label>
                                        <Input
                                            id="estimate_qty"
                                            name="estimate_qty"
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            defaultValue={trial?.estimate_qty}
                                            aria-invalid={Boolean(
                                                errors.estimate_qty,
                                            )}
                                        />
                                        <InputError
                                            message={errors.estimate_qty}
                                        />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="batch_number">
                                            {t('report.header.batch_number')}
                                        </Label>
                                        <Input
                                            id="batch_number"
                                            name="batch_number"
                                            defaultValue={
                                                trial?.batch_number ?? ''
                                            }
                                            aria-invalid={Boolean(
                                                errors.batch_number,
                                            )}
                                        />
                                        <InputError
                                            message={errors.batch_number}
                                        />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="bulk_code">
                                            {t('report.header.bulk_code')}
                                        </Label>
                                        <Input
                                            id="bulk_code"
                                            name="bulk_code"
                                            value={bulkCode}
                                            onChange={(e) =>
                                                setBulkCode(e.target.value)
                                            }
                                            aria-invalid={Boolean(
                                                errors.bulk_code,
                                            )}
                                        />
                                        {bulkFromBom !== '' &&
                                            bulkCode.trim() !== bulkFromBom && (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setBulkCode(bulkFromBom)
                                                    }
                                                    className="justify-self-start text-xs text-muted-foreground underline-offset-4 hover:underline"
                                                >
                                                    {t(
                                                        'report.bom.bulk_from_bom',
                                                    )}
                                                    : {bulkFromBom}
                                                </button>
                                            )}
                                        <InputError
                                            message={errors.bulk_code}
                                        />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="support_team">
                                            {t('report.header.support_team')}
                                        </Label>
                                        <Input
                                            id="support_team"
                                            name="support_team"
                                            defaultValue={
                                                trial?.support_team ?? ''
                                            }
                                            aria-invalid={Boolean(
                                                errors.support_team,
                                            )}
                                        />
                                        <InputError
                                            message={errors.support_team}
                                        />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="initiated_person_team">
                                            {t(
                                                'report.header.initiated_person_team',
                                            )}
                                        </Label>
                                        <Input
                                            id="initiated_person_team"
                                            name="initiated_person_team"
                                            defaultValue={
                                                trial?.initiated_person_team ??
                                                ''
                                            }
                                            aria-invalid={Boolean(
                                                errors.initiated_person_team,
                                            )}
                                        />
                                        <InputError
                                            message={
                                                errors.initiated_person_team
                                            }
                                        />
                                    </div>
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <CardTitle>
                                        {t('wizard.form.sections.reason')}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="grid gap-4">
                                    <div className="grid gap-2">
                                        <Label htmlFor="reason">
                                            {t('report.header.reason')}
                                        </Label>
                                        <Textarea
                                            id="reason"
                                            name="reason"
                                            defaultValue={
                                                trial?.reason ??
                                                prefill?.reason ??
                                                ''
                                            }
                                            aria-invalid={Boolean(
                                                errors.reason,
                                            )}
                                        />
                                        <InputError message={errors.reason} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="bom">
                                            {t('report.header.bom')}
                                        </Label>
                                        <Textarea
                                            id="bom"
                                            name="bom"
                                            rows={5}
                                            value={bom}
                                            onChange={(e) =>
                                                changeBom(e.target.value)
                                            }
                                            aria-invalid={Boolean(errors.bom)}
                                        />
                                        <InputError message={errors.bom} />
                                        {bom.trim() !== '' && (
                                            <div className="grid gap-1">
                                                <p className="text-xs font-medium">
                                                    {t(
                                                        'report.bom.preview_title',
                                                    )}
                                                </p>
                                                {parsedBom.items.length > 0 ? (
                                                    <BomTable
                                                        items={parsedBom.items}
                                                        notes={parsedBom.notes}
                                                    />
                                                ) : (
                                                    <p className="text-xs text-muted-foreground">
                                                        {t(
                                                            'report.bom.preview_empty',
                                                        )}
                                                    </p>
                                                )}
                                            </div>
                                        )}
                                    </div>
                                </CardContent>
                            </Card>

                            <StickyActionBar>
                                <Button
                                    type="button"
                                    variant="secondary"
                                    asChild
                                >
                                    <Link href={dashboard().url}>
                                        {t('common.actions.cancel')}
                                    </Link>
                                </Button>
                                <Button type="submit" disabled={processing}>
                                    {mode === 'edit'
                                        ? t('wizard.form.save_changes')
                                        : t('wizard.save_next')}
                                </Button>
                            </StickyActionBar>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

TrialForm.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'New Trial', href: '#' },
    ],
};
