import { ArrowRight, Building2, History, Pencil } from 'lucide-react';
import {
    PersonAvatar,
    RightsSummary,
    RoleLabel,
} from '@/components/admin/rights-ui';
import type { UserRow } from '@/components/admin/user-form-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Skeleton } from '@/components/ui/skeleton';
import { useTranslation } from '@/hooks/use-translation';

export type RightsChange = {
    id: number;
    action: string;
    by: string | null;
    at: string | null;
    changes: { field: string; from: string | null; to: string | null }[];
};

/** Side panel of one account: where it sits, what it may do and how that changed. */
export function PersonSheet({
    person,
    history,
    onClose,
    onEdit,
}: {
    person: UserRow | null;
    /** Undefined while it is still being fetched. */
    history: RightsChange[] | undefined;
    onClose: () => void;
    onEdit: (() => void) | null;
}) {
    const { t, formatDate } = useTranslation();

    return (
        <Sheet
            open={person !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <SheetContent className="w-full gap-0 overflow-y-auto sm:max-w-md">
                {person && (
                    <>
                        <SheetHeader className="border-b p-6">
                            <div className="flex items-center gap-4 pr-6">
                                <PersonAvatar
                                    name={person.name}
                                    team={person.work_teams[0] ?? null}
                                    className="size-12"
                                />
                                <div className="min-w-0">
                                    <SheetTitle className="truncate">
                                        {person.name}
                                    </SheetTitle>
                                    <SheetDescription className="truncate">
                                        {person.email}
                                    </SheetDescription>
                                </div>
                            </div>
                            <div className="mt-3 flex flex-wrap items-center gap-3">
                                <RoleLabel role={person.role} />
                                <Badge
                                    variant={
                                        person.is_active
                                            ? 'secondary'
                                            : 'destructive'
                                    }
                                >
                                    {person.is_active
                                        ? t('admin.users.status_active')
                                        : t('admin.users.status_inactive')}
                                </Badge>
                            </div>
                            <p className="mt-1 flex items-start gap-1.5 text-sm">
                                <Building2
                                    aria-hidden
                                    className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                                />
                                {person.org_label ||
                                    [
                                        t('admin.users.unmapped'),
                                        person.department,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                            </p>
                        </SheetHeader>

                        <section className="space-y-3 border-b p-6">
                            <h3 className="text-sm font-semibold">
                                {t('admin.users.can_title')}
                            </h3>
                            <RightsSummary
                                role={person.role}
                                teams={person.work_teams}
                                reviewTeam={person.review_team}
                            />
                        </section>

                        <section className="space-y-3 p-6">
                            <h3 className="flex items-center gap-2 text-sm font-semibold">
                                <History aria-hidden className="size-4" />
                                {t('admin.users.history')}
                            </h3>
                            {history === undefined ? (
                                <div className="space-y-2">
                                    <Skeleton className="h-4 w-3/4" />
                                    <Skeleton className="h-4 w-1/2" />
                                </div>
                            ) : history.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    {t('admin.users.history_empty')}
                                </p>
                            ) : (
                                <ol className="space-y-4 border-l pl-4">
                                    {history.map((entry) => (
                                        <li
                                            key={entry.id}
                                            className="relative text-sm"
                                        >
                                            <span
                                                aria-hidden
                                                className="absolute top-1.5 -left-[21px] size-2.5 rounded-full border-2 border-background bg-brand"
                                            />
                                            <p className="font-medium">
                                                {t(
                                                    `admin.users.history_actions.${entry.action}`,
                                                )}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {formatDate(entry.at)}
                                                {entry.by &&
                                                    ` · ${t('admin.users.by', { name: entry.by })}`}
                                            </p>
                                            {entry.changes.map((change) => (
                                                <p
                                                    key={change.field}
                                                    className="mt-1 flex flex-wrap items-center gap-1.5 text-xs"
                                                >
                                                    <span className="text-muted-foreground">
                                                        {t(
                                                            `admin.users.history_fields.${change.field}`,
                                                        )}
                                                        :
                                                    </span>
                                                    {entry.action !==
                                                        'CREATE' && (
                                                        <>
                                                            <span className="line-through opacity-60">
                                                                {change.from ||
                                                                    t(
                                                                        'admin.users.empty_value',
                                                                    )}
                                                            </span>
                                                            <ArrowRight
                                                                aria-hidden
                                                                className="size-3"
                                                            />
                                                        </>
                                                    )}
                                                    <span className="font-medium">
                                                        {change.to ||
                                                            t(
                                                                'admin.users.empty_value',
                                                            )}
                                                    </span>
                                                </p>
                                            ))}
                                        </li>
                                    ))}
                                </ol>
                            )}
                        </section>

                        {onEdit && (
                            <SheetFooter className="sticky bottom-0 border-t bg-background">
                                <Button type="button" onClick={onEdit}>
                                    <Pencil aria-hidden />
                                    {t('admin.users.edit')}
                                </Button>
                            </SheetFooter>
                        )}
                    </>
                )}
            </SheetContent>
        </Sheet>
    );
}
