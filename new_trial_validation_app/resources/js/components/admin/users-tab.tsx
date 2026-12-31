import { router } from '@inertiajs/react';
import { MapPin, Search, Sparkles, UserCheck, UserX, X } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import ImpersonationController from '@/actions/App/Http/Controllers/Admin/ImpersonationController';
import UserController from '@/actions/App/Http/Controllers/Admin/UserController';
import { PersonSheet } from '@/components/admin/person-sheet';
import type { RightsChange } from '@/components/admin/person-sheet';
import {
    PersonAvatar,
    RoleLabel,
    TeamBadge,
    TeamDot,
} from '@/components/admin/rights-ui';
import { UserFormDialog } from '@/components/admin/user-form-dialog';
import type {
    UserFormOptions,
    UserRow,
} from '@/components/admin/user-form-dialog';
import { Combobox } from '@/components/combobox';
import { PaginationFooter } from '@/components/pagination-footer';
import { RowActionsMenu } from '@/components/row-actions-menu';
import type { RowAction } from '@/components/row-actions-menu';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import { index as usersIndex } from '@/routes/admin/users';
import type { Paginated, User } from '@/types';

type Filters = {
    q: string;
    unit: number | null;
    unmapped: boolean;
    role: string;
    status: '' | 'active' | 'inactive';
    team: string;
};

export type UsersTabProps = UserFormOptions & {
    users: Paginated<UserRow>;
    stats: {
        total: number;
        active: number;
        inactive: number;
        unmapped: number;
        roles: Record<string, number>;
        teams: Record<string, number>;
    };
    filters: Filters;
    history?: RightsChange[];
};

type Change = Partial<Record<keyof Filters, string | number | undefined>>;

function StatCard({
    icon: Icon,
    label,
    value,
    hint,
    active,
    progress,
    onClick,
}: {
    icon: LucideIcon;
    label: string;
    value: number;
    hint: string;
    active: boolean;
    /** 0-100: draws a bar under the number. */
    progress?: number;
    onClick: () => void;
}) {
    return (
        <button
            type="button"
            aria-pressed={active}
            onClick={onClick}
            className={cn(
                'flex flex-col rounded-xl border bg-card p-4 text-left shadow-sm transition outline-none hover:-translate-y-0.5 hover:shadow-md focus-visible:ring-2 focus-visible:ring-ring motion-reduce:transform-none',
                active && 'border-brand ring-1 ring-brand',
            )}
        >
            <span className="flex items-center justify-between gap-2 text-sm text-muted-foreground">
                {label}
                <Icon
                    aria-hidden
                    className={cn('size-4', active && 'text-brand')}
                />
            </span>
            <span className="mt-1 flex items-baseline gap-2">
                <span className="text-2xl font-semibold tabular-nums">
                    {value}
                </span>
                <span className="text-xs text-muted-foreground">{hint}</span>
            </span>
            {progress !== undefined && (
                <span
                    aria-hidden
                    className="mt-3 block h-1.5 overflow-hidden rounded-full bg-muted"
                >
                    <span
                        className="block h-full rounded-full bg-emerald-600 transition-[width] duration-500"
                        style={{ width: `${progress}%` }}
                    />
                </span>
            )}
        </button>
    );
}

function FilterChip({
    active,
    count,
    onClick,
    children,
}: {
    active: boolean;
    count: number;
    onClick: () => void;
    children: ReactNode;
}) {
    return (
        <button
            type="button"
            aria-pressed={active}
            onClick={onClick}
            className={cn(
                'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium transition outline-none hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring',
                active &&
                    'border-foreground bg-foreground text-background hover:bg-foreground/90',
            )}
        >
            {children}
            <span className="tabular-nums opacity-60">{count}</span>
        </button>
    );
}

