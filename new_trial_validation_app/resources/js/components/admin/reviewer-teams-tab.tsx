import { Form } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import AccessRightController from '@/actions/App/Http/Controllers/Admin/AccessRightController';
import { PeopleList } from '@/components/admin/org-structure-tab';
import type { Person } from '@/components/admin/org-structure-tab';
import { TeamBadge } from '@/components/admin/rights-ui';
import InputError from '@/components/input-error';
import { RowActionsMenu } from '@/components/row-actions-menu';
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
import { useTranslation } from '@/hooks/use-translation';

export type ReviewerDepartment = {
    id: number;
    name: string;
    sort_order: number;
    is_active: boolean;
};

function ReviewerDepartmentFormDialog({
    open,
    onOpenChange,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const { t } = useTranslation();

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {t('admin.access_rights.departments.add_title')}
                    </DialogTitle>
                </DialogHeader>
                <Form
                    {...AccessRightController.storeReviewerDepartment.form()}
                    options={{ preserveScroll: true }}
                    onSuccess={() => onOpenChange(false)}
                    resetOnSuccess={['name', 'sort_order']}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="name">
                                    {t('admin.access_rights.departments.name')}
                                </Label>
                                <Input id="name" name="name" required />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="sort_order">
                                    {t('admin.fields.sort')}
                                </Label>
                                <Input
                                    id="sort_order"
                                    name="sort_order"
                                    type="number"
                                    defaultValue={0}
                                />
                                <InputError message={errors.sort_order} />
                            </div>

                            <DialogFooter>
                                <Button type="submit" disabled={processing}>
                                    {t('admin.access_rights.departments.add')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function ReviewerDepartmentEditDialog({
    open,
    onOpenChange,
    editingDepartment,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    editingDepartment: ReviewerDepartment | null;
}) {
    const { t } = useTranslation();

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {t('admin.access_rights.departments.rename_title')}
                    </DialogTitle>
                </DialogHeader>
                {editingDepartment && (
                    <Form
                        {...AccessRightController.updateReviewerDepartment.form(
                            editingDepartment.id,
                        )}
                        options={{ preserveScroll: true }}
                        onSuccess={() => onOpenChange(false)}
                        className="grid gap-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="edit_name">
                                        {t(
                                            'admin.access_rights.departments.name',
                                        )}
                                    </Label>
                                    <Input
                                        id="edit_name"
                                        name="name"
                                        required
                                        defaultValue={editingDepartment.name}
                                    />
                                    <InputError message={errors.name} />
                                    <p className="text-xs text-muted-foreground">
                                        {t(
                                            'admin.access_rights.departments.rename_hint',
                                        )}
                                    </p>
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="edit_sort_order">
                                        {t('admin.fields.sort')}
                                    </Label>
                                    <Input
                                        id="edit_sort_order"
                                        name="sort_order"
                                        type="number"
                                        defaultValue={
                                            editingDepartment.sort_order
                                        }
                                    />
                                    <InputError message={errors.sort_order} />
                                </div>

                                <DialogFooter>
                                    <Button type="submit" disabled={processing}>
                                        {t('admin.actions.save_changes')}
                                    </Button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                )}
            </DialogContent>
        </Dialog>
    );
}

/** Tab "Tim Reviewer": the departments that can review a trial. */
export function ReviewerTeamsTab({
    reviewerDepartments,
    people,
}: {
    reviewerDepartments: ReviewerDepartment[];
    people: Person[];
}) {
    const { t } = useTranslation();
    const [departmentDialogOpen, setDepartmentDialogOpen] = useState(false);
    const [editingDepartment, setEditingDepartment] =
        useState<ReviewerDepartment | null>(null);

    return (
        <>
            <ReviewerDepartmentFormDialog
                open={departmentDialogOpen}
                onOpenChange={setDepartmentDialogOpen}
            />

            <ReviewerDepartmentEditDialog
                open={editingDepartment !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setEditingDepartment(null);
                    }
                }}
                editingDepartment={editingDepartment}
            />

            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-60 flex-1">
                    <h2 className="font-semibold">
                        {t('admin.access_rights.departments.title')}
                    </h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {t('admin.access_rights.departments.description')}
                    </p>
                </div>
                <Button
                    type="button"
                    onClick={() => setDepartmentDialogOpen(true)}
                >
                    <Plus aria-hidden />
                    {t('admin.access_rights.departments.add')}
                </Button>
            </div>

            {reviewerDepartments.length === 0 && (
                <p className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">
                    {t('admin.access_rights.departments.empty')}
                </p>
            )}

            <div className="grid items-start gap-4 md:grid-cols-2 xl:grid-cols-3">
                {reviewerDepartments.map((department) => {
                    const members = people.filter(
                        (p) => p.review_team === department.name.toUpperCase(),
                    );

                    return (
                        <Card
                            key={department.id}
                            className="transition-shadow hover:shadow-md"
                        >
                            <CardHeader className="flex-row items-center justify-between">
                                <div className="flex items-center gap-3">
                                    <TeamBadge team={department.name} />
                                    <span className="text-sm text-muted-foreground">
                                        {t('admin.org.members', {
                                            count: members.length,
                                        })}
                                    </span>
                                </div>
                                <RowActionsMenu
                                    actions={[
                                        {
                                            key: 'edit',
                                            label: t('admin.actions.edit'),
                                            onSelect: () =>
                                                setEditingDepartment(
                                                    department,
                                                ),
                                        },
                                        {
                                            key: 'delete',
                                            label: t('admin.actions.delete'),
                                            destructive: true,
                                            separator: true,
                                            confirm: {
                                                title: t(
                                                    'admin.access_rights.departments.delete_title',
                                                ),
                                                description: t(
                                                    'admin.access_rights.departments.delete_description',
                                                    { name: department.name },
                                                ),
                                                confirmLabel: t(
                                                    'admin.actions.delete',
                                                ),
                                                formProps:
                                                    AccessRightController.destroyReviewerDepartment.form(
                                                        department.id,
                                                    ),
                                            },
                                        },
                                    ]}
                                />
                            </CardHeader>
                            <CardContent>
                                <PeopleList
                                    people={members}
                                    empty={t('admin.org.no_members')}
                                />
                            </CardContent>
                        </Card>
                    );
                })}
            </div>
        </>
    );
}
