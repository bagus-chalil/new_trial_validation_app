import { Form, Head, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import CustomerBrandController from '@/actions/App/Http/Controllers/CustomerBrandController';
import { Combobox } from '@/components/combobox';
import { ConfirmDialog } from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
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
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { useTranslation } from '@/hooks/use-translation';
import { index as customersIndex } from '@/routes/master-data/customers';

type Row = {
    id: number;
    code: string;
    name: string;
    customer_code: string | null;
    category: string | null;
    is_active: boolean;
    brands: string[];
};

type PageProps = {
    customers: {
        data: Row[];
        current_page: number;
        last_page: number;
        total: number;
    };
    filters: { q: string; status: string };
    counts: { customers: number; brands: number };
    categories: string[];
    can: { manage: boolean; add: boolean };
};

function CustomerDialog({
    row,
    categories,
    onClose,
}: {
    row: Row | null;
    categories: string[];
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const [category, setCategory] = useState(row?.category ?? '');

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>
                        {row
                            ? t('customer_brand.page.edit')
                            : t('customer_brand.page.add')}
                    </DialogTitle>
                </DialogHeader>

                <Form
                    {...CustomerBrandController.store.form()}
                    options={{ preserveScroll: true }}
                    onSuccess={onClose}
                    className="space-y-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <input
                                type="hidden"
                                name="id"
                                value={row?.id ?? ''}
                            />
                            <div className="grid gap-4 sm:grid-cols-3">
                                <div className="grid gap-2">
                                    <Label htmlFor="code">
                                        {t('customer_brand.fields.code')}
                                    </Label>
                                    <Input
                                        id="code"
                                        name="code"
                                        maxLength={20}
                                        defaultValue={row?.code ?? ''}
                                    />
                                    <p className="text-xs text-muted-foreground">
                                        {t('customer_brand.guide.code_hint')}
                                    </p>
                                    <InputError message={errors.code} />
                                </div>
                                <div className="grid gap-2 sm:col-span-2">
                                    <Label htmlFor="name">
                                        {t('customer_brand.fields.name')}
                                    </Label>
                                    <Input
                                        id="name"
                                        name="name"
                                        maxLength={200}
                                        defaultValue={row?.name ?? ''}
                                    />
                                    <InputError message={errors.name} />
                                </div>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="customer_code">
                                        {t(
                                            'customer_brand.fields.customer_code',
                                        )}
                                    </Label>
                                    <Input
                                        id="customer_code"
                                        name="customer_code"
                                        maxLength={20}
                                        defaultValue={row?.customer_code ?? ''}
                                    />
                                    <InputError
                                        message={errors.customer_code}
                                    />
                                </div>
                                <div className="grid min-w-0 gap-2">
                                    <Label>
                                        {t('customer_brand.fields.category')}
                                    </Label>
                                    <Combobox
                                        options={categories.map((c) => ({
                                            value: c,
                                            label: c,
                                        }))}
                                        value={category}
                                        onChange={setCategory}
                                    />
                                    <input
                                        type="hidden"
                                        name="category"
                                        value={category}
                                    />
                                </div>
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="brands">
                                    {t('customer_brand.fields.brands')}
                                </Label>
                                <Textarea
                                    id="brands"
                                    name="brands"
                                    rows={5}
                                    defaultValue={(row?.brands ?? []).join(
                                        '\n',
                                    )}
                                />
                                <p className="text-xs text-muted-foreground">
                                    {t('customer_brand.fields.brands_hint')}
                                </p>
                                <InputError message={errors.brands} />
                            </div>
                            <DialogFooter>
                                <Button type="submit" disabled={processing}>
                                    {t('numbers.common.save')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

export default function CustomersIndex({
    customers,
    filters,
    counts,
    categories,
    can,
}: PageProps) {
    const { t } = useTranslation();
    const [q, setQ] = useState(filters.q);
    const [status, setStatus] = useState(filters.status);
    const [dialog, setDialog] = useState<{ row: Row | null } | null>(null);

    function apply(event: FormEvent) {
        event.preventDefault();
        router.get(
            customersIndex().url,
            { q, status },
            { preserveState: true, replace: true },
        );
    }

    return (
        <>
            <Head title={t('customer_brand.page.title')} />

            <div className="space-y-6 p-4">
                <Heading
                    title={t('customer_brand.page.title')}
                    description={t('customer_brand.page.description')}
                />

                {!can.manage && (
                    <Alert>
                        <AlertDescription>
                            {t(
                                can.add
                                    ? 'customer_brand.page.add_only_note'
                                    : 'central_master.readonly_note',
                            )}
                        </AlertDescription>
                    </Alert>
                )}

                <Card>
                    <CardHeader>
                        <div className="flex flex-wrap items-end justify-between gap-3">
                            <form
                                onSubmit={apply}
                                className="flex flex-wrap items-end gap-3"
                            >
                                <Input
                                    value={q}
                                    onChange={(e) => setQ(e.target.value)}
                                    placeholder={t(
                                        'customer_brand.page.search',
                                    )}
                                    className="w-72"
                                />
                                <select
                                    value={status}
                                    onChange={(e) => setStatus(e.target.value)}
                                    className="h-9 rounded-md border bg-background px-2 text-sm"
                                >
                                    <option value="">
                                        {t('customer_brand.page.all')}
                                    </option>
                                    <option value="active">
                                        {t('customer_brand.fields.active')}
                                    </option>
                                    <option value="inactive">
                                        {t('customer_brand.fields.inactive')}
                                    </option>
                                </select>
                                <Button type="submit" variant="outline">
                                    {t('common.actions.search')}
                                </Button>
                            </form>
                            <div className="flex items-center gap-3">
                                <span className="text-sm text-muted-foreground">
                                    {t('customer_brand.page.summary')
                                        .replace(
                                            '{c}',
                                            counts.customers.toLocaleString(),
                                        )
                                        .replace(
                                            '{b}',
                                            counts.brands.toLocaleString(),
                                        )}
                                </span>
                                {can.add && (
                                    <Button
                                        onClick={() => setDialog({ row: null })}
                                    >
                                        <Plus className="mr-1 size-4" />
                                        {t('customer_brand.page.add')}
                                    </Button>
                                )}
                            </div>
                        </div>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>
                                        {t('customer_brand.fields.code')}
                                    </TableHead>
                                    <TableHead>
                                        {t('customer_brand.customer')}
                                    </TableHead>
                                    <TableHead>
                                        {t(
                                            'customer_brand.fields.customer_code',
                                        )}
                                    </TableHead>
                                    <TableHead>
                                        {t('customer_brand.fields.category')}
                                    </TableHead>
                                    <TableHead>
                                        {t('customer_brand.fields.brands')}
                                    </TableHead>
                                    <TableHead />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {customers.data.map((c) => (
                                    <TableRow
                                        key={c.id}
                                        className={
                                            c.is_active ? '' : 'opacity-60'
                                        }
                                    >
                                        <TableCell className="font-mono">
                                            {c.code}
                                        </TableCell>
                                        <TableCell className="font-medium">
                                            {c.name}
                                            {!c.is_active && (
                                                <Badge
                                                    variant="outline"
                                                    className="ml-2"
                                                >
                                                    {t(
                                                        'customer_brand.fields.inactive',
                                                    )}
                                                </Badge>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            {c.customer_code ?? '-'}
                                        </TableCell>
                                        <TableCell>
                                            {c.category ?? '-'}
                                        </TableCell>
                                        <TableCell className="max-w-80 whitespace-normal">
                                            {c.brands.length === 0
                                                ? '-'
                                                : c.brands.map((b) => (
                                                      <Badge
                                                          key={b}
                                                          variant="secondary"
                                                          className="mr-1 mb-1"
                                                      >
                                                          {b}
                                                      </Badge>
                                                  ))}
                                        </TableCell>
                                        <TableCell className="space-x-2 text-right whitespace-nowrap">
                                            {can.manage && (
                                                <>
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() =>
                                                            setDialog({
                                                                row: c,
                                                            })
                                                        }
                                                    >
                                                        {t(
                                                            'customer_brand.page.edit',
                                                        )}
                                                    </Button>
                                                    <ConfirmDialog
                                                        trigger={
                                                            <Button
                                                                variant="outline"
                                                                size="sm"
                                                            >
                                                                {t(
                                                                    `customer_brand.page.${c.is_active ? 'deactivate' : 'activate'}`,
                                                                )}
                                                            </Button>
                                                        }
                                                        title={t(
                                                            `customer_brand.page.${c.is_active ? 'deactivate' : 'activate'}`,
                                                        )}
                                                        description={c.name}
                                                        confirmLabel={t(
                                                            `customer_brand.page.${c.is_active ? 'deactivate' : 'activate'}`,
                                                        )}
                                                        confirmVariant="default"
                                                        formProps={CustomerBrandController.toggleActive.form(
                                                            c.id,
                                                        )}
                                                    />
                                                </>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                                {customers.data.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={6}
                                            className="p-4 text-center text-muted-foreground"
                                        >
                                            {t('customer_brand.page.empty')}
                                        </TableCell>
                                    </TableRow>
                                )}
                            </TableBody>
                        </Table>

                        <PaginationFooter
                            url={customersIndex().url}
                            query={{
                                q: filters.q || undefined,
                                status: filters.status || undefined,
                            }}
                            currentPage={customers.current_page}
                            lastPage={customers.last_page}
                            total={customers.total}
                            itemLabel={t('customer_brand.customer')}
                        />
                    </CardContent>
                </Card>
            </div>

            {dialog && (
                <CustomerDialog
                    key={dialog.row?.id ?? 'new'}
                    row={dialog.row}
                    categories={categories}
                    onClose={() => setDialog(null)}
                />
            )}
        </>
    );
}

CustomersIndex.layout = {
    breadcrumbs: [{ title: 'Customer & Brand', href: customersIndex() }],
};
