import { router } from '@inertiajs/react';
import { CheckCircle2, Info, Search } from 'lucide-react';
import { useMemo, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { CustomerOption } from '@/components/validation/customer-brand-fields';
import { useTranslation } from '@/hooks/use-translation';
import { matchCustomers, normalizeCustomerCode } from '@/lib/customer-match';

interface Props {
    customers: CustomerOption[];
    onClose: () => void;
    /** A registered customer was chosen instead, or the new one was saved. */
    onPick: (
        customer: CustomerOption,
        brand: string,
        /** Typed here, but the chosen customer does not have it yet. */
        missingBrand?: string,
    ) => void;
}

/**
 * Add a customer from inside another form. It checks while typing: a customer that is already registered is
 * offered for one-click use instead of ending in an "already used" error after saving.
 */
export function NewCustomerDialog({ customers, onClose, onPick }: Props) {
    const { t } = useTranslation();
    const [code, setCode] = useState('');
    const [name, setName] = useState('');
    const [brands, setBrands] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);

    const finalCode = normalizeCustomerCode(code);
    const badCode = finalCode !== '' && !/^[A-Z0-9-]+$/.test(finalCode);
    const { same, similar } = useMemo(
        () => matchCustomers(name, customers),
        [name, customers],
    );
    const sharedBy = customers.filter((c) => c.code === finalCode).slice(0, 3);
    const typedBrand = brands.split(',')[0].trim();
    const ready =
        finalCode !== '' &&
        !badCode &&
        name.trim() !== '' &&
        same === undefined;

    /** The typed brand in the customer's own spelling, or '' when that customer does not have it. */
    function brandOf(customer: CustomerOption): string {
        return (
            customer.brands.find(
                (b) => b.toLowerCase() === typedBrand.toLowerCase(),
            ) ?? ''
        );
    }

    function pick(customer: CustomerOption) {
        const known = brandOf(customer);
        onPick(customer, known, known === '' ? typedBrand : '');
    }

    function save() {
        const finalName = name.trim().replace(/\s+/g, ' ');
        router.post(
            '/master-data/customers',
            { code: finalCode, name: finalName, brands },
            {
                preserveState: true,
                preserveScroll: true,
                only: ['customers'],
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onError: setErrors,
                onSuccess: (page) => {
                    const added = (
                        page.props as unknown as { customers: CustomerOption[] }
                    ).customers.find((c) => c.name === finalName);

                    if (added) {
                        onPick(added, added.brands[0] ?? '');
                    } else {
                        onClose();
                    }
                },
            },
        );
    }

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{t('customer_brand.page.add')}</DialogTitle>
                    <DialogDescription>
                        {t('customer_brand.guide.title')}
                    </DialogDescription>
                </DialogHeader>

                <div className="grid gap-5">
                    <div className="grid gap-2">
                        <Label htmlFor="new_customer_name">
                            {t('customer_brand.fields.name')} *
                        </Label>
                        <Input
                            id="new_customer_name"
                            autoFocus
                            maxLength={200}
                            value={name}
                            aria-invalid={!!errors.name}
                            onChange={(e) => {
                                setName(e.target.value);
                                setErrors((x) => ({ ...x, name: '' }));
                            }}
                        />
                        <p className="text-xs text-muted-foreground">
                            {t('customer_brand.guide.name_hint')}
                        </p>
                        {same === undefined && (
                            <InputError message={errors.name} />
                        )}

                        {same && (
                            <div
                                role="status"
                                className="grid gap-3 rounded-lg border border-emerald-300 bg-emerald-50 p-4 text-sm text-emerald-950 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-100"
                            >
                                <div className="flex gap-2">
                                    <CheckCircle2 className="mt-0.5 size-5 shrink-0 text-emerald-600 dark:text-emerald-400" />
                                    <div className="grid min-w-0 gap-1">
                                        <p className="font-semibold">
                                            {t(
                                                'customer_brand.guide.found_title',
                                            )}
                                        </p>
                                        <p className="font-medium break-words">
                                            {same.code} · {same.name}
                                        </p>
                                        <p>
                                            {same.brands.length > 0
                                                ? t(
                                                      'customer_brand.guide.found_brands',
                                                      {
                                                          brands: same.brands.join(
                                                              ', ',
                                                          ),
                                                      },
                                                  )
                                                : t(
                                                      'customer_brand.guide.found_no_brands',
                                                  )}
                                        </p>
                                        <p>
                                            {t(
                                                'customer_brand.guide.found_text',
                                            )}
                                        </p>
                                    </div>
                                </div>
                                {typedBrand !== '' && brandOf(same) === '' && (
                                    <p className="flex gap-2 rounded-md bg-amber-100 p-2 text-amber-950 dark:bg-amber-950/60 dark:text-amber-100">
                                        <Info className="mt-0.5 size-4 shrink-0" />
                                        {t(
                                            'customer_brand.guide.brand_missing',
                                            { brand: typedBrand },
                                        )}
                                    </p>
                                )}
                                <Button
                                    type="button"
                                    onClick={() => pick(same)}
                                >
                                    {t('customer_brand.guide.use_existing')}
                                </Button>
                            </div>
                        )}

                        {similar.length > 0 && (
                            <div className="grid gap-2 rounded-lg border bg-muted/50 p-3 text-sm">
                                <p className="flex items-center gap-2 font-medium">
                                    <Search className="size-4 shrink-0" />
                                    {t('customer_brand.guide.similar_title')}
                                </p>
                                {similar.map((c) => (
                                    <div
                                        key={c.id}
                                        className="flex items-center justify-between gap-3"
                                    >
                                        <span className="min-w-0 break-words">
                                            {c.code} · {c.name}
                                        </span>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() => pick(c)}
                                        >
                                            {t('customer_brand.guide.use_this')}
                                        </Button>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>

                    {same === undefined && (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="new_customer_code">
                                    {t('customer_brand.fields.code')} *
                                </Label>
                                <Input
                                    id="new_customer_code"
                                    maxLength={20}
                                    value={code}
                                    aria-invalid={badCode || !!errors.code}
                                    onChange={(e) => {
                                        setCode(e.target.value.toUpperCase());
                                        setErrors((x) => ({ ...x, code: '' }));
                                    }}
                                    onBlur={() => setCode(finalCode)}
                                />
                                {badCode ? (
                                    <InputError
                                        message={t(
                                            'customer_brand.guide.code_format',
                                        )}
                                    />
                                ) : (
                                    <>
                                        <p className="text-xs text-muted-foreground">
                                            {finalCode !== '' &&
                                            finalCode !== code
                                                ? t(
                                                      'customer_brand.guide.code_fixed',
                                                      { code: finalCode },
                                                  )
                                                : t(
                                                      'customer_brand.guide.code_hint',
                                                  )}
                                        </p>
                                        {sharedBy.length > 0 && (
                                            <p className="flex gap-2 text-xs text-amber-700 dark:text-amber-400">
                                                <Info className="size-4 shrink-0" />
                                                {t(
                                                    'customer_brand.guide.code_shared',
                                                    {
                                                        names: sharedBy
                                                            .map((c) => c.name)
                                                            .join(', '),
                                                    },
                                                )}
                                            </p>
                                        )}
                                        <InputError message={errors.code} />
                                    </>
                                )}
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="new_customer_brands">
                                    {t('customer_brand.brand_optional')}
                                </Label>
                                <Input
                                    id="new_customer_brands"
                                    value={brands}
                                    onChange={(e) => setBrands(e.target.value)}
                                />
                                <p className="text-xs text-muted-foreground">
                                    {t('customer_brand.brand_comma_hint')}
                                </p>
                                <InputError message={errors.brands} />
                            </div>
                        </>
                    )}
                </div>

                <DialogFooter className="items-center gap-2">
                    {ready && !saving && (
                        <p className="mr-auto flex items-center gap-1.5 text-xs text-emerald-700 dark:text-emerald-400">
                            <CheckCircle2 className="size-4" />
                            {t('customer_brand.guide.ready')}
                        </p>
                    )}
                    <Button type="button" variant="outline" onClick={onClose}>
                        {t('customer_brand.cancel')}
                    </Button>
                    {same === undefined && (
                        <Button
                            type="button"
                            disabled={!ready || saving}
                            onClick={save}
                        >
                            {t('customer_brand.save')}
                        </Button>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
