import { Link } from '@inertiajs/react';
import { Hourglass, Layers } from 'lucide-react';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import { index as monitoringIndex } from '@/routes/monitoring';
import { index as trialsIndex } from '@/routes/trials';

/**
 * One "Trial" page with two tabs: All Trial (the monitoring board) and
 * Process Tracking (the In Review / Ready for Approval list). The tabs are
 * route links because the two views load different data, but they share this
 * header so they read as a single page.
 */
export function TrialsTabs({
    active,
}: {
    readonly active: 'all' | 'tracking';
}) {
    const { t } = useTranslation();
    const tabs = [
        {
            key: 'all' as const,
            href: monitoringIndex().url,
            icon: Layers,
            label: t('common.nav.all_trials'),
        },
        {
            key: 'tracking' as const,
            href: trialsIndex('tracking').url,
            icon: Hourglass,
            label: t('common.nav.process_tracking'),
        },
    ];

    return (
        <div
            role="tablist"
            className="inline-flex rounded-xl border bg-muted/40 p-1"
        >
            {tabs.map(({ key, href, icon: Icon, label }) => (
                <Link
                    key={key}
                    href={href}
                    role="tab"
                    aria-selected={active === key}
                    className={cn(
                        'flex items-center gap-2 rounded-lg px-4 py-1.5 text-sm font-medium transition-colors',
                        active === key
                            ? 'bg-background text-foreground shadow-sm'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    <Icon className="size-4" />
                    {label}
                </Link>
            ))}
        </div>
    );
}
