import { Form, Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import MasterDataController from '@/actions/App/Http/Controllers/MasterDataController';
import { ConfirmDialog } from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { FgFormDialog } from '@/components/master-data/fg-form-dialog';
import { PaginationFooter } from '@/components/pagination-footer';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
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
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useTranslation } from '@/hooks/use-translation';
import { index as masterDataIndex } from '@/routes/master-data';

type Tab = 'fg' | 'wip' | 'bulk' | 'rm' | 'pm';

/** Tabs with an editable master; WIP and Raw Material are read-only iERP lists. */
type EditableTab = 'fg' | 'bulk' | 'pm';

const EDITABLE: Tab[] = ['fg', 'bulk', 'pm'];

/** iERP supply type each editable master expects for its codes. */
const OWN_SUPPLY_TYPE: Record<EditableTab, string> = {
    fg: '1',
    bulk: '3',
    pm: '7',
};

type IerpTag = {
    ierp_supply_type: string | null;
    ierp_status: string | null;
    ierp_item_type: string | null;
};

type IerpRow = {
    id: number;
    code: string;
    name: string;
    management_type: string | null;
    unit: string | null;
    ierp_status: string | null;
    is_active: boolean;
};

type FgRow = {
    id: number;
    fg_code: string;
    name: string;
    product_type: string | null;
    is_active: boolean;
    is_verified: boolean;
    source: string;
    bulks: { code: string; primary: boolean }[];
    pm_codes: string[];
} & IerpTag;

type BulkRow = {
    id: number;
    bulk_code: string;
    name: string | null;
    is_active: boolean;
    source: string;
    fg_count: number;
} & IerpTag;

type PmRow = {
    id: number;
    pm_code: string;
    name: string;
    pm_type: string | null;
    supplier: string | null;
    uom: string | null;
    description: string | null;
    is_active: boolean;
    is_verified: boolean;
    fg_count: number;
} & IerpTag;

type Page<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
};

type PageProps = {
    tab: Tab;
    filters: { q: string; status: string };
    items: Page<FgRow | BulkRow | PmRow | IerpRow>;
    counts: Record<Tab, number>;
    pmTypes: string[];
    can: { manage: boolean };
};

const TABS: Tab[] = ['fg', 'wip', 'bulk', 'rm', 'pm'];

/**
 * Where this code stands against the iERP item list: missing there, filed
 * under another supply type, or discontinued (status Z).
 */
function Tip({ tip, children }: { tip: string; children: React.ReactNode }) {
    const { t } = useTranslation();

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <span className="cursor-help">{children}</span>
            </TooltipTrigger>
            <TooltipContent className="max-w-xs">{t(tip)}</TooltipContent>
        </Tooltip>
    );
}

function IerpBadge({ tab, tag }: { tab: EditableTab; tag: IerpTag }) {
    const { t } = useTranslation();

    if (tag.ierp_supply_type === null) {
        return (
            <Tip tip="central_master.tips.not_in_ierp">
                <Badge
                    variant="outline"
                    className="text-xs text-muted-foreground"
                >
                    {t('central_master.ierp.not_in_ierp')}
                </Badge>
            </Tip>
        );
    }

    return (
        <>
            {tag.ierp_supply_type !== OWN_SUPPLY_TYPE[tab] && (
                <Tip tip="central_master.tips.other_type">
                    <Badge className="bg-amber-100 text-xs text-amber-900 dark:bg-amber-900/40 dark:text-amber-200">
                        {t('central_master.ierp.other_type', {
                            type: t(
                                `central_master.ierp.types.${tag.ierp_supply_type}`,
                            ),
                        })}
                    </Badge>
                </Tip>
            )}
            {tag.ierp_status === 'Z' && (
                <Tip tip="central_master.tips.discontinued">
                    <Badge variant="outline" className="text-xs">
                        {t('central_master.ierp.discontinued')}
                    </Badge>
                </Tip>
            )}
        </>
    );
}

