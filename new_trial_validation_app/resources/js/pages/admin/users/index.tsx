import { Head, Link } from '@inertiajs/react';
import { ClipboardCheck, KeyRound, Network, Users } from 'lucide-react';
import { DraftPermissionsTab } from '@/components/admin/draft-permissions-tab';
import type {
    DraftPermission,
    DraftTrial,
    StaffUser,
} from '@/components/admin/draft-permissions-tab';
import { OrgStructureTab } from '@/components/admin/org-structure-tab';
import type {
    Person,
    StructureTabProps,
} from '@/components/admin/org-structure-tab';
import { ReviewerTeamsTab } from '@/components/admin/reviewer-teams-tab';
import type { ReviewerDepartment } from '@/components/admin/reviewer-teams-tab';
import { UsersTab } from '@/components/admin/users-tab';
import type { UsersTabProps } from '@/components/admin/users-tab';
import Heading from '@/components/heading';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import { index as usersIndex } from '@/routes/admin/users';
import type { Auth } from '@/types';

const TABS = {
    users: Users,
    structure: Network,
    reviewers: ClipboardCheck,
    permissions: KeyRound,
} as const;

type Tab = keyof typeof TABS;

type PageProps = {
    auth: Auth;
    canManageRights: boolean;
    canChangeRights: boolean;
    tabCounts: Record<Tab, number>;
} & (
    | ({ tab: 'users' } & UsersTabProps)
    | ({ tab: 'structure' } & StructureTabProps)
    | {
          tab: 'reviewers';
          reviewerDepartments: ReviewerDepartment[];
          people: Person[];
      }
    | {
          tab: 'permissions';
          draftTrials: DraftTrial[];
          staffUsers: StaffUser[];
          draftPermissions: DraftPermission[];
      }
);

/** "Pengguna & Hak Akses": the one place for accounts, roles and teams. */
export default function AdminUsersIndex(props: PageProps) {
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('admin.users.title')} />

            <div className="space-y-6 p-4">
                <Heading
                    title={t('admin.users.title')}
                    description={t('admin.users.description')}
                />

                {props.canManageRights && (
                    <nav
                        aria-label={t('admin.users.title')}
                        className="inline-flex max-w-full overflow-x-auto rounded-lg bg-muted p-1"
                    >
                        {(Object.keys(TABS) as Tab[]).map((tab) => {
                            const Icon = TABS[tab];

                            return (
                                <Link
                                    key={tab}
                                    href={
                                        usersIndex(
                                            tab === 'users'
                                                ? undefined
                                                : { query: { tab } },
                                        ).url
                                    }
                                    aria-current={
                                        tab === props.tab ? 'page' : undefined
                                    }
                                    className={cn(
                                        'inline-flex items-center gap-2 rounded-md px-3 py-1.5 text-sm font-medium whitespace-nowrap transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring',
                                        tab === props.tab
                                            ? 'bg-background text-foreground shadow-sm'
                                            : 'text-muted-foreground hover:text-foreground',
                                    )}
                                >
                                    <Icon aria-hidden className="size-4" />
                                    {t(`admin.users.tabs.${tab}`)}
                                    <span className="text-xs tabular-nums opacity-60">
                                        {props.tabCounts[tab]}
                                    </span>
                                </Link>
                            );
                        })}
                    </nav>
                )}

                {props.tab === 'users' && (
                    <UsersTab
                        me={props.auth.user}
                        canChangeRights={props.canChangeRights}
                        users={props.users}
                        stats={props.stats}
                        history={props.history}
                        filters={props.filters}
                        roleCategories={props.roleCategories}
                        orgUnits={props.orgUnits}
                        reviewTeams={props.reviewTeams}
                    />
                )}
                {props.tab === 'structure' && (
                    <OrgStructureTab
                        orgUnits={props.orgUnits}
                        people={props.people}
                        workTeams={props.workTeams}
                    />
                )}
                {props.tab === 'reviewers' && (
                    <ReviewerTeamsTab
                        reviewerDepartments={props.reviewerDepartments}
                        people={props.people}
                    />
                )}
                {props.tab === 'permissions' && (
                    <DraftPermissionsTab
                        draftTrials={props.draftTrials}
                        staffUsers={props.staffUsers}
                        draftPermissions={props.draftPermissions}
                    />
                )}
            </div>
        </>
    );
}

AdminUsersIndex.layout = {
    breadcrumbs: [{ title: 'Users', href: usersIndex() }],
};
