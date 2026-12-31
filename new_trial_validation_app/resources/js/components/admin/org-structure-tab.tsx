import { Form, Link } from '@inertiajs/react';
import {
    ChevronRight,
    ChevronsDownUp,
    ChevronsUpDown,
    Pencil,
    Plus,
    Search,
    Trash2,
    Users,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import OrgUnitController from '@/actions/App/Http/Controllers/Admin/OrgUnitController';
import {
    PersonAvatar,
    RoleLabel,
    TeamBadge,
    TeamDot,
} from '@/components/admin/rights-ui';
import type { OrgUnitRow } from '@/components/admin/user-form-dialog';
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
import { index as usersIndex } from '@/routes/admin/users';

/** An account as listed on the structure and review team tabs. */
export type Person = {
    id: number;
    name: string;
    email: string;
    role: string;
    is_active: boolean;
    org_unit_id: number | null;
    org_label: string;
    work_team: string | null;
    review_team: string | null;
};

export type StructureTabProps = {
    orgUnits: OrgUnitRow[];
    people: Person[];
    workTeams: string[];
};

type Editing = { unit: OrgUnitRow | null; parent: OrgUnitRow | null };

const CHILD_LEVEL = { division: 'team', team: 'part', part: null } as const;

function OrgUnitDialog({
    editing: { unit, parent },
    workTeams,
    onClose,
}: {
    editing: Editing;
    workTeams: string[];
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const [team, setTeam] = useState(unit?.work_team ?? 'inherit');
    const level =
        unit?.level ?? (parent ? CHILD_LEVEL[parent.level] : 'division');

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {unit
                            ? t('admin.org.edit_title', { name: unit.name })
                            : t('admin.org.add_title', {
                                  level: t(`admin.org.levels.${level}`),
                              })}
                    </DialogTitle>
                </DialogHeader>
                <Form
                    {...(unit
                        ? OrgUnitController.update.form(unit.id)
                        : OrgUnitController.store.form())}
                    options={{ preserveScroll: true }}
                    onSuccess={onClose}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            {!unit && parent && (
                                <>
                                    <input
                                        type="hidden"
                                        name="parent_id"
                                        value={parent.id}
                                    />
                                    <p className="text-sm text-muted-foreground">
                                        {t('admin.org.add_under', {
                                            parent: parent.label,
                                        })}
                                    </p>
                                    <InputError message={errors.parent_id} />
                                </>
                            )}
                            <div className="grid gap-2">
                                <Label htmlFor="org_name">
                                    {t('admin.org.name')}
                                </Label>
                                <Input
                                    id="org_name"
                                    name="name"
                                    required
                                    maxLength={100}
                                    defaultValue={unit?.name ?? ''}
                                />
                                {unit && (
                                    <p className="text-xs text-muted-foreground">
                                        {t('admin.org.rename_hint')}
                                    </p>
                                )}
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="org_work_team">
                                    {t('admin.org.work_team')}
                                </Label>
                                <Select value={team} onValueChange={setTeam}>
                                    <SelectTrigger id="org_work_team">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="inherit">
                                            {parent?.effective_team
                                                ? t('admin.org.inherit_of', {
                                                      team: parent.effective_team,
                                                  })
                                                : t('admin.org.inherit_none')}
                                        </SelectItem>
                                        {workTeams.map((name) => (
                                            <SelectItem key={name} value={name}>
                                                {name}
                                            </SelectItem>
                                        ))}
                                        <SelectItem value="NONE">
                                            {t('admin.org.stop')}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <input
                                    type="hidden"
                                    name="work_team"
                                    value={team === 'inherit' ? '' : team}
                                />
                                {workTeams.includes(team) && (
                                    <p className="text-xs text-muted-foreground">
                                        {t(`admin.users.duties.${team}`)}
                                    </p>
                                )}
                                {unit &&
                                    team !== (unit.work_team ?? 'inherit') && (
                                        <p
                                            role="status"
                                            className="rounded-md border border-amber-300 bg-amber-50 p-2 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200"
                                        >
                                            {t('admin.org.work_team_warning')}
                                        </p>
                                    )}
                                <InputError message={errors.work_team} />
                            </div>

                            <DialogFooter>
                                <Button type="submit" disabled={processing}>
                                    {t('admin.actions.save_changes')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

/** Tab "Struktur Organisasi": the tree on the left, the chosen unit on the right. */
export function OrgStructureTab({
    orgUnits,
    people,
    workTeams,
}: StructureTabProps) {
    const { t } = useTranslation();
    const [editing, setEditing] = useState<Editing | null>(null);
    const [selectedId, setSelectedId] = useState<number | null>(null);
    const [open, setOpen] = useState<Set<number>>(() => new Set());
    const [search, setSearch] = useState('');
    const [team, setTeam] = useState<string | null>(null);

    const { byId, inside } = useMemo(() => {
        const byId = new Map(orgUnits.map((u) => [u.id, u]));
        // Everybody in a unit, those in the units below it included.
        const inside = new Map<number, Person[]>();

        for (const person of people) {
            let id = person.org_unit_id;

            while (id !== null) {
                inside.set(id, [...(inside.get(id) ?? []), person]);
                id = byId.get(id)?.parent_id ?? null;
            }
        }

        return { byId, inside };
    }, [orgUnits, people]);

    const parentOf = (unit: OrgUnitRow) =>
        unit.parent_id === null ? null : (byId.get(unit.parent_id) ?? null);

    const needle = search.trim().toLowerCase();
    const narrowed = needle !== '' || team !== null;
    const shown = useMemo(() => {
        const ids = new Set<number>();

        for (const unit of orgUnits) {
            const hit =
                (team === null || unit.effective_team === team) &&
                (needle === '' ||
                    unit.name.toLowerCase().includes(needle) ||
                    people.some(
                        (p) =>
                            p.org_unit_id === unit.id &&
                            p.name.toLowerCase().includes(needle),
                    ));

            // A hit brings the units above it along.
            for (
                let at: OrgUnitRow | undefined = hit ? unit : undefined;
                at;
                at = at.parent_id === null ? undefined : byId.get(at.parent_id)
            ) {
                ids.add(at.id);
            }
        }

        return ids;
    }, [orgUnits, people, byId, needle, team]);

    const visible = orgUnits.filter((unit) => {
        if (narrowed) {
            return shown.has(unit.id);
        }

        for (let at = parentOf(unit); at; at = parentOf(at)) {
            if (!open.has(at.id)) {
                return false;
            }
        }

        return true;
    });
    const parents = new Set(orgUnits.map((u) => u.parent_id));
    const selected =
        selectedId === null ? null : (byId.get(selectedId) ?? null);

    function toggle(id: number) {
        setOpen((before) => {
            const next = new Set(before);

            if (!next.delete(id)) {
                next.add(id);
            }

            return next;
        });
    }

    return (
        <>
            {editing && (
                <OrgUnitDialog
                    editing={editing}
                    workTeams={workTeams}
                    onClose={() => setEditing(null)}
                />
            )}

            <div className="grid grid-cols-2 gap-3 xl:grid-cols-3">
                {workTeams.map((name) => (
                    <button
                        key={name}
                        type="button"
                        aria-pressed={team === name}
                        onClick={() => setTeam(team === name ? null : name)}
                        className={cn(
                            'flex flex-col rounded-xl border bg-card p-4 text-left shadow-sm transition outline-none hover:-translate-y-0.5 hover:shadow-md focus-visible:ring-2 focus-visible:ring-ring motion-reduce:transform-none',
                            team === name && 'border-brand ring-1 ring-brand',
                        )}
                    >
                        <span className="flex w-full flex-wrap items-center justify-between gap-2">
                            <TeamBadge team={name} />
                            <span className="text-sm text-muted-foreground tabular-nums">
                                {t('admin.org.users', {
                                    count: people.filter(
                                        (p) => p.work_team === name,
                                    ).length,
                                })}
                            </span>
                        </span>
                        <span className="mt-2 hidden text-xs text-muted-foreground sm:block">
                            {t(`admin.users.duties.${name}`)}
                        </span>
                    </button>
                ))}
            </div>

            <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
                <Card>
                    <CardHeader className="gap-4">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div className="min-w-60 flex-1">
                                <CardTitle>{t('admin.org.title')}</CardTitle>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {t('admin.org.description')}
                                </p>
                            </div>
                            <Button
                                type="button"
                                onClick={() =>
                                    setEditing({ unit: null, parent: null })
                                }
                            >
                                <Plus aria-hidden />
                                {t('admin.org.add_division')}
                            </Button>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <div className="relative min-w-56 flex-1">
                                <Search
                                    aria-hidden
                                    className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    type="search"
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    aria-label={t('admin.org.search')}
                                    placeholder={t('admin.org.search')}
                                    className="pl-9"
                                />
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={narrowed}
                                onClick={() =>
                                    setOpen(
                                        open.size > 0
                                            ? new Set()
                                            : new Set(byId.keys()),
                                    )
                                }
                            >
                                {open.size > 0 ? (
                                    <ChevronsDownUp aria-hidden />
                                ) : (
                                    <ChevronsUpDown aria-hidden />
                                )}
                                {open.size > 0
                                    ? t('admin.org.collapse_all')
                                    : t('admin.org.expand_all')}
                            </Button>
                        </div>
                    </CardHeader>
                    <CardContent>
                        {visible.length === 0 && (
                            <p
                                role="status"
                                className="p-6 text-center text-sm text-muted-foreground"
                            >
                                {t('admin.org.no_match')}
                            </p>
                        )}
                        <ul className="space-y-0.5">
                            {visible.map((unit) => {
                                const expanded = narrowed || open.has(unit.id);
                                const depth = [
                                    'division',
                                    'team',
                                    'part',
                                ].indexOf(unit.level);
                                const count = inside.get(unit.id)?.length ?? 0;

                                return (
                                    <li
                                        key={unit.id}
                                        style={{
                                            paddingLeft: `${depth * 1.5}rem`,
                                        }}
                                    >
                                        <div
                                            className={cn(
                                                'flex items-center gap-1 rounded-lg transition-colors hover:bg-muted/60',
                                                selectedId === unit.id &&
                                                    'bg-muted ring-1 ring-border',
                                            )}
                                        >
                                            {parents.has(unit.id) ? (
                                                <button
                                                    type="button"
                                                    aria-expanded={expanded}
                                                    aria-label={unit.name}
                                                    disabled={narrowed}
                                                    onClick={() =>
                                                        toggle(unit.id)
                                                    }
                                                    className="rounded-md p-2 text-muted-foreground outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring"
                                                >
                                                    <ChevronRight
                                                        aria-hidden
                                                        className={cn(
                                                            'size-4 transition-transform',
                                                            expanded &&
                                                                'rotate-90',
                                                        )}
                                                    />
                                                </button>
                                            ) : (
                                                <span className="w-8 shrink-0" />
                                            )}
                                            <button
                                                type="button"
                                                aria-pressed={
                                                    selectedId === unit.id
                                                }
                                                onClick={() => {
                                                    setSelectedId(unit.id);

                                                    if (
                                                        parents.has(unit.id) &&
                                                        !open.has(unit.id)
                                                    ) {
                                                        toggle(unit.id);
                                                    }
                                                }}
                                                className="flex min-w-0 flex-1 items-center gap-2.5 rounded-md py-2 pr-3 text-left text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                            >
                                                <TeamDot
                                                    team={unit.effective_team}
                                                />
                                                <span
                                                    className={cn(
                                                        'truncate',
                                                        unit.level ===
                                                            'division' &&
                                                            'font-semibold',
                                                    )}
                                                >
                                                    {unit.name}
                                                </span>
                                                {unit.work_team &&
                                                    unit.effective_team && (
                                                        <TeamBadge
                                                            team={
                                                                unit.effective_team
                                                            }
                                                        />
                                                    )}
                                                {count > 0 && (
                                                    <span className="ml-auto inline-flex shrink-0 items-center gap-1 text-xs text-muted-foreground tabular-nums">
                                                        <Users
                                                            aria-hidden
                                                            className="size-3.5"
                                                        />
                                                        {count}
                                                    </span>
                                                )}
                                            </button>
                                        </div>
                                    </li>
                                );
                            })}
                        </ul>
                    </CardContent>
                </Card>

                <Card className="lg:sticky lg:top-4">
                    {selected === null ? (
                        <CardContent className="flex flex-col items-center gap-3 py-10 text-center text-sm text-muted-foreground">
                            <Users aria-hidden className="size-8 opacity-40" />
                            {t('admin.org.pick')}
                        </CardContent>
                    ) : (
                        <UnitPanel
                            key={selected.id}
                            unit={selected}
                            source={teamSource(selected, parentOf)}
                            people={inside.get(selected.id) ?? []}
                            hasChildren={parents.has(selected.id)}
                            onEdit={() =>
                                setEditing({
                                    unit: selected,
                                    parent: parentOf(selected),
                                })
                            }
                            onAddChild={() =>
                                setEditing({ unit: null, parent: selected })
                            }
                        />
                    )}
                </Card>
            </div>
        </>
    );
}

/** The unit whose setting decides the team rights here. */
function teamSource(
    unit: OrgUnitRow,
    parentOf: (unit: OrgUnitRow) => OrgUnitRow | null,
): OrgUnitRow | null {
    let at: OrgUnitRow | null = unit;

    while (at && at.work_team === null) {
        at = parentOf(at);
    }

    return at;
}

function UnitPanel({
    unit,
    source,
    people,
    hasChildren,
    onEdit,
    onAddChild,
}: {
    unit: OrgUnitRow;
    source: OrgUnitRow | null;
    people: Person[];
    hasChildren: boolean;
    onEdit: () => void;
    onAddChild: () => void;
}) {
    const { t } = useTranslation();

    return (
        <CardContent className="animate-in space-y-5 duration-200 fade-in motion-reduce:animate-none">
            <div>
                <p className="text-xs text-muted-foreground">
                    {t(`admin.org.levels.${unit.level}`)}
                </p>
                <h3 className="text-lg font-semibold">{unit.name}</h3>
                {unit.label !== unit.name && (
                    <p className="text-xs text-muted-foreground">
                        {unit.label}
                    </p>
                )}
            </div>

            <div className="space-y-2 rounded-lg bg-muted/50 p-3">
                <div className="flex flex-wrap items-center gap-2 text-sm">
                    <span className="font-medium">
                        {t('admin.org.work_team')}
                    </span>
                    {unit.effective_team ? (
                        <TeamBadge team={unit.effective_team} />
                    ) : (
                        <span className="text-muted-foreground">
                            {t('admin.org.stop')}
                        </span>
                    )}
                </div>
                {unit.effective_team && (
                    <>
                        <p className="text-xs">
                            {t(`admin.users.duties.${unit.effective_team}`)}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            {source && source.id !== unit.id
                                ? t('admin.org.inherited_from', {
                                      name: source.name,
                                  })
                                : t('admin.org.own_team')}
                        </p>
                    </>
                )}
            </div>

            <div className="flex flex-wrap gap-2">
                <Button size="sm" variant="outline" onClick={onEdit}>
                    <Pencil aria-hidden />
                    {t('admin.actions.edit')}
                </Button>
                {unit.level !== 'part' && (
                    <Button size="sm" variant="outline" onClick={onAddChild}>
                        <Plus aria-hidden />
                        {t('admin.org.add_child')}
                    </Button>
                )}
                <ConfirmDialog
                    trigger={
                        <Button
                            variant="ghost"
                            size="sm"
                            className="text-destructive"
                        >
                            <Trash2 aria-hidden />
                            {t('admin.actions.delete')}
                        </Button>
                    }
                    title={t('admin.org.delete_title')}
                    description={t('admin.org.delete_description', {
                        name: unit.label,
                    })}
                    confirmLabel={t('admin.actions.delete')}
                    formProps={OrgUnitController.destroy.form(unit.id)}
                >
                    {({ errors }) => <InputError message={errors.org} />}
                </ConfirmDialog>
            </div>

            <div className="space-y-2">
                <p className="text-sm font-medium">
                    {t('admin.org.people')}{' '}
                    <span className="font-normal text-muted-foreground">
                        ({people.length}
                        {hasChildren && `, ${t('admin.org.people_below')}`})
                    </span>
                </p>
                <PeopleList people={people} empty={t('admin.org.no_people')} />
            </div>
        </CardContent>
    );
}

/** Names that lead to the account on the first tab. */
export function PeopleList({
    people,
    empty,
}: {
    people: Person[];
    empty: string;
}) {
    const { t } = useTranslation();

    if (people.length === 0) {
        return <p className="text-sm text-muted-foreground">{empty}</p>;
    }

    return (
        <ul className="max-h-80 space-y-1 overflow-y-auto">
            {people.map((person) => (
                <li key={person.id}>
                    <Link
                        href={usersIndex({ query: { q: person.email } }).url}
                        className="flex items-center gap-2.5 rounded-lg p-1.5 outline-none hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring"
                    >
                        <PersonAvatar
                            name={person.name}
                            team={person.work_team}
                            muted={!person.is_active}
                        />
                        <span className="min-w-0 flex-1">
                            <span className="block truncate text-sm font-medium">
                                {person.name}
                            </span>
                            <span className="block truncate text-xs text-muted-foreground">
                                {person.is_active
                                    ? person.org_label
                                    : t('admin.users.status_inactive')}
                            </span>
                        </span>
                        <RoleLabel role={person.role} />
                    </Link>
                </li>
            ))}
        </ul>
    );
}
