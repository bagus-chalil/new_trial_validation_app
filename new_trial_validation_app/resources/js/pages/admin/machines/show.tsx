import { Form, Head, router } from '@inertiajs/react';
import { useState } from 'react';
import EquipmentController from '@/actions/App/Http/Controllers/Admin/EquipmentController';
import { Combobox } from '@/components/combobox';
import { ConfirmDialog } from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import {
    AreaField,
    FormGrid,
    SelectField,
    TextField,
} from '@/components/machines/fields';
import { MachineTabs } from '@/components/machines/machine-tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTranslation } from '@/hooks/use-translation';
import {
    index as machinesIndex,
    show as machinesShow,
} from '@/routes/admin/machines';
import type { Line, MachineOptions } from './index';
import { LineFormDialog, statusClass } from './index';

type Equipment = {
    id: number;
    equipment_code: string;
    process_step: number | null;
    name: string;
    equipment_type: string | null;
    manufacturer: string | null;
    model: string | null;
    serial_no: string | null;
    year_made: number | null;
    country: string | null;
    rated_capacity: number | null;
    capacity_unit: string | null;
    max_capacity: number | null;
    heads: string | null;
    working_volume: string | null;
    temp_range: string | null;
    pressure: string | null;
    power_kw: string | null;
    voltage: string | null;
    compressed_air: string | null;
    other_utility: string | null;
    dimension: string | null;
    weight_kg: string | null;
    other_spec: string | null;
    condition: string | null;
    manual_status: string | null;
    manual_link: string | null;
    drawing_link: string | null;
    qty: number | null;
    units_good: number | null;
    units_attention: number | null;
    units_maintenance: number | null;
    units_out_of_service: number | null;
    units_to_verify: number | null;
    condition_detail: string | null;
    condition_check: string;
    remarks: string | null;
};

type PlantRow = {
    id: number;
    code: string;
    name: string;
    address: string | null;
    is_active: boolean;
};

type PageProps = {
    line: Line;
    equipment: Equipment[];
    summary: { equipment: number; units: number };
    allLines: { id: number; line_code: string; name: string }[];
    plants: PlantRow[];
    options: MachineOptions;
};

