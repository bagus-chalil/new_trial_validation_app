import { Link, usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { useTranslation } from '@/hooks/use-translation';

type Counts = {
    todo: number;
    review: number;
    approve: number;
    revise: number;
    mixing: number;
    risk: number;
    tooling: number;
    improvement: number;
    line: number;
    im: number;
    plan: number;
    delete: number;
};

/** Header bell: how many things wait on the user, by kind, with a way in. */
export function PendingBell() {
    const { t } = useTranslation();
    const { pendingCounts } = usePage<{ pendingCounts: Counts | null }>().props;

    if (!pendingCounts) {
        return null;
    }

    const rows: { label: string; count: number; href: string }[] = [
        {
            label: t('common.nav.need_review'),
            count: pendingCounts.review,
            href: '/reviews',
        },
        {
            label: t('common.nav.need_approval'),
            count: pendingCounts.approve,
            href: '/approvals',
        },
        {
            label: t('common.nav.need_revision'),
            count: pendingCounts.revise,
            href: '/trials/need-revision',
        },
        {
            label: t('common.nav.mixing'),
            count: pendingCounts.mixing,
            href: '/mixings',
        },
        {
            label: t('common.nav.journey'),
            count: pendingCounts.risk,
            href: '/journey',
        },
        {
            label: t('common.nav.project_toolings_menu'),
            count: pendingCounts.tooling,
            href: '/projects/toolings',
        },
        {
            label: t('inbox.doc.improvement'),
            count: pendingCounts.improvement,
            href: '/my-work',
        },
        {
            label: t('inbox.doc.line'),
            count: pendingCounts.line,
            href: '/validation/line-configuration?status=waiting_on_me',
        },
        {
            label: t('inbox.doc.im'),
            count: pendingCounts.im,
            href: '/my-work',
        },
        {
            label: t('inbox.doc.plan'),
            count: pendingCounts.plan,
            href: '/validation/plans',
        },
        {
            label: t('inbox.doc.delete'),
            count: pendingCounts.delete,
            href: '/my-work',
        },
    ].filter((r) => r.count > 0);

    return (
        <Popover>
            <PopoverTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    className="relative shrink-0"
                    aria-label={t('inbox.bell.title')}
                >
                    <Bell className="size-5" />
                    {pendingCounts.todo > 0 && (
                        <span className="absolute -top-0.5 -right-0.5 min-w-4 rounded-full bg-brand px-1 text-center text-[10px] leading-4 font-semibold text-white tabular-nums">
                            {pendingCounts.todo > 99
                                ? '99+'
                                : pendingCounts.todo}
                        </span>
                    )}
                </Button>
            </PopoverTrigger>
            <PopoverContent align="end" className="w-72 p-0">
                <p className="border-b px-4 py-3 text-sm font-semibold">
                    {rows.length > 0
                        ? t('inbox.bell.heading')
                        : t('inbox.bell.title')}
                </p>
                {rows.length === 0 ? (
                    <p className="px-4 py-4 text-sm text-muted-foreground">
                        {t('inbox.bell.empty')}
                    </p>
                ) : (
                    <ul className="py-1">
                        {rows.map((r) => (
                            <li key={r.href}>
                                <Link
                                    href={r.href}
                                    className="flex items-center justify-between px-4 py-2 text-sm hover:bg-muted"
                                >
                                    {r.label}
                                    <span className="min-w-5 rounded-full bg-brand px-1.5 text-center text-[11px] leading-5 font-semibold text-white tabular-nums">
                                        {r.count}
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
                <Link
                    href="/my-work"
                    className="block border-t px-4 py-2.5 text-sm font-medium text-brand hover:bg-muted"
                >
                    {t('inbox.bell.open')}
                </Link>
            </PopoverContent>
        </Popover>
    );
}