/** Tab "Pengguna": every account with its role, place in the company and review team. */
export function UsersTab({
    me,
    canChangeRights,
    users,
    stats,
    filters,
    history,
    ...options
}: UsersTabProps & { me: User; canChangeRights: boolean }) {
    const { t } = useTranslation();
    const [search, setSearch] = useState(filters.q);
    const [form, setForm] = useState<{
        user: UserRow | null;
        unitId?: number | null;
    } | null>(null);
    const [openId, setOpenId] = useState<number | null>(null);
    const [historyLoading, setHistoryLoading] = useState(false);
    const person = users.data.find((u) => u.id === openId) ?? null;
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
    useEffect(() => () => clearTimeout(timer.current), []);

    const query = {
        q: filters.q || undefined,
        unit: filters.unit ?? undefined,
        unmapped: filters.unmapped ? 1 : undefined,
        role: filters.role || undefined,
        status: filters.status || undefined,
        team: filters.team || undefined,
    };
    const filtered = Object.values(query).some((v) => v !== undefined);

    function visit(change: Change) {
        clearTimeout(timer.current);
        router.get(
            usersIndex().url,
            { ...query, q: search.trim() || undefined, ...change },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    function type(value: string) {
        setSearch(value);
        clearTimeout(timer.current);
        timer.current = setTimeout(
            () => visit({ q: value.trim() || undefined }),
            350,
        );
    }

    function clear() {
        setSearch('');
        clearTimeout(timer.current);
        router.get(
            usersIndex().url,
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    function openPerson(user: UserRow) {
        setOpenId(user.id);
        setHistoryLoading(true);
        router.reload({
            only: ['history'],
            data: { person: user.id },
            preserveUrl: true,
            onSuccess: () => setHistoryLoading(false),
        });
    }

    function edit(user: UserRow | null, unitId: number | null = null) {
        setOpenId(null);
        setForm({ user, unitId });
    }

    function lockedReason(user: UserRow | null): string | null {
        if (user === null) {
            return null;
        }

        if (user.id === me.id) {
            return t('admin.users.rights_self');
        }

        return canChangeRights ? null : t('admin.users.rights_locked');
    }

    function userActions(usr: UserRow): RowAction[] {
        if (usr.role === 'Super Admin' && me.role !== 'Super Admin') {
            return [];
        }

        const actions: RowAction[] = [
            {
                key: 'edit',
                label: t('admin.actions.edit'),
                onSelect: () => edit(usr),
            },
        ];

        if (usr.id === me.id) {
            return actions;
        }

        const toggleLabel = usr.is_active
            ? t('admin.users.deactivate')
            : t('admin.users.reactivate');
        const person = { name: usr.name, email: usr.email };

        return [
            ...actions,
            {
                key: 'login-as',
                label: t('admin.users.login_as'),
                confirm: {
                    title: t('admin.users.login_as_title'),
                    description: t('admin.users.login_as_description', person),
                    confirmLabel: t('admin.users.login_as'),
                    confirmVariant: 'default',
                    formProps: ImpersonationController.store.form(usr.id),
                },
            },
            {
                key: 'toggle',
                label: toggleLabel,
                confirm: {
                    title: usr.is_active
                        ? t('admin.users.deactivate_title')
                        : t('admin.users.reactivate_title'),
                    description: t(
                        usr.is_active
                            ? 'admin.users.deactivate_description'
                            : 'admin.users.reactivate_description',
                        person,
                    ),
                    confirmLabel: toggleLabel,
                    confirmVariant: 'default',
                    formProps: UserController.toggleActive.form(usr.id),
                },
            },
            {
                key: 'delete',
                label: t('admin.actions.delete'),
                destructive: true,
                separator: true,
                confirm: {
                    title: t('admin.users.delete_title'),
                    description: t('admin.users.delete_description', person),
                    confirmLabel: t('admin.actions.delete'),
                    formProps: UserController.destroy.form(usr.id),
                },
            },
        ];
    }

    return (
        <>
            {form !== null && (
                <UserFormDialog
                    key={form.user?.id ?? 'new'}
                    open
                    onOpenChange={(open) => !open && setForm(null)}
                    editingUser={form.user}
                    initialUnitId={form.unitId}
                    lockedReason={lockedReason(form.user)}
                    {...options}
                />
            )}

            <PersonSheet
                person={person}
                history={historyLoading ? undefined : history}
                onClose={() => setOpenId(null)}
                onEdit={
                    person && userActions(person).length > 0
                        ? () => edit(person)
                        : null
                }
            />

            <div className="grid gap-3 sm:grid-cols-3">
                <StatCard
                    icon={UserCheck}
                    label={t('admin.users.stat_active')}
                    value={stats.active}
                    hint={t('admin.users.stat_active_hint', {
                        total: stats.total,
                    })}
                    active={filters.status === 'active'}
                    onClick={() =>
                        visit({
                            status:
                                filters.status === 'active'
                                    ? undefined
                                    : 'active',
                        })
                    }
                />
                <StatCard
                    icon={UserX}
                    label={t('admin.users.stat_inactive')}
                    value={stats.inactive}
                    hint={t('admin.users.stat_inactive_hint')}
                    active={filters.status === 'inactive'}
                    onClick={() =>
                        visit({
                            status:
                                filters.status === 'inactive'
                                    ? undefined
                                    : 'inactive',
                        })
                    }
                />
                <StatCard
                    icon={MapPin}
                    label={t('admin.users.stat_mapped')}
                    value={stats.unmapped}
                    hint={t('admin.users.stat_mapped_hint', {
                        count: stats.total - stats.unmapped,
                        total: stats.total,
                    })}
                    progress={
                        stats.total === 0
                            ? 0
                            : ((stats.total - stats.unmapped) / stats.total) *
                              100
                    }
                    active={filters.unmapped}
                    onClick={() =>
                        visit({
                            unmapped: filters.unmapped ? undefined : 1,
                            unit: undefined,
                        })
                    }
                />
            </div>

            {filters.unmapped && stats.unmapped > 0 && (
                <p
                    role="status"
                    className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200"
                >
                    {t('admin.users.unmapped_alert', {
                        count: stats.unmapped,
                    })}
                </p>
            )}

            <Card>
                <CardHeader className="gap-4">
                    <div className="flex flex-wrap items-center gap-3">
                        <div className="relative min-w-56 flex-1">
                            <Search
                                aria-hidden
                                className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <Input
                                type="search"
                                value={search}
                                onChange={(e) => type(e.target.value)}
                                aria-label={t('admin.users.live_search')}
                                placeholder={t('admin.users.live_search')}
                                className="pl-9"
                            />
                        </div>
                        <div className="w-full min-w-0 sm:w-72">
                            <Combobox
                                options={[
                                    {
                                        value: '',
                                        label: t('admin.users.filter_org_all'),
                                    },
                                    ...options.orgUnits.map((u) => ({
                                        value: String(u.id),
                                        label: u.label,
                                    })),
                                ]}
                                value={
                                    filters.unit === null
                                        ? ''
                                        : String(filters.unit)
                                }
                                onChange={(value) =>
                                    visit({
                                        unit: value || undefined,
                                        unmapped: undefined,
                                    })
                                }
                                searchPlaceholder={t('admin.users.org_search')}
                            />
                        </div>
                        <Button type="button" onClick={() => edit(null)}>
                            {t('admin.users.add')}
                        </Button>
                    </div>

                    <div className="space-y-2">
                        <div className="flex flex-wrap items-center gap-1.5">
                            <span className="w-20 text-xs text-muted-foreground">
                                {t('admin.users.by_team')}
                            </span>
                            {Object.entries(stats.teams).map(
                                ([team, count]) => (
                                    <FilterChip
                                        key={team}
                                        count={count}
                                        active={filters.team === team}
                                        onClick={() =>
                                            visit({
                                                team:
                                                    filters.team === team
                                                        ? undefined
                                                        : team,
                                            })
                                        }
                                    >
                                        <TeamDot team={team} />
                                        {team}
                                    </FilterChip>
                                ),
                            )}
                        </div>
                        <div className="flex flex-wrap items-center gap-1.5">
                            <span className="w-20 text-xs text-muted-foreground">
                                {t('admin.users.by_role')}
                            </span>
                            {Object.entries(stats.roles).map(
                                ([role, count]) => (
                                    <FilterChip
                                        key={role}
                                        count={count}
                                        active={filters.role === role}
                                        onClick={() =>
                                            visit({
                                                role:
                                                    filters.role === role
                                                        ? undefined
                                                        : role,
                                            })
                                        }
                                    >
                                        {role}
                                    </FilterChip>
                                ),
                            )}
                        </div>
                    </div>
                    <div className="flex min-h-7 flex-wrap items-center gap-2 text-xs text-muted-foreground">
                        {filtered ? (
                            <>
                                <span role="status">
                                    {t('admin.users.results', {
                                        count: users.total,
                                    })}
                                </span>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    className="h-7"
                                    onClick={clear}
                                >
                                    <X aria-hidden />
                                    {t('admin.users.reset')}
                                </Button>
                            </>
                        ) : (
                            t('admin.users.detail_hint')
                        )}
                    </div>
                </CardHeader>
                <CardContent className="space-y-4">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('admin.fields.name')}</TableHead>
                                <TableHead>{t('admin.fields.role')}</TableHead>
                                <TableHead>{t('admin.users.org')}</TableHead>
                                <TableHead>
                                    {t('admin.users.by_team')}
                                </TableHead>
                                <TableHead>
                                    {t('admin.users.review_team')}
                                </TableHead>
                                <TableHead className="text-right">
                                    {t('admin.fields.action')}
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {users.data.map((usr) => (
                                <TableRow
                                    key={usr.id}
                                    className={cn(
                                        !usr.is_active &&
                                            'text-muted-foreground',
                                    )}
                                >
                                    <TableCell>
                                        <button
                                            type="button"
                                            onClick={() => openPerson(usr)}
                                            className="group flex items-center gap-3 rounded-md text-left outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                        >
                                            <PersonAvatar
                                                name={usr.name}
                                                team={usr.work_teams[0] ?? null}
                                                muted={!usr.is_active}
                                            />
                                            <span>
                                                <span className="flex items-center gap-2 font-medium group-hover:underline">
                                                    {usr.name}
                                                    {!usr.is_active && (
                                                        <Badge variant="outline">
                                                            {t(
                                                                'admin.users.status_inactive',
                                                            )}
                                                        </Badge>
                                                    )}
                                                </span>
                                                <span className="block text-xs text-muted-foreground">
                                                    {usr.email}
                                                </span>
                                            </span>
                                        </button>
                                    </TableCell>
                                    <TableCell>
                                        <RoleLabel role={usr.role} />
                                    </TableCell>
                                    <TableCell className="max-w-72 whitespace-normal">
                                        {usr.org_label ? (
                                            <OrgPath label={usr.org_label} />
                                        ) : (
                                            <div className="space-y-1">
                                                <Badge
                                                    variant="outline"
                                                    className="border-amber-400 text-amber-700 dark:text-amber-300"
                                                >
                                                    {t('admin.users.unmapped')}
                                                    {usr.department &&
                                                        ` · ${usr.department}`}
                                                </Badge>
                                                {usr.suggested_unit_id !==
                                                    null &&
                                                    lockedReason(usr) ===
                                                        null && (
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                edit(
                                                                    usr,
                                                                    usr.suggested_unit_id,
                                                                )
                                                            }
                                                            className="flex items-center gap-1.5 rounded-md text-left text-xs text-sky-700 outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring dark:text-sky-300"
                                                        >
                                                            <Sparkles
                                                                aria-hidden
                                                                className="size-3.5 shrink-0"
                                                            />
                                                            {t(
                                                                'admin.users.suggestion',
                                                                {
                                                                    unit: usr.suggested_label,
                                                                },
                                                            )}
                                                        </button>
                                                    )}
                                            </div>
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex flex-wrap gap-1">
                                            {usr.work_teams.length === 0
                                                ? '-'
                                                : usr.work_teams.map((team) => (
                                                      <TeamBadge
                                                          key={team}
                                                          team={team}
                                                      />
                                                  ))}
                                        </div>
                                    </TableCell>
                                    <TableCell>
                                        {usr.review_team ?? '-'}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <RowActionsMenu
                                            actions={userActions(usr)}
                                        />
                                    </TableCell>
                                </TableRow>
                            ))}
                            {users.data.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={6}
                                        className="p-8 text-center text-muted-foreground"
                                    >
                                        {t('admin.users.empty')}
                                    </TableCell>
                                </TableRow>
                            )}
                        </TableBody>
                    </Table>

                    <PaginationFooter
                        url={usersIndex().url}
                        query={query}
                        currentPage={users.current_page}
                        lastPage={users.last_page}
                        total={users.total}
                        itemLabel={t('admin.items.users')}
                    />
                </CardContent>
            </Card>
        </>
    );
}

/** "RNI › SKIN CARE › Fragrance": the last step stands out, the way there is small. */
function OrgPath({ label }: { label: string }) {
    const steps = label.split(' › ');

    return (
        <>
            {steps.length > 1 && (
                <span className="block text-xs text-muted-foreground">
                    {steps.slice(0, -1).join(' › ')}
                </span>
            )}
            <span>{steps[steps.length - 1]}</span>
        </>
    );
}
