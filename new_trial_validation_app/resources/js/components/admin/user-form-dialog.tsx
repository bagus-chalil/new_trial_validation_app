import { Form } from '@inertiajs/react';
import { UserRound } from 'lucide-react';
import { useState } from 'react';
import UserController from '@/actions/App/Http/Controllers/Admin/UserController';
import {
    PersonAvatar,
    RightsSummary,
    ROLE_ICONS,
    TeamDot,
} from '@/components/admin/rights-ui';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import type { User } from '@/types';

export type OrgUnitRow = {
    id: number;
    parent_id: number | null;
    level: 'division' | 'team' | 'part';
    name: string;
    label: string;
    work_team: string | null;
    effective_team: string | null;
    sort_order: number;
};

export type UserRow = User & {
    org_label: string;
    work_teams: string[];
    review_team: string | null;
    review_choice: string;
    suggested_unit_id: number | null;
    suggested_label: string;
};

export type ReviewTeam = { id: number; name: string };

export type UserFormOptions = {
    roleCategories: string[];
    orgUnits: OrgUnitRow[];
    reviewTeams: ReviewTeam[];
};

/**
 * One form for the whole account: who it is, how much it may do (role), whose
 * work it does (organisation) and whose trial review it fills in. The rights
 * part is left out when the viewer may not change it, so nothing is sent.
 */
