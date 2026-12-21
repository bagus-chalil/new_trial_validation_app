import { Form, Head, router } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import ProjectVendorController from '@/actions/App/Http/Controllers/ProjectVendorController';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { FilterBar } from '@/components/filter-bar';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { SectionTabs } from '@/components/projects/section-tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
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
import { index as vendorsIndex } from '@/routes/projects/vendors';

type Vendor = {
    id: number;
    name: string;
    contact: string;
    phone: string;
    email: string;
    address: string;
    po_count: number;
};

function VendorDialog({
    open,
    onOpenChange,
    vendor,
}: {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly vendor: Vendor | null;
}) {
    const { t } = useTranslation();
    const formProps = vendor
        ? ProjectVendorController.update.form(vendor.id)
        : ProjectVendorController.store.form();

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>
                        {vendor
                            ? t('projects.vendors.edit')
                            : t('projects.vendors.add')}
                    </DialogTitle>
                    <DialogDescription className="sr-only">
                        {t('projects.vendors.description')}
                    </DialogDescription>
                </DialogHeader>
                <Form
                    key={vendor?.id ?? 'new'}
                    {...formProps}
                    options={{ preserveScroll: true }}
                    onSuccess={() => onOpenChange(false)}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-1.5">
                                <Label htmlFor="vendor-name">
                                    {t('projects.vendors.name')}
                                </Label>
                                <Input
                                    id="vendor-name"
                                    name="name"
                                    required
                                    maxLength={255}
                                    defaultValue={vendor?.name ?? ''}
                                />
                                <InputError message={errors.name} />
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-1.5">
                                    <Label htmlFor="vendor-contact">
                                        {t('projects.vendors.contact')}
                                    </Label>
                                    <Input
                                        id="vendor-contact"
                                        name="contact"
                                        maxLength={150}
                                        defaultValue={vendor?.contact ?? ''}
                                    />
                                    <InputError message={errors.contact} />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="vendor-phone">
                                        {t('projects.vendors.phone')}
                                    </Label>
                                    <Input
                                        id="vendor-phone"
                                        name="phone"
                                        maxLength={80}
                                        defaultValue={vendor?.phone ?? ''}
                                    />
                                    <InputError message={errors.phone} />
                                </div>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="vendor-email">
                                    {t('projects.vendors.email')}
                                </Label>
                                <Input
                                    id="vendor-email"
                                    name="email"
                                    maxLength={190}
                                    defaultValue={vendor?.email ?? ''}
                                />
                                <InputError message={errors.email} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="vendor-address">
                                    {t('projects.vendors.address')}
                                </Label>
                                <Textarea
                                    id="vendor-address"
                                    name="address"
                                    rows={3}
                                    maxLength={2000}
                                    defaultValue={vendor?.address ?? ''}
                                />
                                <InputError message={errors.address} />
                            </div>
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => onOpenChange(false)}
                                >
                                    {t('projects.vendors.cancel')}
                                </Button>
                                <Button type="submit" disabled={processing}>
                                    {t('projects.vendors.save')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

export default function ProjectVendors({
    vendors,
    filters,
}: {
    readonly vendors: Vendor[];
    readonly filters: { q: string };
}) {
    const { t } = useTranslation();
    const [q, setQ] = useState(filters.q);
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState<Vendor | null>(null);

    function submit(e: FormEvent) {
        e.preventDefault();
        router.get(vendorsIndex().url, q ? { q } : {}, {
            preserveState: true,
            replace: true,
        });
    }

    function openDialog(vendor: Vendor | null) {
        setEditing(vendor);
        setOpen(true);
    }

    return (
        <>
            <Head title={t('projects.vendors.title')} />

            <div className="space-y-6 p-4">
                <SectionTabs section="finance" active="vendors" />
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        className="space-y-0.5"
                        title={t('projects.vendors.title')}
                        description={t('projects.vendors.description')}
                    />
                    <Button size="sm" onClick={() => openDialog(null)}>
                        <Plus />
                        {t('projects.vendors.add')}
                    </Button>
                </div>

                <FilterBar
                    searchValue={q}
                    onSearchChange={setQ}
                    searchPlaceholder={t('projects.vendors.search')}
                    onSubmit={submit}
                    onReset={() => {
                        setQ('');
                        router.get(vendorsIndex().url);
                    }}
                    hasActiveFilters={filters.q !== ''}
                />

                <Card>
                    <CardContent>
                        {vendors.length === 0 ? (
                            <p className="py-8 text-center text-sm text-muted-foreground">
                                {t('projects.vendors.empty')}
                            </p>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>
                                            {t('projects.vendors.name')}
                                        </TableHead>
                                        <TableHead>
                                            {t('projects.vendors.contact')}
                                        </TableHead>
                                        <TableHead>
                                            {t('projects.vendors.address')}
                                        </TableHead>
                                        <TableHead className="text-right">
                                            {t('projects.vendors.po_count')}
                                        </TableHead>
                                        <TableHead />
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {vendors.map((v) => (
                                        <TableRow key={v.id}>
                                            <TableCell className="font-medium">
                                                {v.name}
                                            </TableCell>
                                            <TableCell className="text-sm">
                                                <div>{v.contact || '-'}</div>
                                                <div className="text-xs text-muted-foreground">
                                                    {[v.phone, v.email]
                                                        .filter(Boolean)
                                                        .join(' · ')}
                                                </div>
                                            </TableCell>
                                            <TableCell className="max-w-sm text-xs whitespace-pre-line text-muted-foreground">
                                                {v.address || '-'}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <Badge variant="secondary">
                                                    {v.po_count}
                                                </Badge>
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex justify-end gap-1">
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() =>
                                                            openDialog(v)
                                                        }
                                                    >
                                                        <Pencil />
                                                        {t(
                                                            'projects.vendors.edit',
                                                        )}
                                                    </Button>
                                                    <ConfirmDialog
                                                        trigger={
                                                            <Button
                                                                variant="destructive"
                                                                size="sm"
                                                                aria-label={t(
                                                                    'projects.vendors.delete',
                                                                )}
                                                            >
                                                                <Trash2 />
                                                            </Button>
                                                        }
                                                        title={t(
                                                            'projects.vendors.delete_title',
                                                        )}
                                                        description={t(
                                                            'projects.vendors.delete_description',
                                                            { name: v.name },
                                                        )}
                                                        confirmLabel={t(
                                                            'projects.vendors.delete',
                                                        )}
                                                        formProps={ProjectVendorController.destroy.form(
                                                            v.id,
                                                        )}
                                                    />
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </CardContent>
                </Card>
            </div>

            <VendorDialog open={open} onOpenChange={setOpen} vendor={editing} />
        </>
    );
}
