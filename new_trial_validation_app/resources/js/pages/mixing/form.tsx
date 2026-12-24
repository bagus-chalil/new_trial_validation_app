import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import { AssistedTextarea } from '@/components/assisted-textarea';
import { Combobox } from '@/components/combobox';
import { FgProductPicker } from '@/components/fg-product-picker';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { MixingWizardSteps } from '@/components/mixing-wizard-steps';
import { StickyActionBar } from '@/components/sticky-action-bar';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import { mixingUrl } from '@/lib/validation-steps';

type Mixing = {
    id: number;
    product_id: number | null;
    product_type: string;
    product_category: string | null;
    mixing_type: string | null;
    risk_level: string | null;
    batch_no: string;
    batch_size_kg: string | null;
    mixing_machine: string;
    mixing_date: string | null;
    support_team: string | null;
    initiated_person_team: string | null;
    br_change: string | null;
    br_revision_date: string | null;
    rni_lead_time_days: number | null;
    batch_record_no: string;
    batch_record_revision: string;
    revision_summary: string | null;
    progress_status: string;
    current_step: string | null;
    files_count: number;
};

type PageProps = {
    mixing: Mixing | null;
    caseId: number | null;
    caseNo: string | null;
    defaultProductId: number | null;
    canEdit?: boolean;
    products: { value: string; label: string }[];
    mixingMachines: { value: string; label: string }[];
    productTypes: string[];
    productCategories: string[];
    mixingTypes: string[];
    riskLevels: string[];
};

