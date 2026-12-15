import { Head, Link } from '@inertiajs/react';
import { ArrowRight, Clock, Plus } from 'lucide-react';
import { useMemo, useState } from 'react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import { create as createTrial } from '@/routes/trials';

type DocKind =
    | 'trial'
    | 'mixing'
    | 'risk'
    | 'tooling'
    | 'project'
    | 'improvement'
    | 'line'
    | 'im'
    | 'plan'
    | 'delete';

type PendingItem = {
    key: string;
    doc: DocKind;
    action: string;
    label: string;
    product: string;
    detail: string;
    url: string;
    journey_url: string | null;
    since: string | null;
    days: number | null;
};

type PageProps = {
    canCreateTrial: boolean;
    pending: { todo: PendingItem[]; waiting: PendingItem[] };
};

const DOCS: DocKind[] = [
    'trial',
    'mixing',
    'risk',
    'tooling',
    'project',
    'improvement',
    'line',
    'im',
    'plan',
    'delete',
];
const KNOWN_ACTIONS = [
    'review',
    'approve',
    'revise',
    'continue',
    'fill',
    'confirm',
    'acknowledge',
    'decide',
    'progress',
    'waiting',
];
// Items waiting at least this many days are highlighted.
const OVERDUE_DAYS = 3;
const PAGE_SIZE = 10;

function ItemRow({ item, waiting }: { item: PendingItem; waiting?: boolean }) {
    const { t } = useTranslation();
    const actionKey = KNOWN_ACTIONS.includes(item.action)
        ? item.action
        : 'other';
    const overdue = !waiting && (item.days ?? 0) >= OVERDUE_DAYS;

    return (
        <li className="flex flex-wrap items-center gap-3 border-b px-4 py-3 last:border-b-0">
            <Badge variant="outline">{t(`inbox.doc.${item.doc}`)}</Badge>
            <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-center gap-2">
                    <span className="font-medium">{item.label}</span>
                    {!waiting && (
                        <Badge variant="secondary">
                            {t(`inbox.action.${actionKey}`)}
                        </Badge>
                    )}
                </div>
                <p className="truncate text-sm text-muted-foreground">
                    {[
                        item.product,
                        waiting && item.detail
                            ? t('inbox.waiting.with', { who: item.detail })
                            : item.detail,
                    ]
                        .filter(Boolean)
                        .join(' · ')}
                </p>
            </div>
            {item.days !== null && (
                <span
                    className={`flex items-center gap-1 text-xs ${overdue ? 'font-medium text-brand' : 'text-muted-foreground'}`}
                    title={overdue ? t('inbox.overdue') : undefined}
                >
                    <Clock className="size-3" />
                    {item.days === 0
                        ? t('inbox.today')
                        : t('inbox.days', { count: item.days })}
                </span>
            )}
            {item.journey_url && (
                <Link
                    href={item.journey_url}
                    className="text-xs text-muted-foreground underline-offset-2 hover:underline"
                >
                    {t('inbox.journey')}
                </Link>
            )}
            <Button asChild size="sm" variant={waiting ? 'outline' : 'default'}>
                <Link href={item.url}>
                    {waiting ? t('inbox.open') : t('inbox.act')}
                    <ArrowRight />
                </Link>
            </Button>
        </li>
    );
}

export default function MyWorkPage({ canCreateTrial, pending }: PageProps) {
    const { t } = useTranslation();
    const [filter, setFilter] = useState<DocKind | 'all'>('all');
    const [showAll, setShowAll] = useState(false);

    const counts = useMemo(() => {
        const out: Record<string, number> = { all: pending.todo.length };

        for (const d of DOCS) {
            out[d] = pending.todo.filter((i) => i.doc === d).length;
        }

        return out;
    }, [pending.todo]);

    const filtered = pending.todo.filter(
        (i) => filter === 'all' || i.doc === filter,
    );
    const visible = showAll ? filtered : filtered.slice(0, PAGE_SIZE);

    return (
        <>
            <Head title={t('inbox.title')} />

            <div className="space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title={t('inbox.title')}
                        description={t('inbox.description')}
                    />
                    {canCreateTrial && (
                        <Button asChild>
                            <Link href={createTrial().url}>
                                <Plus />
                                {t('common.breadcrumb.new_trial')}
                            </Link>
                        </Button>
                    )}
                </div>

                <Card>
                    <CardHeader className="gap-3">
                        <CardTitle className="flex items-center gap-2">
                            {t('inbox.todo.title')}
                            <Badge>{pending.todo.length}</Badge>
                        </CardTitle>
                        <div className="flex flex-wrap gap-2">
                            {(['all', ...DOCS] as const).map((d) =>
                                d === 'all' || counts[d] > 0 ? (
                                    <Button
                                        key={d}
                                        size="sm"
                                        variant={
                                            filter === d ? 'default' : 'outline'
                                        }
                                        onClick={() => {
                                            setFilter(d);
                                            setShowAll(false);
                                        }}
                                    >
                                        {d === 'all'
                                            ? t('inbox.filter.all')
                                            : t(`inbox.doc.${d}`)}{' '}
                                        ({counts[d]})
                                    </Button>
                                ) : null,
                            )}
                        </div>
                    </CardHeader>
                    <CardContent className="p-0">
                        {visible.length === 0 ? (
                            <p className="px-4 pb-6 text-sm text-muted-foreground">
                                {t('inbox.todo.empty')}
                            </p>
                        ) : (
                            <ul>
                                {visible.map((item) => (
                                    <ItemRow key={item.key} item={item} />
                                ))}
                            </ul>
                        )}
                        {filtered.length > PAGE_SIZE && (
                            <div className="border-t p-3">
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => setShowAll((v) => !v)}
                                >
                                    {showAll
                                        ? t('inbox.show_less')
                                        : t('inbox.show_all', {
                                              count: filtered.length,
                                          })}
                                </Button>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {pending.waiting.length > 0 && (
                    <details className="group rounded-xl border bg-card">
                        <summary className="flex cursor-pointer items-center gap-2 px-4 py-3 font-semibold">
                            {t('inbox.waiting.title')}
                            <Badge variant="secondary">
                                {pending.waiting.length}
                            </Badge>
                        </summary>
                        <ul className="border-t">
                            {pending.waiting.map((item) => (
                                <ItemRow key={item.key} item={item} waiting />
                            ))}
                        </ul>
                    </details>
                )}
            </div>
        </>
    );
}