function EquipmentDialog({
    open,
    onOpenChange,
    lineId,
    item,
    options,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    lineId: number;
    item: Equipment | null;
    options: MachineOptions;
}) {
    const { t } = useTranslation();

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>
                        {item
                            ? t('machines.edit_equipment')
                            : t('machines.add_equipment')}
                    </DialogTitle>
                </DialogHeader>
                <Form
                    {...EquipmentController.store.form(lineId)}
                    options={{ preserveScroll: true }}
                    onSuccess={() => onOpenChange(false)}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            {item && (
                                <input
                                    type="hidden"
                                    name="id"
                                    value={item.id}
                                />
                            )}
                            <FormGrid>
                                <div className="grid gap-1">
                                    <span className="text-sm font-medium">
                                        {t('machines.eq_code')}
                                    </span>
                                    <span className="font-mono text-sm">
                                        {item?.equipment_code ??
                                            t('machines.eq_code_hint')}
                                    </span>
                                </div>
                                <TextField
                                    name="process_step"
                                    type="number"
                                    label={t('machines.step')}
                                    defaultValue={item?.process_step}
                                    error={errors.process_step}
                                />
                                <TextField
                                    name="name"
                                    label={t('machines.name')}
                                    defaultValue={item?.name}
                                    required
                                    error={errors.name}
                                />
                                <SelectField
                                    name="equipment_type"
                                    label={t('machines.eq_type')}
                                    options={options.equipmentTypes}
                                    emptyLabel={t('machines.not_set')}
                                    defaultValue={item?.equipment_type}
                                    error={errors.equipment_type}
                                />
                                <TextField
                                    name="manufacturer"
                                    label={t('machines.manufacturer')}
                                    defaultValue={item?.manufacturer}
                                    error={errors.manufacturer}
                                />
                                <TextField
                                    name="model"
                                    label={t('machines.model')}
                                    defaultValue={item?.model}
                                    error={errors.model}
                                />
                                <TextField
                                    name="serial_no"
                                    label={t('machines.serial_no')}
                                    defaultValue={item?.serial_no}
                                    error={errors.serial_no}
                                />
                                <TextField
                                    name="year_made"
                                    type="number"
                                    label={t('machines.year_made')}
                                    defaultValue={item?.year_made}
                                    error={errors.year_made}
                                />
                                <TextField
                                    name="country"
                                    label={t('machines.country')}
                                    defaultValue={item?.country}
                                    error={errors.country}
                                />
                                <TextField
                                    name="qty"
                                    type="number"
                                    label={t('machines.qty')}
                                    defaultValue={item?.qty}
                                    error={errors.qty}
                                />
                                <TextField
                                    name="rated_capacity"
                                    type="number"
                                    label={t('machines.rated_capacity')}
                                    defaultValue={item?.rated_capacity}
                                    error={errors.rated_capacity}
                                />
                                <TextField
                                    name="max_capacity"
                                    type="number"
                                    label={t('machines.max_capacity')}
                                    defaultValue={item?.max_capacity}
                                    error={errors.max_capacity}
                                />
                                <SelectField
                                    name="capacity_unit"
                                    label={t('machines.capacity_unit')}
                                    options={options.capacityUnits}
                                    emptyLabel={t('machines.not_set')}
                                    defaultValue={item?.capacity_unit}
                                    error={errors.capacity_unit}
                                />
                                <TextField
                                    name="heads"
                                    label={t('machines.heads')}
                                    defaultValue={item?.heads}
                                    error={errors.heads}
                                />
                                <TextField
                                    name="working_volume"
                                    label={t('machines.working_volume')}
                                    defaultValue={item?.working_volume}
                                    error={errors.working_volume}
                                />
                                <TextField
                                    name="voltage"
                                    label={t('machines.voltage')}
                                    defaultValue={item?.voltage}
                                    error={errors.voltage}
                                />
                                <TextField
                                    name="compressed_air"
                                    label={t('machines.compressed_air')}
                                    defaultValue={item?.compressed_air}
                                    error={errors.compressed_air}
                                />
                                <TextField
                                    name="temp_range"
                                    label={t('machines.temp_range')}
                                    defaultValue={item?.temp_range}
                                    error={errors.temp_range}
                                />
                                <TextField
                                    name="pressure"
                                    label={t('machines.pressure')}
                                    defaultValue={item?.pressure}
                                    error={errors.pressure}
                                />
                                <TextField
                                    name="power_kw"
                                    label={t('machines.power_kw')}
                                    defaultValue={item?.power_kw}
                                    error={errors.power_kw}
                                />
                                <TextField
                                    name="other_utility"
                                    label={t('machines.other_utility')}
                                    defaultValue={item?.other_utility}
                                    error={errors.other_utility}
                                />
                                <TextField
                                    name="dimension"
                                    label={t('machines.dimension')}
                                    defaultValue={item?.dimension}
                                    error={errors.dimension}
                                />
                                <TextField
                                    name="weight_kg"
                                    label={t('machines.weight')}
                                    defaultValue={item?.weight_kg}
                                    error={errors.weight_kg}
                                />
                                <SelectField
                                    name="condition"
                                    label={t('machines.condition')}
                                    options={options.conditions}
                                    emptyLabel={t('machines.not_set')}
                                    defaultValue={item?.condition}
                                    error={errors.condition}
                                />
                                <SelectField
                                    name="manual_status"
                                    label={t('machines.manual_status')}
                                    options={options.manualStatuses}
                                    emptyLabel={t('machines.not_set')}
                                    defaultValue={item?.manual_status}
                                    error={errors.manual_status}
                                />
                                <TextField
                                    name="manual_link"
                                    label={t('machines.manual_link')}
                                    defaultValue={item?.manual_link}
                                    error={errors.manual_link}
                                />
                                <TextField
                                    name="drawing_link"
                                    label={t('machines.drawing_link')}
                                    defaultValue={item?.drawing_link}
                                    error={errors.drawing_link}
                                />
                                {(
                                    [
                                        ['units_good', item?.units_good],
                                        [
                                            'units_attention',
                                            item?.units_attention,
                                        ],
                                        [
                                            'units_maintenance',
                                            item?.units_maintenance,
                                        ],
                                        [
                                            'units_out_of_service',
                                            item?.units_out_of_service,
                                        ],
                                        [
                                            'units_to_verify',
                                            item?.units_to_verify,
                                        ],
                                    ] as const
                                ).map(([name, value]) => (
                                    <TextField
                                        key={name}
                                        name={name}
                                        type="number"
                                        label={t(`machines.${name}`)}
                                        defaultValue={value}
                                        error={errors[name]}
                                    />
                                ))}
                                <AreaField
                                    name="condition_detail"
                                    label={t('machines.condition_detail')}
                                    className="sm:col-span-2"
                                    defaultValue={item?.condition_detail}
                                    error={errors.condition_detail}
                                />
                                <AreaField
                                    name="other_spec"
                                    label={t('machines.other_spec')}
                                    className="sm:col-span-2"
                                    defaultValue={item?.other_spec}
                                    error={errors.other_spec}
                                />
                                <AreaField
                                    name="remarks"
                                    label={t('machines.remarks')}
                                    className="sm:col-span-2"
                                    defaultValue={item?.remarks}
                                    error={errors.remarks}
                                />
                            </FormGrid>
                            <DialogFooter>
                                <Button type="submit" disabled={processing}>
                                    {t('machines.save')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

const TEAL = 'bg-[#2a7f8f] text-white';
const NAVY = 'bg-[#1f3a5f] text-white hover:bg-[#1f3a5f]';

function conditionClass(condition: string | null): string {
    switch (condition) {
        case 'Good':
            return 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300';
        case 'Needs Attention':
        case 'To be verified':
            return 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300';
        case 'Under Maintenance':
            return 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-300';
        case 'Out of Service':
            return 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300';
        default:
            return 'bg-muted text-muted-foreground';
    }
}

/** One label/value row of the Line Search info block (teal label cell). */
function InfoRow({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div className="grid grid-cols-[8.5rem_minmax(0,1fr)] border-b last:border-b-0">
            <div className={`${TEAL} px-3 py-2 text-xs font-semibold`}>
                {label}
            </div>
            <div className="min-w-0 px-3 py-2 text-sm break-words">
                {children || <span className="text-muted-foreground">-</span>}
            </div>
        </div>
    );
}

/** Layout / Tooling / Manual / Drawing: a URL opens, a file path is shown as linked. */
function FileLink({ value }: { value: string | null }) {
    const { t } = useTranslation();
    const v = (value ?? '').trim();

    if (!v) {
        return (
            <span className="text-muted-foreground">
                {t('machines.ls.not_linked')}
            </span>
        );
    }

    if (/^https?:\/\//i.test(v)) {
        return (
            <a
                href={v}
                target="_blank"
                rel="noopener noreferrer"
                className="font-medium text-sky-700 underline underline-offset-2 dark:text-sky-400"
            >
                {t('machines.ls.open')}
            </a>
        );
    }

    return (
        <span title={v} className="text-sm">
            {t('machines.ls.linked')}
        </span>
    );
}

function capacityText(
    value: number | null,
    unit: string | null,
): string | null {
    return value ? `${value.toLocaleString()} ${unit ?? ''}`.trim() : null;
}

/** The Excel "Line_Search" sheet: pick a line, see its info and every machine with specs. */
export default function MachineLineShow({
    line,
    equipment,
    summary,
    allLines,
    plants,
    options,
}: PageProps) {
    const { t } = useTranslation();
    const [dialog, setDialog] = useState<{
        open: boolean;
        item: Equipment | null;
    }>({ open: false, item: null });
    const [lineDialog, setLineDialog] = useState(false);

    const location = [line.plant?.name, line.building, line.floor, line.area]
        .filter(Boolean)
        .join(' / ');
    const complete = line.data_check === 'Complete';
    const updated = (line as Line & { updated_at?: string }).updated_at;

    return (
        <>
            <Head title={line.line_code} />
            <div className="space-y-6 p-4">
                <Heading
                    title={t('machines.title')}
                    description={t('machines.description')}
                />
                <MachineTabs active="search" searchLineId={line.id} />

                <div className="space-y-3">
                    <div>
                        <h2 className="text-lg font-semibold tracking-wide">
                            {t('machines.ls.title')}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {t('machines.ls.hint')}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-3">
                        <span className="text-sm font-semibold">
                            {t('machines.ls.line_id')}
                        </span>
                        <div className="w-72 rounded-md bg-amber-100 p-1 dark:bg-amber-950">
                            <Combobox
                                value={String(line.id)}
                                onChange={(id) =>
                                    id &&
                                    router.visit(machinesShow(Number(id)).url)
                                }
                                options={allLines.map((l) => ({
                                    value: String(l.id),
                                    label: `${l.line_code} - ${l.name}`,
                                }))}
                                placeholder={t('machines.ls.pick')}
                                searchPlaceholder={t('machines.ls.search_line')}
                                emptyMessage={t('machines.ls.no_line')}
                                className="font-semibold"
                            />
                        </div>
                        <span className="text-sm font-medium text-[#2a7f8f]">
                            {line.name} &nbsp;|&nbsp; {line.status}
                        </span>
                        <Button
                            variant="outline"
                            size="sm"
                            className="ml-auto"
                            onClick={() => setLineDialog(true)}
                        >
                            {t('machines.ls.edit_line')}
                        </Button>
                    </div>
                </div>

                <LineFormDialog
                    key={`line-${line.id}`}
                    open={lineDialog}
                    onOpenChange={setLineDialog}
                    line={line}
                    plants={plants}
                    options={options}
                />

                <div className="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                    <div className="space-y-4">
                        <div className="grid gap-x-4 overflow-hidden rounded-md border lg:grid-cols-2">
                            <div>
                                <InfoRow label={t('machines.ls.line_name')}>
                                    {line.name}
                                </InfoRow>
                                <InfoRow label={t('machines.category')}>
                                    {line.category}
                                </InfoRow>
                                <InfoRow label={t('machines.line_type')}>
                                    {line.line_type}
                                </InfoRow>
                                <InfoRow label={t('machines.area')}>
                                    {location}
                                </InfoRow>
                                <InfoRow label={t('machines.status')}>
                                    <Badge
                                        variant="outline"
                                        className={statusClass(line.status)}
                                    >
                                        {line.status}
                                    </Badge>
                                </InfoRow>
                                <InfoRow label={t('machines.ls.pic')}>
                                    {line.pic}
                                </InfoRow>
                            </div>
                            <div className="border-t lg:border-t-0 lg:border-l">
                                <InfoRow
                                    label={t('machines.ls.rated_capacity')}
                                >
                                    {capacityText(
                                        line.rated_capacity,
                                        line.capacity_unit,
                                    )}
                                </InfoRow>
                                <InfoRow label={t('machines.ls.pack_format')}>
                                    {line.pack_format}
                                </InfoRow>
                                <InfoRow label={t('machines.ls.automation')}>
                                    {line.automation_level}
                                </InfoRow>
                                <InfoRow
                                    label={t(
                                        'machines.ls.equipment_registered',
                                    )}
                                >
                                    {summary.equipment}
                                </InfoRow>
                                <InfoRow label={t('machines.ls.last_updated')}>
                                    {updated
                                        ? new Date(updated).toLocaleDateString(
                                              undefined,
                                              {
                                                  day: '2-digit',
                                                  month: 'short',
                                                  year: 'numeric',
                                              },
                                          )
                                        : null}
                                </InfoRow>
                                <InfoRow label={t('machines.ls.data_check')}>
                                    <span
                                        className={
                                            complete
                                                ? 'font-medium text-emerald-700 dark:text-emerald-400'
                                                : 'font-medium text-amber-700 dark:text-amber-400'
                                        }
                                    >
                                        {complete
                                            ? t('machines.ls.complete')
                                            : t('machines.ls.incomplete')}
                                    </span>
                                </InfoRow>
                            </div>
                        </div>
                        <div className="overflow-hidden rounded-md border">
                            <InfoRow label={t('machines.ls.products_run')}>
                                {line.products}
                            </InfoRow>
                        </div>
                    </div>

                    <div className="h-fit overflow-hidden rounded-md border">
                        <InfoRow label={t('machines.ls.layout')}>
                            <FileLink value={line.layout_link} />
                        </InfoRow>
                        <InfoRow label={t('machines.ls.tooling')}>
                            <FileLink value={line.tooling_link} />
                        </InfoRow>
                        <InfoRow label={t('machines.ls.manpower')}>
                            {line.manpower}
                        </InfoRow>
                        <InfoRow label={t('machines.ls.remarks')}>
                            {line.remarks}
                        </InfoRow>
                    </div>
                </div>

                <EquipmentDialog
                    key={dialog.item?.id ?? 'new'}
                    open={dialog.open}
                    onOpenChange={(open) => setDialog((s) => ({ ...s, open }))}
                    lineId={line.id}
                    item={dialog.item}
                    options={options}
                />

                <div className="overflow-hidden rounded-md border">
                    <div
                        className={`${NAVY} flex flex-wrap items-center justify-between gap-2 px-3 py-2`}
                    >
                        <h3 className="text-sm font-semibold tracking-wide">
                            {t('machines.ls.eq_heading')} &nbsp;(
                            {t('machines.ls.eq_summary', {
                                equipment: summary.equipment,
                                units: summary.units,
                            })}
                            )
                        </h3>
                        <Button
                            size="sm"
                            variant="secondary"
                            onClick={() =>
                                setDialog({ open: true, item: null })
                            }
                        >
                            {t('machines.add_equipment')}
                        </Button>
                    </div>
                    <Table>
                        <TableHeader>
                            <TableRow className={NAVY}>
                                {[
                                    t('machines.eq_code'),
                                    t('machines.name'),
                                    t('machines.eq_type'),
                                    t('machines.manufacturer'),
                                    t('machines.model'),
                                    t('machines.ls.capacity_max'),
                                    t('machines.power_kw'),
                                    t('machines.dimension'),
                                    t('machines.ls.working_spec'),
                                    t('machines.condition'),
                                    t('machines.ls.manual'),
                                    t('machines.ls.drawing'),
                                    t('machines.remarks'),
                                    t('machines.ls.action'),
                                ].map((h) => (
                                    <TableHead
                                        key={h}
                                        className="text-xs leading-tight font-semibold whitespace-normal text-white"
                                    >
                                        {h}
                                    </TableHead>
                                ))}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {equipment.map((e) => (
                                <TableRow key={e.id} className="align-top">
                                    <TableCell className="font-mono text-xs whitespace-nowrap">
                                        {e.equipment_code}
                                    </TableCell>
                                    <TableCell className="font-medium">
                                        {e.name}
                                    </TableCell>
                                    <TableCell>
                                        {e.equipment_type ?? '-'}
                                    </TableCell>
                                    <TableCell>
                                        {e.manufacturer ?? '-'}
                                    </TableCell>
                                    <TableCell>{e.model ?? '-'}</TableCell>
                                    <TableCell className="whitespace-nowrap">
                                        {capacityText(
                                            e.max_capacity ?? e.rated_capacity,
                                            e.capacity_unit,
                                        ) ?? '-'}
                                    </TableCell>
                                    <TableCell>{e.power_kw ?? '-'}</TableCell>
                                    <TableCell>{e.dimension ?? '-'}</TableCell>
                                    <TableCell className="max-w-64 text-xs break-words whitespace-normal">
                                        {[e.working_volume, e.other_spec]
                                            .filter(Boolean)
                                            .join(' | ') || '-'}
                                    </TableCell>
                                    <TableCell className="whitespace-nowrap">
                                        {e.condition ? (
                                            <Badge
                                                variant="outline"
                                                className={conditionClass(
                                                    e.condition,
                                                )}
                                            >
                                                {e.condition}
                                            </Badge>
                                        ) : (
                                            '-'
                                        )}
                                        <span className="block text-xs text-muted-foreground">
                                            {e.qty ?? '-'}{' '}
                                            {t('machines.units_short')}
                                            {e.condition_check.startsWith(
                                                'Mismatch',
                                            ) && ` · ${e.condition_check}`}
                                        </span>
                                    </TableCell>
                                    <TableCell>
                                        <FileLink value={e.manual_link} />
                                    </TableCell>
                                    <TableCell>
                                        <FileLink value={e.drawing_link} />
                                    </TableCell>
                                    <TableCell className="max-w-64 text-xs break-words whitespace-normal">
                                        {e.remarks ?? '-'}
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex gap-2">
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                onClick={() =>
                                                    setDialog({
                                                        open: true,
                                                        item: e,
                                                    })
                                                }
                                            >
                                                {t('master_data.actions.edit')}
                                            </Button>
                                            <ConfirmDialog
                                                trigger={
                                                    <Button
                                                        variant="destructive"
                                                        size="sm"
                                                    >
                                                        {t(
                                                            'master_data.actions.delete',
                                                        )}
                                                    </Button>
                                                }
                                                title={t(
                                                    'machines.delete_eq_title',
                                                )}
                                                description={t(
                                                    'machines.delete_eq_desc',
                                                    {
                                                        code: e.equipment_code,
                                                        name: e.name,
                                                    },
                                                )}
                                                confirmLabel={t(
                                                    'master_data.actions.delete',
                                                )}
                                                formProps={EquipmentController.destroy.form(
                                                    e.id,
                                                )}
                                            />
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                            {equipment.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={14}
                                        className="p-4 text-center text-muted-foreground"
                                    >
                                        {t('machines.eq_empty')}
                                    </TableCell>
                                </TableRow>
                            )}
                        </TableBody>
                    </Table>
                </div>
            </div>
        </>
    );
}

MachineLineShow.layout = {
    breadcrumbs: [{ title: 'Machines', href: machinesIndex() }],
};

export { machinesShow };