export default function MixingForm({
    mixing,
    caseId,
    caseNo,
    defaultProductId,
    canEdit = true,
    products,
    mixingMachines,
    productTypes,
    productCategories,
    mixingTypes,
    riskLevels,
}: PageProps) {
    const { t } = useTranslation();
    const [brChange, setBrChange] = useState(mixing?.br_change ?? 'No change');
    const [machine, setMachine] = useState(mixing?.mixing_machine ?? '');
    // A legacy free-text machine stays selectable until the user picks one from the master.
    const machineOptions =
        machine !== '' && !mixingMachines.some((m) => m.value === machine)
            ? [{ value: machine, label: machine }, ...mixingMachines]
            : mixingMachines;
    const [productId, setProductId] = useState(
        String(mixing?.product_id ?? defaultProductId ?? ''),
    );
    const [productCategory, setProductCategory] = useState(
        mixing?.product_category ?? '',
    );
    const [productType, setProductType] = useState(mixing?.product_type ?? '');
    const [mixingType, setMixingType] = useState(mixing?.mixing_type ?? '');
    const [riskLevel, setRiskLevel] = useState(mixing?.risk_level ?? '');

    return (
        <>
            <Head title={mixing ? t('mixing.edit_title') : t('mixing.new')} />
            <div className="mx-auto max-w-6xl space-y-6 p-4">
                <Heading
                    title={mixing ? t('mixing.edit_title') : t('mixing.new')}
                    description={
                        caseNo ? `${t('mixing.form.case')}: ${caseNo}` : ''
                    }
                />
                <MixingWizardSteps currentStep={1} mixing={mixing} />

                <Form
                    action={
                        mixing ? mixingUrl.show(mixing.id) : mixingUrl.index()
                    }
                    method={mixing ? 'put' : 'post'}
                    className="space-y-6"
                >
                    {({ errors, processing }) => (
                        <>
                            {caseId !== null && !mixing && (
                                <input
                                    type="hidden"
                                    name="case_id"
                                    value={caseId}
                                />
                            )}
                            <input
                                type="hidden"
                                name="product_id"
                                value={productId}
                            />
                            <input
                                type="hidden"
                                name="product_type"
                                value={productType}
                            />
                            <input
                                type="hidden"
                                name="product_category"
                                value={productCategory}
                            />
                            <input
                                type="hidden"
                                name="mixing_type"
                                value={mixingType}
                            />
                            <input
                                type="hidden"
                                name="risk_level"
                                value={riskLevel}
                            />

                            <Card>
                                <CardHeader>
                                    <CardTitle>
                                        {t('mixing.form.section_info')}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid min-w-0 gap-2">
                                        <Label>
                                            {t('mixing.fields.bulk_product')}
                                        </Label>
                                        <FgProductPicker
                                            productId={productId}
                                            label={
                                                products.find(
                                                    (p) =>
                                                        p.value === productId,
                                                )?.label
                                            }
                                            onChange={(id) => setProductId(id)}
                                            disabled={!canEdit}
                                            bulkOnly
                                        />
                                        <InputError
                                            message={errors.product_id}
                                        />
                                    </div>
                                    <div className="grid min-w-0 gap-2">
                                        <Label>
                                            {t('mixing.fields.product_type')}
                                        </Label>
                                        <Select
                                            value={productType}
                                            onValueChange={setProductType}
                                            disabled={!canEdit}
                                        >
                                            <SelectTrigger className="w-full">
                                                <SelectValue
                                                    placeholder={t(
                                                        'mixing.form.select_type',
                                                    )}
                                                />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {productTypes.map((type) => (
                                                    <SelectItem
                                                        key={type}
                                                        value={type}
                                                    >
                                                        {type}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={errors.product_type}
                                        />
                                    </div>
                                    <div className="grid min-w-0 gap-2">
                                        <Label>
                                            {t(
                                                'mixing.fields.product_category',
                                            )}
                                        </Label>
                                        <Select
                                            value={productCategory}
                                            onValueChange={setProductCategory}
                                            disabled={!canEdit}
                                        >
                                            <SelectTrigger className="w-full">
                                                <SelectValue
                                                    placeholder={t(
                                                        'mixing.form.select_type',
                                                    )}
                                                />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {productCategories.map((c) => (
                                                    <SelectItem
                                                        key={c}
                                                        value={c}
                                                    >
                                                        {c}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={errors.product_category}
                                        />
                                    </div>
                                    <div className="grid min-w-0 gap-2">
                                        <Label>
                                            {t('mixing.fields.mixing_type')}
                                        </Label>
                                        <Select
                                            value={mixingType}
                                            onValueChange={setMixingType}
                                            disabled={!canEdit}
                                        >
                                            <SelectTrigger className="w-full">
                                                <SelectValue
                                                    placeholder={t(
                                                        'mixing.form.select_mixing_type',
                                                    )}
                                                />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {mixingTypes.map((type) => (
                                                    <SelectItem
                                                        key={type}
                                                        value={type}
                                                    >
                                                        {t(
                                                            `mixing.types.${type}`,
                                                        )}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={errors.mixing_type}
                                        />
                                    </div>
                                    <div className="grid min-w-0 gap-2">
                                        <Label>
                                            {t('mixing.fields.risk_level')}
                                        </Label>
                                        <Select
                                            value={riskLevel}
                                            onValueChange={setRiskLevel}
                                            disabled={!canEdit}
                                        >
                                            <SelectTrigger className="w-full">
                                                <SelectValue
                                                    placeholder={t(
                                                        'mixing.form.select_risk',
                                                    )}
                                                />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {riskLevels.map((risk) => (
                                                    <SelectItem
                                                        key={risk}
                                                        value={risk}
                                                    >
                                                        {t(
                                                            `mixing.risks.${risk}`,
                                                        )}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={errors.risk_level}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="batch_no">
                                            {t('mixing.fields.batch_no')}
                                        </Label>
                                        <Input
                                            id="batch_no"
                                            name="batch_no"
                                            defaultValue={mixing?.batch_no}
                                            disabled={!canEdit}
                                        />
                                        <InputError message={errors.batch_no} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="batch_size_kg">
                                            {t('mixing.fields.batch_size_kg')}
                                        </Label>
                                        <Input
                                            id="batch_size_kg"
                                            name="batch_size_kg"
                                            type="number"
                                            step="0.01"
                                            defaultValue={
                                                mixing?.batch_size_kg ?? ''
                                            }
                                            disabled={!canEdit}
                                        />
                                        <InputError
                                            message={errors.batch_size_kg}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="mixing_machine">
                                            {t('mixing.fields.mixing_machine')}
                                        </Label>
                                        <Combobox
                                            options={machineOptions}
                                            value={machine}
                                            onChange={setMachine}
                                            placeholder={t(
                                                'mixing.form.select_machine',
                                            )}
                                            disabled={!canEdit}
                                        />
                                        <input
                                            type="hidden"
                                            name="mixing_machine"
                                            value={machine}
                                        />
                                        <InputError
                                            message={errors.mixing_machine}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="mixing_date">
                                            {t('mixing.fields.mixing_date')}
                                        </Label>
                                        <Input
                                            id="mixing_date"
                                            name="mixing_date"
                                            type="date"
                                            defaultValue={
                                                mixing?.mixing_date ?? ''
                                            }
                                            disabled={!canEdit}
                                        />
                                        <InputError
                                            message={errors.mixing_date}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="support_team">
                                            {t('mixing.fields.support_team')}
                                        </Label>
                                        <Input
                                            id="support_team"
                                            name="support_team"
                                            defaultValue={
                                                mixing?.support_team ?? ''
                                            }
                                            disabled={!canEdit}
                                        />
                                        <InputError
                                            message={errors.support_team}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="initiated_person_team">
                                            {t(
                                                'mixing.fields.initiated_person_team',
                                            )}
                                        </Label>
                                        <Input
                                            id="initiated_person_team"
                                            name="initiated_person_team"
                                            defaultValue={
                                                mixing?.initiated_person_team ??
                                                ''
                                            }
                                            disabled={!canEdit}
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
                                        {t('mixing.form.section_batch_record')}
                                    </CardTitle>
                                    <p className="text-sm text-muted-foreground">
                                        {t('mixing.form.batch_record_hint')}
                                    </p>
                                </CardHeader>
                                <CardContent className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="batch_record_no">
                                            {t('mixing.fields.batch_record_no')}
                                        </Label>
                                        <Input
                                            id="batch_record_no"
                                            name="batch_record_no"
                                            defaultValue={
                                                mixing?.batch_record_no
                                            }
                                            disabled={!canEdit}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="batch_record_revision">
                                            {t(
                                                'mixing.fields.batch_record_revision',
                                            )}
                                        </Label>
                                        <Input
                                            id="batch_record_revision"
                                            name="batch_record_revision"
                                            defaultValue={
                                                mixing?.batch_record_revision
                                            }
                                            disabled={!canEdit}
                                        />
                                    </div>
                                    <div className="grid gap-2 sm:col-span-2">
                                        <Label>
                                            {t('mixing.fields.br_change')}
                                        </Label>
                                        <input
                                            type="hidden"
                                            name="br_change"
                                            value={brChange}
                                        />
                                        <Select
                                            value={brChange}
                                            onValueChange={setBrChange}
                                            disabled={!canEdit}
                                        >
                                            <SelectTrigger className="w-full">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="No change">
                                                    {t(
                                                        'mixing.br_change_options.no_change',
                                                    )}
                                                </SelectItem>
                                                <SelectItem value="Change">
                                                    {t(
                                                        'mixing.br_change_options.change',
                                                    )}
                                                </SelectItem>
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={errors.br_change}
                                        />
                                    </div>
                                    {brChange === 'Change' ? (
                                        <>
                                            <div className="grid gap-2">
                                                <Label htmlFor="br_revision_date">
                                                    {t(
                                                        'mixing.fields.br_revision_date',
                                                    )}
                                                </Label>
                                                <Input
                                                    id="br_revision_date"
                                                    name="br_revision_date"
                                                    type="date"
                                                    defaultValue={
                                                        mixing?.br_revision_date ??
                                                        ''
                                                    }
                                                    disabled={!canEdit}
                                                />
                                                <InputError
                                                    message={
                                                        errors.br_revision_date
                                                    }
                                                />
                                            </div>
                                            <div className="grid gap-2 sm:col-span-2">
                                                <Label htmlFor="revision_summary">
                                                    {t(
                                                        'mixing.fields.revision_summary',
                                                    )}
                                                </Label>
                                                <AssistedTextarea
                                                    id="revision_summary"
                                                    name="revision_summary"
                                                    rows={3}
                                                    defaultValue={
                                                        mixing?.revision_summary &&
                                                        mixing.revision_summary !==
                                                            'N/A'
                                                            ? mixing.revision_summary
                                                            : ''
                                                    }
                                                    disabled={!canEdit}
                                                />
                                                <InputError
                                                    message={
                                                        errors.revision_summary
                                                    }
                                                />
                                            </div>
                                        </>
                                    ) : (
                                        <div className="grid gap-2 sm:col-span-2">
                                            <Label>
                                                {t(
                                                    'mixing.fields.revision_summary',
                                                )}
                                            </Label>
                                            <Input
                                                value="N/A"
                                                disabled
                                                readOnly
                                            />
                                        </div>
                                    )}
                                </CardContent>
                            </Card>

                            <StickyActionBar>
                                <Button variant="outline" asChild>
                                    <Link
                                        href={
                                            mixing
                                                ? mixingUrl.show(mixing.id)
                                                : mixingUrl.index()
                                        }
                                    >
                                        {t('mixing.form.cancel')}
                                    </Link>
                                </Button>
                                {canEdit && (
                                    <Button type="submit" disabled={processing}>
                                        {t('mixing.form.save_continue')}
                                    </Button>
                                )}
                            </StickyActionBar>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

MixingForm.layout = {
    breadcrumbs: [
        { title: 'Mixing', href: '/mixings' },
        { title: 'Form', href: '#' },
    ],
};
