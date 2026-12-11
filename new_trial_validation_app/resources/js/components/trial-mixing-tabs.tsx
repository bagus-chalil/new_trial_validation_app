import { Link } from '@inertiajs/react';
import { FlaskConical, Gauge, PackageCheck } from 'lucide-react';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import { mixingUrl } from '@/lib/validation-steps';
import { index as monitoringIndex } from '@/routes/monitoring';

/**
 * Top tab header of the "Trial & Mixing" sidebar item: Fillpack trials, Mixing
 * and first-batch activity. Each tab keeps its own route (and data), so old
 * links and notifications keep working.
 */
export function TrialMixingTabs({
    active,
}: {
    readonly active: 'fillpack' | 'mixing' | 'first_batch';
}) {
    const { t } = useTranslation();

    const tabs = [
        {
            key: 'fillpack' as const,
            href: monitoringIndex().url,
            icon: PackageCheck,
            label: t('common.nav.fillpack'),
        },
        {
            key: 'mixing' as const,
            href: mixingUrl.index(),
            icon: FlaskConical,
            label: t('common.nav.mixing'),
        },
        {
            key: 'first_batch' as const,
            href: '/mixings/monitoring',
            icon: Gauge,
            label: t('mixing.monitoring.nav'),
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
