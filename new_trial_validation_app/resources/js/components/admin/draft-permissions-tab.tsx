import { Form } from '@inertiajs/react';
import { useState } from 'react';
import AccessRightController from '@/actions/App/Http/Controllers/Admin/AccessRightController';
import { ConfirmDialog } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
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
import { useTranslation } from '@/hooks/use-translation';

export type DraftTrial = {
    id: number;
    trial_code: string;
    product_name: string;
    created_by: string | null;
};

export type StaffUser = {
    id: number;
    name: string;
    email: string;
};

export type DraftPermission = {
    id: number;
    granted_at: string;
    trial: {
        id: number;
        trial_code: string;
        product_name: string;
        created_by: string | null;
    } | null;
    user: { id: number; name: string; email: string } | null;
    granted_by: { id: number; name: string; email: string } | null;
};

function GrantPermissionFormDialog({
    open,
    onOpenChange,
    draftTrials,
    staffUsers,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    draftTrials: DraftTrial[];
    staffUsers: StaffUser[];
}) {
    const { t } = useTranslation();

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {t('admin.access_rights.permissions.grant_title')}
                    </DialogTitle>
                </DialogHeader>
                <Form
                    {...AccessRightController.grantPermission.form()}
                    options={{ preserveScroll: true }}
                    onSuccess={() => onOpenChange(false)}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="trial_id">
                                    {t(
                                        'admin.access_rights.permissions.draft_report',
                                    )}
                                </Label>
                                <Select name="trial_id">
                                    <SelectTrigger id="trial_id">
                                        <SelectValue
                                            placeholder={t(
                                                'admin.access_rights.permissions.draft_report_placeholder',
                                            )}
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {draftTrials.map((trial) => (
                                            <SelectItem
                                                key={trial.id}
                                                value={String(trial.id)}
                                            >
                                                {trial.trial_code} —{' '}
                                                {trial.product_name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.trial_id} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="user_id">
                                    {t(
                                        'admin.access_rights.permissions.staff_user',
                                    )}
                                </Label>
                                <Select name="user_id">
                                    <SelectTrigger id="user_id">
                                        <SelectValue
                                            placeholder={t(
                                                'admin.access_rights.permissions.staff_user_placeholder',
                                            )}
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {staffUsers.map((staff) => (
                                            <SelectItem
                                                key={staff.id}
                                                value={String(staff.id)}
                                            >
                                                {staff.name} ({staff.email})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.user_id} />
                            </div>

                            <DialogFooter>
                                <Button type="submit" disabled={processing}>
                                    {t('admin.access_rights.permissions.grant')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

/** Tab "Izin Edit Draft": let a Staff account edit somebody else's draft trial. */
export function DraftPermissionsTab({
    draftTrials,
    staffUsers,
    draftPermissions,
}: {
    draftTrials: DraftTrial[];
    staffUsers: StaffUser[];
    draftPermissions: DraftPermission[];
}) {
    const { t } = useTranslation();
    const [permissionDialogOpen, setPermissionDialogOpen] = useState(false);

    return (
        <>
            <GrantPermissionFormDialog
                open={permissionDialogOpen}
                onOpenChange={setPermissionDialogOpen}
                draftTrials={draftTrials}
                staffUsers={staffUsers}
            />

            <Card>
                <CardHeader className="flex-row items-center justify-between">
                    <CardTitle>
                        {t('admin.access_rights.permissions.title')}
                    </CardTitle>
                    <Button
                        type="button"
                        onClick={() => setPermissionDialogOpen(true)}
                    >
                        {t('admin.access_rights.permissions.grant')}
                    </Button>
                </CardHeader>
                <CardContent>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>
                                    {t(
                                        'admin.access_rights.permissions.draft_report',
                                    )}
                                </TableHead>
                                <TableHead>
                                    {t('admin.access_rights.permissions.owner')}
                                </TableHead>
                                <TableHead>
                                    {t(
                                        'admin.access_rights.permissions.granted_to',
                                    )}
                                </TableHead>
                                <TableHead>
                                    {t(
                                        'admin.access_rights.permissions.granted_by',
                                    )}
                                </TableHead>
                                <TableHead>
                                    {t('admin.fields.action')}
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {draftPermissions.map((permission) => (
                                <TableRow key={permission.id}>
                                    <TableCell>
                                        {permission.trial?.trial_code} —{' '}
                                        {permission.trial?.product_name}
                                    </TableCell>
                                    <TableCell>
                                        {permission.trial?.created_by}
                                    </TableCell>
                                    <TableCell>
                                        {permission.user?.name} (
                                        {permission.user?.email})
                                    </TableCell>
                                    <TableCell>
                                        {permission.granted_by?.name ?? '-'}
                                    </TableCell>
                                    <TableCell>
                                        <ConfirmDialog
                                            trigger={
                                                <Button
                                                    variant="destructive"
                                                    size="sm"
                                                >
                                                    {t(
                                                        'admin.access_rights.permissions.revoke',
                                                    )}
                                                </Button>
                                            }
                                            title={t(
                                                'admin.access_rights.permissions.revoke_title',
                                            )}
                                            description={t(
                                                'admin.access_rights.permissions.revoke_description',
                                                {
                                                    name:
                                                        permission.user?.name ??
                                                        '-',
                                                    trial:
                                                        permission.trial
                                                            ?.trial_code ?? '-',
                                                },
                                            )}
                                            confirmLabel={t(
                                                'admin.access_rights.permissions.revoke',
                                            )}
                                            formProps={AccessRightController.revokePermission.form(
                                                permission.id,
                                            )}
                                        />
                                    </TableCell>
                                </TableRow>
                            ))}
                            {draftPermissions.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={5}
                                        className="p-4 text-center text-muted-foreground"
                                    >
                                        {t(
                                            'admin.access_rights.permissions.empty',
                                        )}
                                    </TableCell>
                                </TableRow>
                            )}
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>
        </>
    );
}