function Field({
    id,
    label,
    error,
    hint,
    children,
}: {
    id: string;
    label: string;
    error?: string;
    hint?: string;
    children: React.ReactNode;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}

function BulkFormDialog({
    open,
    onOpenChange,
    row,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    row: BulkRow | null;
}) {
    const { t } = useTranslation();

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {row
                            ? t('central_master.form.bulk_title_edit')
                            : t('central_master.form.bulk_title_create')}
                    </DialogTitle>
                </DialogHeader>
                <Form
                    {...MasterDataController.storeBulk.form()}
                    options={{ preserveScroll: true }}
                    onSuccess={() => onOpenChange(false)}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            {row && (
                                <input type="hidden" name="id" value={row.id} />
                            )}
                            <Field
                                id="bulk_code"
                                label={t('central_master.columns.bulk_code')}
                                error={errors.bulk_code}
                            >
                                <Input
                                    id="bulk_code"
                                    name="bulk_code"
                                    required
                                    readOnly={row !== null}
                                    className={
                                        row ? 'bg-muted font-mono' : 'font-mono'
                                    }
                                    defaultValue={row?.bulk_code ?? ''}
                                />
                            </Field>
                            <Field
                                id="bulk_name"
                                label={t('central_master.columns.name')}
                                error={errors.name}
                            >
                                <Input
                                    id="bulk_name"
                                    name="name"
                                    defaultValue={row?.name ?? ''}
                                />
                            </Field>
                            <DialogFooter>
                                <Button type="submit" disabled={processing}>
                                    {t('central_master.actions.save')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function PmFormDialog({
    open,
    onOpenChange,
    row,
    pmTypes,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    row: PmRow | null;
    pmTypes: string[];
}) {
    const { t } = useTranslation();

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>
                        {row
                            ? t('central_master.form.pm_title_edit')
                            : t('central_master.form.pm_title_create')}
                    </DialogTitle>
                </DialogHeader>
                <Form
                    {...MasterDataController.storePackagingMaterial.form()}
                    options={{ preserveScroll: true }}
                    onSuccess={() => onOpenChange(false)}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            {row && (
                                <input type="hidden" name="id" value={row.id} />
                            )}
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field
                                    id="pm_code"
                                    label={t('central_master.columns.pm_code')}
                                    error={errors.pm_code}
                                >
                                    <Input
                                        id="pm_code"
                                        name="pm_code"
                                        required
                                        readOnly={row !== null}
                                        className={
                                            row
                                                ? 'bg-muted font-mono'
                                                : 'font-mono'
                                        }
                                        defaultValue={row?.pm_code ?? ''}
                                    />
                                </Field>
                                <Field
                                    id="pm_type"
                                    label={t('central_master.columns.pm_type')}
                                    error={errors.pm_type}
                                >
                                    <Select
                                        name="pm_type"
                                        defaultValue={row?.pm_type ?? undefined}
                                    >
                                        <SelectTrigger id="pm_type">
                                            <SelectValue
                                                placeholder={t(
                                                    'central_master.form.none',
                                                )}
                                            />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {pmTypes.map((type) => (
                                                <SelectItem
                                                    key={type}
                                                    value={type}
                                                >
                                                    {t(
                                                        `central_master.pm_types.${type}`,
                                                    )}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </Field>
                            </div>
                            <Field
                                id="pm_name"
                                label={t('central_master.columns.name')}
                                error={errors.name}
                            >
                                <Input
                                    id="pm_name"
                                    name="name"
                                    required
                                    defaultValue={row?.name ?? ''}
                                />
                            </Field>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field
                                    id="supplier"
                                    label={t('central_master.columns.supplier')}
                                    error={errors.supplier}
                                >
                                    <Input
                                        id="supplier"
                                        name="supplier"
                                        defaultValue={row?.supplier ?? ''}
                                    />
                                </Field>
                                <Field
                                    id="uom"
                                    label={t('central_master.columns.uom')}
                                    error={errors.uom}
                                >
                                    <Input
                                        id="uom"
                                        name="uom"
                                        defaultValue={row?.uom ?? ''}
                                    />
                                </Field>
                            </div>
                            <Field
                                id="description"
                                label={t('central_master.columns.description')}
                                error={errors.description}
                            >
                                <Textarea
                                    id="description"
                                    name="description"
                                    rows={3}
                                    defaultValue={row?.description ?? ''}
                                />
                            </Field>
                            <DialogFooter>
                                <Button type="submit" disabled={processing}>
                                    {t('central_master.actions.save')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function ActiveBadge({ active }: { active: boolean }) {
    const { t } = useTranslation();

    return (
        <Tip tip={`central_master.tips.${active ? 'active' : 'inactive'}`}>
            <Badge variant={active ? 'secondary' : 'outline'}>
                {t(`central_master.status.${active ? 'active' : 'inactive'}`)}
            </Badge>
        </Tip>
    );
}

function VerifiedBadge({ verified }: { verified: boolean }) {
    const { t } = useTranslation();

    return verified ? (
        <Tip tip="central_master.tips.verified">
            <Badge className="bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">
                {t('central_master.status.verified')}
            </Badge>
        </Tip>
    ) : (
        <Tip tip="central_master.tips.unverified">
            <Badge variant="outline">
                {t('central_master.status.unverified')}
            </Badge>
        </Tip>
    );
}

function ToggleActive({
    entity,
    id,
    active,
    code,
}: {
    entity: Tab;
    id: number;
    active: boolean;
    code: string;
}) {
    const { t } = useTranslation();
    const label = t(
        `central_master.actions.${active ? 'deactivate' : 'activate'}`,
    );

    return (
        <ConfirmDialog
            trigger={
                <Button variant="outline" size="sm">
                    {label}
                </Button>
            }
            title={label}
            description={code}
            confirmLabel={label}
            confirmVariant="default"
            formProps={MasterDataController.toggleActive.form({ entity, id })}
        />
    );
}

/**
 * Piloting feedback #4: one "BOM" column with the FG's Bulk and PM codes.
 * A star marks the primary bulk when there is more than one.
 */
function BomSummary({
    bulks,
    pmCodes,
}: {
    bulks: { code: string; primary: boolean }[];
    pmCodes: string[];
}) {
    const { t } = useTranslation();

    if (bulks.length === 0 && pmCodes.length === 0) {
        return <span className="text-muted-foreground">—</span>;
    }

    const shownPm = pmCodes.slice(0, 4);

    return (
        <div className="grid gap-0.5">
            {bulks.map((b) => (
                <div key={`b-${b.code}`} className="flex items-center gap-1.5">
                    <span className="w-9 shrink-0 text-[10px] text-muted-foreground uppercase">
                        {t('central_master.form.bom_bulk')}
                    </span>
                    <span className="font-mono">
                        {b.code}
                        {b.primary && bulks.length > 1 && (
                            <span className="ml-1 text-muted-foreground">
                                *
                            </span>
                        )}
                    </span>
                </div>
            ))}
            {shownPm.map((code) => (
                <div key={`p-${code}`} className="flex items-center gap-1.5">
                    <span className="w-9 shrink-0 text-[10px] text-muted-foreground uppercase">
                        {t('central_master.form.bom_pm')}
                    </span>
                    <span className="font-mono">{code}</span>
                </div>
            ))}
            {pmCodes.length > shownPm.length && (
                <span className="text-muted-foreground">
                    {t('central_master.form.bom_more', {
                        count: pmCodes.length - shownPm.length,
                    })}
                </span>
            )}
        </div>
    );
}

export default function MasterDataIndex({
    tab,
    filters,
    items,
    counts,
    pmTypes,
    can,
}: PageProps) {
    const { t } = useTranslation();
    const [q, setQ] = useState(filters.q);
    const [status, setStatus] = useState(filters.status || 'all');

    // The Assessment form links here with ?create=1 to add a missing FG.
    const [dialog, setDialog] = useState<{
        kind: EditableTab;
        row: FgRow | BulkRow | PmRow | null;
    } | null>(() =>
        can.manage &&
        tab === 'fg' &&
        typeof window !== 'undefined' &&
        new URLSearchParams(window.location.search).get('create') === '1'
            ? { kind: 'fg', row: null }
            : null,
    );

    function applyFilters(event: FormEvent) {
        event.preventDefault();
        router.get(
            masterDataIndex().url,
            { tab, q, status: status === 'all' ? '' : status },
            { preserveState: true, replace: true },
        );
    }

    const editable = EDITABLE.includes(tab);
    const ierpTab = !editable;
    const addLabel = editable ? t(`central_master.actions.add_${tab}`) : '';

    return (
        <>
            <Head title={t('central_master.head_title')} />

            <div className="space-y-6 p-4">
                <Heading
                    title={t('central_master.title')}
                    description={t('central_master.description')}
                />

                {ierpTab && (
                    <Alert>
                        <AlertDescription>
                            {t('central_master.ierp.readonly_tab')}
                        </AlertDescription>
                    </Alert>
                )}

                {!can.manage && editable && (
                    <Alert>
                        <AlertDescription>
                            {t('central_master.readonly_note')}
                        </AlertDescription>
                    </Alert>
                )}

                <div className="flex flex-wrap gap-2">
                    {TABS.map((key) => (
                        <Button
                            key={key}
                            asChild
                            variant={key === tab ? 'default' : 'outline'}
                        >
                            <Link
                                href={
                                    masterDataIndex({ query: { tab: key } }).url
                                }
                            >
                                {t(`central_master.tabs.${key}`)}
                                <span className="ml-2 text-xs opacity-80">
                                    {counts[key].toLocaleString()}
                                </span>
                            </Link>
                        </Button>
                    ))}
                </div>

                <Card>
                    <CardHeader>
                        <div className="flex flex-wrap items-end justify-between gap-3">
                            <form
                                onSubmit={applyFilters}
                                className="flex flex-wrap items-end gap-3"
                            >
                                <div className="grid gap-1">
                                    <Label htmlFor="q">
                                        {t('central_master.filters.search')}
                                    </Label>
                                    <Input
                                        id="q"
                                        value={q}
                                        onChange={(e) => setQ(e.target.value)}
                                        className="w-64"
                                    />
                                </div>
                                <div className="grid gap-1">
                                    <Label htmlFor="status_filter">
                                        {t('central_master.filters.status')}
                                    </Label>
                                    <Select
                                        value={status}
                                        onValueChange={setStatus}
                                    >
                                        <SelectTrigger
                                            id="status_filter"
                                            className="w-56"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="all">
                                                {t(
                                                    'central_master.filters.all',
                                                )}
                                            </SelectItem>
                                            <SelectItem value="active">
                                                {t(
                                                    'central_master.filters.active',
                                                )}
                                            </SelectItem>
                                            <SelectItem value="inactive">
                                                {t(
                                                    'central_master.filters.inactive',
                                                )}
                                            </SelectItem>
                                            {(tab === 'fg' || tab === 'pm') && (
                                                <SelectItem value="unverified">
                                                    {t(
                                                        'central_master.filters.unverified',
                                                    )}
                                                </SelectItem>
                                            )}
                                            {editable && (
                                                <>
                                                    <SelectItem value="ierp_mismatch">
                                                        {t(
                                                            'central_master.filters.ierp_mismatch',
                                                        )}
                                                    </SelectItem>
                                                    <SelectItem value="not_in_ierp">
                                                        {t(
                                                            'central_master.filters.not_in_ierp',
                                                        )}
                                                    </SelectItem>
                                                </>
                                            )}
                                        </SelectContent>
                                    </Select>
                                </div>
                                <Button type="submit" variant="outline">
                                    {t('central_master.filters.apply')}
                                </Button>
                            </form>
                            {can.manage && editable && (
                                <Button
                                    type="button"
                                    onClick={() =>
                                        setDialog({
                                            kind: tab as EditableTab,
                                            row: null,
                                        })
                                    }
                                >
                                    {addLabel}
                                </Button>
                            )}
                        </div>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <Table>
                            <TableHeader>
                                {tab === 'fg' && (
                                    <TableRow>
                                        <TableHead>
                                            {t(
                                                'central_master.columns.fg_code',
                                            )}
                                        </TableHead>
                                        <TableHead>
                                            {t('central_master.columns.name')}
                                        </TableHead>
                                        <TableHead>
                                            {t('central_master.columns.bom')}
                                        </TableHead>
                                        <TableHead>
                                            {t('central_master.columns.status')}
                                        </TableHead>
                                        {can.manage && (
                                            <TableHead>
                                                {t(
                                                    'central_master.columns.action',
                                                )}
                                            </TableHead>
                                        )}
                                    </TableRow>
                                )}
                                {ierpTab && (
                                    <TableRow>
                                        <TableHead>
                                            {t('central_master.columns.code')}
                                        </TableHead>
                                        <TableHead>
                                            {t('central_master.columns.name')}
                                        </TableHead>
                                        <TableHead>
                                            {t(
                                                'central_master.columns.management_type',
                                            )}
                                        </TableHead>
                                        <TableHead>
                                            {t('central_master.columns.uom')}
                                        </TableHead>
                                        <TableHead>
                                            {t('central_master.columns.status')}
                                        </TableHead>
                                    </TableRow>
                                )}
                                {tab === 'bulk' && (
                                    <TableRow>
                                        <TableHead>
                                            {t(
                                                'central_master.columns.bulk_code',
                                            )}
                                        </TableHead>
                                        <TableHead>
                                            {t('central_master.columns.name')}
                                        </TableHead>
                                        <TableHead>
                                            {t(
                                                'central_master.columns.fg_count',
                                            )}
                                        </TableHead>
                                        <TableHead>
                                            {t('central_master.columns.source')}
                                        </TableHead>
                                        <TableHead>
                                            {t('central_master.columns.status')}
                                        </TableHead>
                                        {can.manage && (
                                            <TableHead>
                                                {t(
                                                    'central_master.columns.action',
                                                )}
                                            </TableHead>
                                        )}
                                    </TableRow>
                                )}
                                {tab === 'pm' && (
                                    <TableRow>
                                        <TableHead>
                                            {t(
                                                'central_master.columns.pm_code',
                                            )}
                                        </TableHead>
                                        <TableHead>
                                            {t('central_master.columns.name')}
                                        </TableHead>
                                        <TableHead>
                                            {t(
                                                'central_master.columns.pm_type',
                                            )}
                                        </TableHead>
                                        <TableHead>
                                            {t(
                                                'central_master.columns.supplier',
                                            )}
                                        </TableHead>
                                        <TableHead>
                                            {t('central_master.columns.uom')}
                                        </TableHead>
                                        <TableHead>
                                            {t(
                                                'central_master.columns.fg_count',
                                            )}
                                        </TableHead>
                                        <TableHead>
                                            {t('central_master.columns.status')}
                                        </TableHead>
                                        {can.manage && (
                                            <TableHead>
                                                {t(
                                                    'central_master.columns.action',
                                                )}
                                            </TableHead>
                                        )}
                                    </TableRow>
                                )}
                            </TableHeader>
                            <TableBody>
                                {tab === 'fg' &&
                                    (items.data as FgRow[]).map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell className="font-mono">
                                                {row.fg_code}
                                            </TableCell>
                                            <TableCell className="max-w-md whitespace-normal">
                                                {row.name}
                                            </TableCell>
                                            <TableCell className="text-xs">
                                                <BomSummary
                                                    bulks={row.bulks}
                                                    pmCodes={row.pm_codes}
                                                />
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex flex-wrap gap-1">
                                                    <ActiveBadge
                                                        active={row.is_active}
                                                    />
                                                    <VerifiedBadge
                                                        verified={
                                                            row.is_verified
                                                        }
                                                    />
                                                    <IerpBadge
                                                        tab="fg"
                                                        tag={row}
                                                    />
                                                </div>
                                            </TableCell>
                                            {can.manage && (
                                                <TableCell>
                                                    <div className="flex gap-2">
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={() =>
                                                                setDialog({
                                                                    kind: 'fg',
                                                                    row,
                                                                })
                                                            }
                                                        >
                                                            {t(
                                                                'central_master.actions.edit',
                                                            )}
                                                        </Button>
                                                        <ToggleActive
                                                            entity="fg"
                                                            id={row.id}
                                                            active={
                                                                row.is_active
                                                            }
                                                            code={row.fg_code}
                                                        />
                                                    </div>
                                                </TableCell>
                                            )}
                                        </TableRow>
                                    ))}

                                {ierpTab &&
                                    (items.data as IerpRow[]).map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell className="font-mono">
                                                {row.code}
                                            </TableCell>
                                            <TableCell className="max-w-md whitespace-normal">
                                                {row.name}
                                            </TableCell>
                                            <TableCell className="text-xs">
                                                {row.management_type ?? '—'}
                                            </TableCell>
                                            <TableCell>
                                                {row.unit ?? '—'}
                                            </TableCell>
                                            <TableCell>
                                                {row.is_active ? (
                                                    <Badge variant="secondary">
                                                        {t(
                                                            'central_master.ierp.in_use',
                                                        )}
                                                    </Badge>
                                                ) : (
                                                    <Badge variant="outline">
                                                        {t(
                                                            'central_master.ierp.discontinued',
                                                        )}
                                                    </Badge>
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    ))}

                                {tab === 'bulk' &&
                                    (items.data as BulkRow[]).map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell className="font-mono">
                                                {row.bulk_code}
                                            </TableCell>
                                            <TableCell>
                                                {row.name ?? '—'}
                                            </TableCell>
                                            <TableCell>
                                                {row.fg_count}
                                            </TableCell>
                                            <TableCell className="text-xs">
                                                {t(
                                                    `central_master.source.${row.source}`,
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex flex-wrap gap-1">
                                                    <ActiveBadge
                                                        active={row.is_active}
                                                    />
                                                    <IerpBadge
                                                        tab="bulk"
                                                        tag={row}
                                                    />
                                                </div>
                                            </TableCell>
                                            {can.manage && (
                                                <TableCell>
                                                    <div className="flex gap-2">
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={() =>
                                                                setDialog({
                                                                    kind: 'bulk',
                                                                    row,
                                                                })
                                                            }
                                                        >
                                                            {t(
                                                                'central_master.actions.edit',
                                                            )}
                                                        </Button>
                                                        <ToggleActive
                                                            entity="bulk"
                                                            id={row.id}
                                                            active={
                                                                row.is_active
                                                            }
                                                            code={row.bulk_code}
                                                        />
                                                    </div>
                                                </TableCell>
                                            )}
                                        </TableRow>
                                    ))}

                                {tab === 'pm' &&
                                    (items.data as PmRow[]).map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell className="font-mono">
                                                {row.pm_code}
                                            </TableCell>
                                            <TableCell className="max-w-md whitespace-normal">
                                                {row.name}
                                            </TableCell>
                                            <TableCell>
                                                {row.pm_type
                                                    ? t(
                                                          `central_master.pm_types.${row.pm_type}`,
                                                      )
                                                    : '—'}
                                            </TableCell>
                                            <TableCell>
                                                {row.supplier ?? '—'}
                                            </TableCell>
                                            <TableCell>
                                                {row.uom ?? '—'}
                                            </TableCell>
                                            <TableCell>
                                                {row.fg_count}
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex flex-wrap gap-1">
                                                    <ActiveBadge
                                                        active={row.is_active}
                                                    />
                                                    <VerifiedBadge
                                                        verified={
                                                            row.is_verified
                                                        }
                                                    />
                                                    <IerpBadge
                                                        tab="pm"
                                                        tag={row}
                                                    />
                                                </div>
                                            </TableCell>
                                            {can.manage && (
                                                <TableCell>
                                                    <div className="flex gap-2">
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={() =>
                                                                setDialog({
                                                                    kind: 'pm',
                                                                    row,
                                                                })
                                                            }
                                                        >
                                                            {t(
                                                                'central_master.actions.edit',
                                                            )}
                                                        </Button>
                                                        <ToggleActive
                                                            entity="pm"
                                                            id={row.id}
                                                            active={
                                                                row.is_active
                                                            }
                                                            code={row.pm_code}
                                                        />
                                                    </div>
                                                </TableCell>
                                            )}
                                        </TableRow>
                                    ))}

                                {items.data.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={8}
                                            className="p-4 text-center text-muted-foreground"
                                        >
                                            {t('central_master.empty')}
                                        </TableCell>
                                    </TableRow>
                                )}
                            </TableBody>
                        </Table>

                        <PaginationFooter
                            url={masterDataIndex().url}
                            query={{
                                tab,
                                q: filters.q || undefined,
                                status: filters.status || undefined,
                            }}
                            currentPage={items.current_page}
                            lastPage={items.last_page}
                            total={items.total}
                            itemLabel={t('central_master.item_label')}
                        />
                    </CardContent>
                </Card>
            </div>

            {dialog?.kind === 'fg' && (
                <FgFormDialog
                    open
                    onOpenChange={(open) => !open && setDialog(null)}
                    row={dialog.row as FgRow | null}
                />
            )}
            {dialog?.kind === 'bulk' && (
                <BulkFormDialog
                    open
                    onOpenChange={(open) => !open && setDialog(null)}
                    row={dialog.row as BulkRow | null}
                />
            )}
            {dialog?.kind === 'pm' && (
                <PmFormDialog
                    open
                    onOpenChange={(open) => !open && setDialog(null)}
                    row={dialog.row as PmRow | null}
                    pmTypes={pmTypes}
                />
            )}
        </>
    );
}

MasterDataIndex.layout = {
    breadcrumbs: [{ title: 'Master Data iERP', href: masterDataIndex() }],
};
