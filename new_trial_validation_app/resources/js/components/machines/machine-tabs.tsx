import { Link } from '@inertiajs/react';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import {
    index as machinesIndex,
    show as machinesShow,
} from '@/routes/admin/machines';

export type MachineTab = 'dashboard' | 'lines' | 'search';

/**
 * The three panes of the "Cosmax Line Specification Database" workbook:
 * Dashboard, Line_Master (the searchable list) and Line_Search (one line).
 */
export function MachineTabs({
    active,
    searchLineId,
}: {
    active: MachineTab;
    searchLineId: number | null;
}) {
    const { t } = useTranslation();
    const tabs: { key: MachineTab; label: string; href: string | null }[] = [
        {
            key: 'dashboard',
            label: t('machines.tab_dashboard'),
            href: machinesIndex({ query: { tab: 'dashboard' } }).url,
        },
        {
            key: 'lines',
            label: t('machines.tab_lines'),
            href: machinesIndex({ query: { tab: 'lines' } }).url,
        },
        {
            key: 'search',
            label: t('machines.tab_search'),
            href: searchLineId ? machinesShow(searchLineId).url : null,
        },
    ];

    return (
        <div className="flex gap-1 border-b" role="tablist">
            {tabs.map((tab) => {
                const cls = cn(
                    '-mb-px border-b-2 px-4 py-2 text-sm font-medium transition-colors',
                    active === tab.key
                        ? 'border-brand text-foreground'
                        : 'border-transparent text-muted-foreground hover:text-foreground',
                    !tab.href && 'pointer-events-none opacity-50',
                );

                return tab.href ? (
                    <Link
                        key={tab.key}
                        href={tab.href}
                        role="tab"
                        aria-selected={active === tab.key}
                        className={cls}
                    >
                        {tab.label}
                    </Link>
                ) : (
                    <span key={tab.key} role="tab" className={cls}>
                        {tab.label}
                    </span>
                );
            })}
        </div>
    );
}
