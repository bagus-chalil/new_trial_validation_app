import { Form } from '@inertiajs/react';
import { useState } from 'react';
import MasterDataController from '@/actions/App/Http/Controllers/MasterDataController';
import InputError from '@/components/input-error';
import { MultiSelect } from '@/components/multi-select';
import type { MultiSelectOption } from '@/components/multi-select';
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
import { Textarea } from '@/components/ui/textarea';
import { useTranslation } from '@/hooks/use-translation';

export type FgFormRow = {
    id: number;
    fg_code: string;
    name: string;
    brand_customer: string | null;
    product_type: string | null;
    bulks: { code: string; primary: boolean }[];
    pm_codes: string[];
};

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

/**
 * Create / edit one FG in the central master. Used by the Master Data page
 * and, inline, by the Assessment dialog ("FG not there yet?"), which picks
 * the saved FG right away through onSaved without leaving the page.
 */
export function FgFormDialog({
    open,
    onOpenChange,
    row,
    pmOptions,
    onSaved,
    idPrefix = 'fg',
    errorBag,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    row: FgFormRow | null;
    pmOptions: MultiSelectOption[];
    onSaved?: (fg: { fg_code: string; name: string }) => void;
    /** Keeps input ids unique when the dialog sits on top of another form. */
    idPrefix?: string;
    /** Separate error bag so errors never leak into a surrounding form. */
    errorBag?: string;
}) {
    const { t } = useTranslation();
    const [pmCodes, setPmCodes] = useState<string[]>(row?.pm_codes ?? []);
    const [fgCode, setFgCode] = useState(row?.fg_code ?? '');
    const [name, setName] = useState(row?.name ?? '');
    const id = (field: string) => `${idPrefix}_${field}`;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>
                        {row
                            ? t('central_master.form.fg_title_edit')
                            : t('central_master.form.fg_title_create')}
                    </DialogTitle>
                </DialogHeader>
                <Form
                    {...MasterDataController.storeFinishedGood.form()}
                    options={{
                        preserveScroll: true,
                        preserveState: true,
                        ...(errorBag ? { errorBag } : {}),
                    }}
                    onSuccess={() => {
                        // The server stores codes upper-cased and trimmed.
                        onSaved?.({
                            fg_code: fgCode.trim().toUpperCase(),
                            name: name.trim(),
                        });
                        onOpenChange(false);
                    }}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            {row && (
                                <input type="hidden" name="id" value={row.id} />
                            )}
                            <Field
                                id={id('code')}
                                label={t('central_master.columns.fg_code')}
                                error={errors.fg_code}
                            >
                                <Input
                                    id={id('code')}
                                    name="fg_code"
                                    required
                                    readOnly={row !== null}
                                    className={
                                        row ? 'bg-muted font-mono' : 'font-mono'
                                    }
                                    value={fgCode}
                                    onChange={(e) => setFgCode(e.target.value)}
                                />
                            </Field>
                            <Field
                                id={id('name')}
                                label={t('central_master.columns.name')}
                                error={errors.name}
                            >
                                <Input
                                    id={id('name')}
                                    name="name"
                                    required
                                    value={name}
                                    onChange={(e) => setName(e.target.value)}
                                />
                            </Field>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field
                                    id={id('brand_customer')}
                                    label={t(
                                        'central_master.columns.brand_customer',
                                    )}
                                    error={errors.brand_customer}
                                >
                                    <Input
                                        id={id('brand_customer')}
                                        name="brand_customer"
                                        defaultValue={row?.brand_customer ?? ''}
                                    />
                                </Field>
                                <Field
                                    id={id('product_type')}
                                    label={t(
                                        'central_master.columns.product_type',
                                    )}
                                    error={errors.product_type}
                                >
                                    <Input
                                        id={id('product_type')}
                                        name="product_type"
                                        defaultValue={row?.product_type ?? ''}
                                    />
                                </Field>
                            </div>
                            <Field
                                id={id('bulk_codes')}
                                label={t('central_master.form.bulk_codes')}
                                hint={t('central_master.form.bulk_codes_hint')}
                                error={
                                    errors.bulk_codes ??
                                    errors['bulk_codes.0'] ??
                                    errors.primary_bulk_code
                                }
                            >
                                <Textarea
                                    id={id('bulk_codes')}
                                    name="bulk_codes"
                                    rows={2}
                                    className="font-mono"
                                    defaultValue={(row?.bulks ?? [])
                                        .map((b) => b.code)
                                        .join(' ')}
                                />
                            </Field>
                            <Field
                                id={id('pm_codes')}
                                label={t('central_master.form.pm_codes')}
                                error={errors.pm_codes}
                            >
                                <MultiSelect
                                    options={pmOptions}
                                    value={pmCodes}
                                    onChange={setPmCodes}
                                    placeholder={t(
                                        'central_master.form.pm_placeholder',
                                    )}
                                    searchPlaceholder={t(
                                        'central_master.form.pm_search',
                                    )}
                                    emptyMessage={t(
                                        'central_master.form.pm_empty',
                                    )}
                                />
                                {pmCodes.map((code) => (
                                    <input
                                        key={code}
                                        type="hidden"
                                        name="pm_codes[]"
                                        value={code}
                                    />
                                ))}
                                {pmCodes.length === 0 && (
                                    <input
                                        type="hidden"
                                        name="pm_codes"
                                        value=""
                                    />
                                )}
                            </Field>
                            {!row && (
                                <p className="text-xs text-muted-foreground">
                                    {t('central_master.form.unverified_hint')}
                                </p>
                            )}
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
