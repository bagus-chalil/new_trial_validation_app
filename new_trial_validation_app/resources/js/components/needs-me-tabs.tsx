import { Link, usePage } from '@inertiajs/react';
import { AlertTriangle, CircleCheckBig, ClipboardCheck } from 'lucide-react';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import { index as approvalsIndex } from '@/routes/approvals';
import { index as reviewsIndex } from '@/routes/reviews';
import { index as trialsIndex } from '@/routes/trials';

type Shared = {
    canReviewTrials: boolean;
    canApproveTrials: boolean;
    pendingCounts: { review: number; approve: number; revise: number } | null;
};

/**
 * One "Perlu Saya" page with up to three tabs (review, approval, revision).
 * Each tab is a route link because the lists load different data, but they
 * share this header and carry a count badge so they read as a single page.
 */
export function NeedsMeTabs({
    active,
}: {
    readonly active: 'review' | 'approve' | 'revise';
}) {
    const { t } = useTranslation();
    const { canReviewTrials, canApproveTrials, pendingCounts } =
        usePage<Shared>().props;

    const tabs = [
        ...(canReviewTrials
            ? [
                  {
                      key: 'review' as const,
                      href: reviewsIndex().url,
                      icon: ClipboardCheck,
                      label: t('common.nav.need_review'),
                      count: pendingCounts?.review ?? 0,
                  },
              ]
            : []),
        ...(canApproveTrials
            ? [
                  {
                      key: 'approve' as const,
                      href: approvalsIndex().url,
                      icon: CircleCheckBig,
                      label: t('common.nav.need_approval'),
                      count: pendingCounts?.approve ?? 0,
                  },
              ]
            : []),
        {
            key: 'revise' as const,
            href: trialsIndex('need-revision').url,
            icon: AlertTriangle,
            label: t('common.nav.need_revision'),
            count: pendingCounts?.revise ?? 0,
        },
    ];

    return (
        <div
            role="tablist"
            className="inline-flex flex-wrap rounded-xl border bg-muted/40 p-1"
        >
            {tabs.map(({ key, href, icon: Icon, label, count }) => (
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
                    {count > 0 && (
                        <span className="min-w-5 rounded-full bg-brand px-1.5 text-center text-[11px] leading-5 font-semibold text-white tabular-nums">
                            {count}
                        </span>
                    )}
                </Link>
            ))}
        </div>
    );
}
