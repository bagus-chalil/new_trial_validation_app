import { useMemo, useState } from 'react';
import { Combobox } from '@/components/combobox';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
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
                <p className="text-xs text-muted-foreground">
                    {t('customer_brand.brand_hint')}
                </p>
                <InputError message={errors[brandName]} />
            </div>
        </>
    );
}
