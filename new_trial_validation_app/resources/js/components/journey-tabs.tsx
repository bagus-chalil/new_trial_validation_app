import { Link } from '@inertiajs/react';
import { CalendarDays, Gavel, List } from 'lucide-react';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import { index as journeyIndex } from '@/routes/journey';
import { index as plansIndex } from '@/routes/validation/plans';

/**
 * Shared tab header of the Product Journey home: the list, the weekly
 * Validation Plan and Meeting Mode. Each tab keeps its own route (and data),
 * so old links and notifications keep working.
 */
export function JourneyTabs({
    active,
}: {
    readonly active: 'list' | 'plan' | 'meeting';
}) {
    const { t } = useTranslation();

    const tabs = [
        {
            key: 'list' as const,
            href: journeyIndex().url,
            icon: List,
            label: t('journey.tabs.list'),
        },
        {
            key: 'plan' as const,
            href: plansIndex().url,
            icon: CalendarDays,
            label: t('journey.tabs.plan'),
        },
        {
            key: 'meeting' as const,
            href: '/validation/meeting',
            icon: Gavel,
            label: t('journey.tabs.meeting'),
        },
    ];

    return (
        <div
            role="tablist"
            className="inline-flex flex-wrap rounded-xl border bg-muted/40 p-1"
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