export function UserFormDialog({
    open,
    onOpenChange,
    editingUser,
    initialUnitId = null,
    lockedReason,
    roleCategories,
    orgUnits,
    reviewTeams,
}: UserFormOptions & {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    editingUser: UserRow | null;
    /** Start with this unit chosen, e.g. the suggestion from the HR data. */
    initialUnitId?: number | null;
    /** Why role and team are read-only here; null when they can be changed. */
    lockedReason: string | null;
}) {
    const { t } = useTranslation();
    const [role, setRole] = useState(editingUser?.role ?? 'Staff');
    const [name, setName] = useState(editingUser?.name ?? '');
    const [unitId, setUnitId] = useState(
        String(initialUnitId ?? editingUser?.org_unit_id ?? ''),
    );
    const [review, setReview] = useState(editingUser?.review_choice ?? 'auto');

    const unit = orgUnits.find((u) => String(u.id) === unitId);
    // Not placed yet: the old department text still decides.
    const team = unit
        ? unit.effective_team
        : unitId === '' && editingUser?.org_unit_id == null
          ? (editingUser?.work_teams[0] ?? null)
          : null;
    const autoTeam =
        team !== null &&
        role !== 'Viewer' &&
        reviewTeams.some((r) => r.name.trim().toUpperCase() === team)
            ? team
            : null;
    const reviewTeam =
        review === 'auto'
            ? autoTeam
            : (reviewTeams.find((r) => String(r.id) === review)?.name ?? null);
    // The review team also carries that team's work, as on the server.
    const teams = [
        ...new Set([team, reviewTeam].filter((x): x is string => x !== null)),
    ];
    const roles =
        editingUser && !roleCategories.includes(editingUser.role)
            ? [editingUser.role, ...roleCategories]
            : roleCategories;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                className={cn(
                    'max-h-[92vh] overflow-y-auto',
                    lockedReason === null && 'sm:max-w-4xl',
                )}
            >
                <DialogHeader>
                    <DialogTitle>
                        {editingUser
                            ? t('admin.users.edit')
                            : t('admin.users.add')}
                    </DialogTitle>
                </DialogHeader>
                <Form
                    {...UserController.store.form()}
                    options={{ preserveScroll: true }}
                    onSuccess={() => onOpenChange(false)}
                    className={cn(
                        'grid gap-6',
                        lockedReason === null && 'md:grid-cols-[1fr_18rem]',
                    )}
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid min-w-0 content-start gap-4">
                                {editingUser && (
                                    <input
                                        type="hidden"
                                        name="id"
                                        value={editingUser.id}
                                    />
                                )}
                                <div className="grid gap-2">
                                    <Label htmlFor="name">
                                        {t('admin.fields.name')}
                                    </Label>
                                    <Input
                                        id="name"
                                        name="name"
                                        required
                                        value={name}
                                        onChange={(e) =>
                                            setName(e.target.value)
                                        }
                                    />
                                    <InputError message={errors.name} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="email">
                                        {t('admin.fields.email')}
                                    </Label>
                                    <Input
                                        id="email"
                                        name="email"
                                        type="email"
                                        required
                                        readOnly={!!editingUser}
                                        className={
                                            editingUser
                                                ? 'bg-muted text-muted-foreground'
                                                : undefined
                                        }
                                        defaultValue={editingUser?.email ?? ''}
                                    />
                                    {editingUser && (
                                        <p className="text-xs text-muted-foreground">
                                            {t('admin.users.email_locked')}
                                        </p>
                                    )}
                                    <InputError message={errors.email} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="password">
                                        {editingUser
                                            ? t('admin.users.new_password')
                                            : t('admin.users.password')}
                                    </Label>
                                    <Input
                                        id="password"
                                        name="password"
                                        type="password"
                                        required={!editingUser}
                                        autoComplete="new-password"
                                        placeholder={
                                            editingUser
                                                ? t(
                                                      'admin.users.password_reenter',
                                                  )
                                                : undefined
                                        }
                                    />
                                    <InputError message={errors.password} />
                                </div>

                                {lockedReason !== null && editingUser ? (
                                    <div className="grid gap-1 rounded-md border bg-muted/40 p-3 text-sm">
                                        <p>
                                            <span className="font-medium">
                                                {editingUser.role}
                                            </span>
                                            {' · '}
                                            {editingUser.org_label ||
                                                editingUser.department ||
                                                t('admin.users.org_none')}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {lockedReason}
                                        </p>
                                        <InputError message={errors.role} />
                                    </div>
                                ) : (
                                    <>
                                        <div className="grid gap-2">
                                            <Label id="role-label">
                                                {t('admin.fields.role')}
                                            </Label>
                                            <div
                                                role="radiogroup"
                                                aria-labelledby="role-label"
                                                className="grid grid-cols-2 gap-2 sm:grid-cols-3"
                                            >
                                                {roles.map((option) => {
                                                    const Icon =
                                                        ROLE_ICONS[option] ??
                                                        UserRound;

                                                    return (
                                                        <label
                                                            key={option}
                                                            className="flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-sm font-medium transition hover:bg-muted has-checked:border-brand has-checked:bg-brand/5 has-checked:ring-1 has-checked:ring-brand has-focus-visible:ring-2 has-focus-visible:ring-ring"
                                                        >
                                                            <input
                                                                type="radio"
                                                                name="role"
                                                                value={option}
                                                                checked={
                                                                    option ===
                                                                    role
                                                                }
                                                                onChange={() =>
                                                                    setRole(
                                                                        option,
                                                                    )
                                                                }
                                                                className="sr-only"
                                                            />
                                                            <Icon
                                                                aria-hidden
                                                                className={cn(
                                                                    'size-4 shrink-0',
                                                                    option ===
                                                                        role
                                                                        ? 'text-brand'
                                                                        : 'text-muted-foreground',
                                                                )}
                                                            />
                                                            {option}
                                                        </label>
                                                    );
                                                })}
                                            </div>
                                            <InputError message={errors.role} />
                                        </div>

                                        <div className="grid gap-2">
                                            <Label>
                                                {t('admin.users.org')}
                                            </Label>
                                            <Combobox
                                                options={[
                                                    {
                                                        value: '',
                                                        label: t(
                                                            'admin.users.org_none',
                                                        ),
                                                    },
                                                    ...orgUnits.map((u) => ({
                                                        value: String(u.id),
                                                        label: u.label,
                                                    })),
                                                ]}
                                                value={unitId}
                                                onChange={setUnitId}
                                                searchPlaceholder={t(
                                                    'admin.users.org_search',
                                                )}
                                                aria-invalid={
                                                    !!errors.org_unit_id
                                                }
                                            />
                                            <input
                                                type="hidden"
                                                name="org_unit_id"
                                                value={unitId}
                                            />
                                            {unitId === '' &&
                                                editingUser?.suggested_unit_id && (
                                                    <div className="flex flex-wrap items-center gap-2 rounded-md border border-blue-200 bg-blue-50 p-2 text-xs text-blue-900 dark:border-blue-900 dark:bg-blue-950 dark:text-blue-200">
                                                        <span className="flex-1">
                                                            {t(
                                                                'admin.users.suggestion',
                                                                {
                                                                    unit: editingUser.suggested_label,
                                                                },
                                                            )}
                                                        </span>
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                setUnitId(
                                                                    String(
                                                                        editingUser.suggested_unit_id,
                                                                    ),
                                                                )
                                                            }
                                                        >
                                                            {t(
                                                                'admin.users.use_suggestion',
                                                            )}
                                                        </Button>
                                                    </div>
                                                )}
                                            <p className="text-xs text-muted-foreground">
                                                {t('admin.users.org_hint')}
                                            </p>
                                            <InputError
                                                message={errors.org_unit_id}
                                            />
                                        </div>

                                        <div className="grid gap-2">
                                            <Label htmlFor="review_team">
                                                {t('admin.users.review_team')}
                                            </Label>
                                            <Select
                                                name="review_team"
                                                value={review}
                                                onValueChange={setReview}
                                            >
                                                <SelectTrigger
                                                    id="review_team"
                                                    className="w-full"
                                                >
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="auto">
                                                        {autoTeam
                                                            ? t(
                                                                  'admin.users.review_auto',
                                                                  {
                                                                      team: autoTeam,
                                                                  },
                                                              )
                                                            : t(
                                                                  'admin.users.review_auto_none',
                                                              )}
                                                    </SelectItem>
                                                    <SelectItem value="none">
                                                        {t(
                                                            'admin.users.review_none',
                                                        )}
                                                    </SelectItem>
                                                    {reviewTeams.map((r) => (
                                                        <SelectItem
                                                            key={r.id}
                                                            value={String(r.id)}
                                                        >
                                                            {t(
                                                                'admin.users.review_only',
                                                                {
                                                                    team: r.name,
                                                                },
                                                            )}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                            <p className="text-xs text-muted-foreground">
                                                {t('admin.users.review_hint')}
                                            </p>
                                            <InputError
                                                message={errors.review_team}
                                            />
                                        </div>
                                    </>
                                )}
                            </div>

                            {lockedReason === null && (
                                <aside
                                    aria-live="polite"
                                    className="h-fit space-y-4 rounded-xl border bg-muted/40 p-4 md:sticky md:top-0"
                                >
                                    <div className="flex items-center gap-3">
                                        <PersonAvatar
                                            name={name || '?'}
                                            team={team}
                                            className="size-10"
                                        />
                                        <div className="min-w-0">
                                            <p className="truncate font-medium">
                                                {name ||
                                                    t('admin.users.result')}
                                            </p>
                                            <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                                <TeamDot team={team} />
                                                {role}
                                                {team && ` · ${team}`}
                                            </p>
                                        </div>
                                    </div>
                                    {unit && (
                                        <p className="text-xs text-muted-foreground">
                                            {unit.label}
                                        </p>
                                    )}
                                    <div className="space-y-2.5 border-t pt-3">
                                        <p className="text-sm font-medium">
                                            {t('admin.users.can_title')}
                                        </p>
                                        <RightsSummary
                                            role={role}
                                            teams={teams}
                                            reviewTeam={reviewTeam}
                                        />
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        {t('admin.users.result_hint')}
                                    </p>
                                </aside>
                            )}

                            <DialogFooter className="md:col-span-full">
                                <Button type="submit" disabled={processing}>
                                    {editingUser
                                        ? t('admin.actions.save_changes')
                                        : t('admin.users.add')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
