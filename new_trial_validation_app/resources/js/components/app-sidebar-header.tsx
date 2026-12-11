import { usePage } from '@inertiajs/react';
import { Breadcrumbs, contextualBreadcrumbs } from '@/components/breadcrumbs';
import { LanguageSwitcher } from '@/components/language-switcher';
import { PendingBell } from '@/components/pending-bell';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useTranslation } from '@/hooks/use-translation';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    readonly breadcrumbs?: BreadcrumbItemType[];
}) {
    const { t } = useTranslation();
    const page = usePage<{
        trial?: { id: number; trial_code?: string; progress_status?: string };
    }>();
    const currentBreadcrumbs = contextualBreadcrumbs(
        page.url,
        breadcrumbs,
        page.props.trial,
        t,
    );

    return (
        <header className="flex h-16 shrink-0 items-center gap-2 border-b border-sidebar-border/50 px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4 print:hidden">
            <div className="flex min-w-0 items-center gap-2">
                <SidebarTrigger className="-ml-1" />
                <Breadcrumbs breadcrumbs={currentBreadcrumbs} />
            </div>
            <div className="ml-auto flex shrink-0 items-center gap-1">
                <PendingBell />
                <LanguageSwitcher />
            </div>
        </header>
    );
}
