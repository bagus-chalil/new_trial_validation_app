import { Link } from '@inertiajs/react';
import { FileCheck, FileText, Hash } from 'lucide-react';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import { index as imIndex } from '@/routes/validation/im';
import { index as imMastersIndex } from '@/routes/validation/im-masters';
import { index as qcoIndex } from '@/routes/validation/qco';

/**
 * Shared tab header of the QCO / IM document pages: QCO numbers, IM numbers
 * and the IM master. Each tab keeps its own route (and data), so old links and
 * notifications keep working.
 */
export function DocumentNumberTabs({
    active,
}: {
    readonly active: 'qco' | 'im' | 'master';
}) {
    const { t } = useTranslation();

    const tabs = [
        {
            key: 'qco' as const,
            href: qcoIndex().url,
            icon: Hash,
            label: t('numbers.nav.qco'),
        },
        {
            key: 'im' as const,
            href: imIndex().url,
            icon: FileText,
            label: t('numbers.nav.im'),
        },
        {
            key: 'master' as const,
            href: imMastersIndex().url,
            icon: FileCheck,
            label: t('im_master.nav'),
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
