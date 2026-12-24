import { router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { Combobox } from '@/components/combobox';
import InputError from '@/components/input-error';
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
import { NewCustomerDialog } from '@/components/validation/new-customer-dialog';
import { useTranslation } from '@/hooks/use-translation';

export interface CustomerOption {
    id: number;
    code: string;
    name: string;
    brands: string[];
}

interface Props {
    customers: CustomerOption[];
    /** Initial customer name (free text stored on older rows). */
    defaultCustomer?: string;
    defaultBrand?: string;
    /** Field names posted to the server. */
    customerName?: string;
    /** Initial company code, used to preselect when only a code was stored. */
    defaultCode?: string;
    brandName?: string;
    /** When set, the customer's company code is posted under this name (IM number prefix). */
    codeName?: string;
    errors?: Record<string, string | undefined>;
    required?: boolean;
    onCustomerChange?: (customer: CustomerOption | undefined) => void;
}

/**
 * Customer (the company that orders) and Brand (what it sells) are two separate
 * fields: picking a customer narrows the brand list to that customer's brands.
 */
export function CustomerBrandFields({
    customers,
    defaultCustomer = '',
    defaultBrand = '',
    defaultCode = '',
    customerName = 'customer',
    brandName = 'brand',
    codeName,
    errors = {},
    required = false,
    onCustomerChange,
}: Props) {
    const { t } = useTranslation();
    const { canAddCustomers } = usePage<{
        canAddCustomers: boolean;
    }>().props;
    const [customerDialogOpen, setCustomerDialogOpen] = useState(false);
    const [dialogOpen, setDialogOpen] = useState(false);
    const [newBrand, setNewBrand] = useState('');
    const [saving, setSaving] = useState(false);
    const [brandError, setBrandError] = useState<string>();
    const initial =
        customers.find((c) => c.name === defaultCustomer) ??
        (defaultCustomer === '' && defaultCode !== ''
            ? customers.find((c) => c.code === defaultCode)
            : undefined);
    const [customerId, setCustomerId] = useState(
        initial ? String(initial.id) : '',
    );
    const [brand, setBrand] = useState(defaultBrand);
    const customer = customers.find((c) => String(c.id) === customerId);

    const customerOptions = useMemo(
        () =>
            customers.map((c) => ({
                value: String(c.id),
                label: `${c.code} · ${c.name}`,
            })),
        [customers],
    );
    const brandOptions = (customer?.brands ?? []).map((b) => ({
        value: b,
        label: b,
    }));

    function openBrandDialog(name: string) {
        setNewBrand(name);
        setBrandError(undefined);
        setDialogOpen(true);
    }

    return (
        <>
            <div className="grid min-w-0 content-start gap-2">
                <Label>
                    {t('customer_brand.customer')}
                    {required ? ' *' : ''}
                </Label>
                <Combobox
                    options={customerOptions}
                    value={customerId}
                    onChange={(v) => {
                        setCustomerId(v);
                        onCustomerChange?.(
                            customers.find((c) => String(c.id) === v),
                        );
                        setBrand('');
                    }}
                />
                <input
                    type="hidden"
                    name={customerName}
                    value={customer?.name ?? defaultCustomer}
                />
                {codeName && (
                    <input
                        type="hidden"
                        name={codeName}
                        value={customer?.code ?? defaultCode}
                    />
                )}
                <InputError
                    message={
                        errors[customerName] ??
                        (codeName ? errors[codeName] : undefined)
                    }
                />
                {canAddCustomers && (
                    <button
                        type="button"
                        className="w-fit text-xs font-medium underline"
                        onClick={() => setCustomerDialogOpen(true)}
                    >
                        {t('customer_brand.add_customer')}
                    </button>
                )}
            </div>
            <div className="grid min-w-0 content-start gap-2">
                <Label>{t('customer_brand.brand')}</Label>
                <Combobox
                    options={brandOptions}
                    value={brand}
                    onChange={setBrand}
                    disabled={customer === undefined}
                />
                <input type="hidden" name={brandName} value={brand} />
                {customer !== undefined && customer.brands.length === 0 ? (
                    <p className="text-xs text-amber-600 dark:text-amber-400">
                        {t('customer_brand.no_brand', {
                            customer: customer.name,
                        })}{' '}
                        {!canAddCustomers && t('customer_brand.ask_pie')}
                    </p>
                ) : (
                    <p className="text-xs text-muted-foreground">
                        {t('customer_brand.brand_hint')}
                    </p>
                )}
                {customer !== undefined && canAddCustomers && (
                    <button
                        type="button"
                        className="w-fit text-xs font-medium underline"
                        onClick={() => openBrandDialog('')}
                    >
                        {t('customer_brand.add_brand')}
                    </button>
                )}
                <InputError message={errors[brandName]} />
            </div>
            {customerDialogOpen && (
                <NewCustomerDialog
                    customers={customers}
                    onClose={() => setCustomerDialogOpen(false)}
                    onPick={(picked, pickedBrand, missingBrand) => {
                        setCustomerId(String(picked.id));
                        setBrand(pickedBrand);
                        onCustomerChange?.(picked);
                        setCustomerDialogOpen(false);

                        if (missingBrand) {
                            openBrandDialog(missingBrand);
                        }
                    }}
                />
            )}
            {customer !== undefined && (
                <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
                    <DialogContent className="sm:max-w-md">
                        <DialogHeader>
                            <DialogTitle>
                                {t('customer_brand.add_brand_title', {
                                    customer: customer.name,
                                })}
                            </DialogTitle>
                        </DialogHeader>
                        <div className="grid gap-2">
                            <Label>{t('customer_brand.brand_name')}</Label>
                            <Input
                                autoFocus
                                value={newBrand}
                                onChange={(e) => setNewBrand(e.target.value)}
                            />
                            <InputError message={brandError} />
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setDialogOpen(false)}
                            >
                                {t('customer_brand.cancel')}
                            </Button>
                            <Button
                                type="button"
                                disabled={saving || newBrand.trim() === ''}
                                onClick={() => {
                                    const name = newBrand.trim();
                                    router.post(
                                        `/master-data/customers/${customer.id}/brands`,
                                        { name },
                                        {
                                            preserveState: true,
                                            preserveScroll: true,
                                            only: ['customers'],
                                            onStart: () => setSaving(true),
                                            onFinish: () => setSaving(false),
                                            onError: (e) =>
                                                setBrandError(e.name),
                                            onSuccess: () => {
                                                setBrand(name);
                                                setDialogOpen(false);
                                            },
                                        },
                                    );
                                }}
                            >
                                {t('customer_brand.save')}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            )}
        </>
    );
}
