import { Head, Link } from '@inertiajs/react';
import { ArrowRight, Clock, Plus } from 'lucide-react';
import { useMemo, useState } from 'react';
import Heading from '@/components/heading';
import { ProjectTrackerWork } from '@/components/projects/project-tracker-work';
import type { ProjectWork } from '@/components/projects/project-tracker-work';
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
    projectWork: ProjectWork;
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

// Actions where the user decides on someone else's work (approve / review /
// sign off). Everything else is the user's own work to do or continue.
const APPROVAL_ACTIONS = [
    'review',
    'approve',
    'decide',
    'acknowledge',
    'confirm',
    'sign_production',
];
type Mode = 'work' | 'approval';

// Same three areas as the Dashboard tabs.
type Area = 'fillpack' | 'mixing' | 'project';
const AREAS: Area[] = ['fillpack', 'mixing', 'project'];
const AREA_OF: Record<DocKind, Area> = {
    trial: 'fillpack',
    risk: 'fillpack',
    line: 'fillpack',
    im: 'fillpack',
    plan: 'fillpack',
    delete: 'fillpack',
    mixing: 'mixing',
    project: 'project',
    tooling: 'project',
    improvement: 'project',
};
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

export default function MyWorkPage({
    canCreateTrial,
    pending,
    projectWork,
}: PageProps) {
    const { t } = useTranslation();
    const [filter, setFilter] = useState<DocKind | 'all'>('all');
    const [showAll, setShowAll] = useState(false);

    const isApproval = (i: PendingItem) => APPROVAL_ACTIONS.includes(i.action);
    const modeCounts = {
        work: pending.todo.filter((i) => !isApproval(i)).length,
        approval: pending.todo.filter(isApproval).length,
    };
    // Approvals block other people, so they come first when there are any.
    const [mode, setMode] = useState<Mode>(
        modeCounts.approval > 0 ? 'approval' : 'work',
    );
    const inMode = (i: PendingItem) => isApproval(i) === (mode === 'approval');

    const areaCounts = useMemo(() => {
        const out: Record<Area, number> = {
            fillpack: 0,
            mixing: 0,
            project: 0,
        };

        for (const i of pending.todo.filter(inMode)) {
            out[AREA_OF[i.doc]]++;
        }

        return out;
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [pending.todo, mode]);

    const [area, setArea] = useState<Area>(
        AREAS.find((a) => areaCounts[a] > 0) ?? 'fillpack',
    );

    const todo = pending.todo
        .filter(inMode)
        .filter((i) => AREA_OF[i.doc] === area);
    const waiting =
        mode === 'work'
            ? pending.waiting.filter((i) => AREA_OF[i.doc] === area)
            : [];

    const counts = useMemo(() => {
        const out: Record<string, number> = { all: todo.length };

        for (const d of DOCS) {
            out[d] = todo.filter((i) => i.doc === d).length;
        }

        return out;
    }, [todo]);

    const filtered = todo.filter((i) => filter === 'all' || i.doc === filter);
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

                {modeCounts.work > 0 && modeCounts.approval > 0 && (
                    <div className="inline-flex rounded-lg border bg-muted p-1">
                        {(['approval', 'work'] as const).map((m) => (
                            <Button
                                key={m}
                                size="sm"
                                variant={mode === m ? 'default' : 'ghost'}
                                onClick={() => {
                                    setMode(m);
                                    setArea(
                                        AREAS.find((a) =>
                                            pending.todo.some(
                                                (i) =>
                                                    isApproval(i) ===
                                                        (m === 'approval') &&
                                                    AREA_OF[i.doc] === a,
                                            ),
                                        ) ?? 'fillpack',
                                    );
                                    setFilter('all');
                                    setShowAll(false);
                                }}
                            >
                                {t(`inbox.mode.${m}`)}
                                <Badge
                                    variant={
                                        mode === m ? 'secondary' : 'outline'
                                    }
                                >
                                    {modeCounts[m]}
                                </Badge>
                            </Button>
                        ))}
                    </div>
                )}

                <div className="flex flex-wrap gap-2">
                    {AREAS.map((a) => (
                        <Button
                            key={a}
                            variant={area === a ? 'default' : 'outline'}
                            onClick={() => {
                                setArea(a);
                                setFilter('all');
                                setShowAll(false);
                            }}
                        >
                            {t(`dashboard.tabs.${a}`)}
                            <Badge
                                variant={area === a ? 'secondary' : 'outline'}
                            >
                                {areaCounts[a]}
                            </Badge>
                        </Button>
                    ))}
                </div>

                {area === 'project' ? (
                    <ProjectTrackerWork work={projectWork} mode={mode} />
                ) : (
                    <>
                        <Card>
                            <CardHeader className="gap-3">
                                <CardTitle className="flex items-center gap-2">
                                    {t(`inbox.mode.${mode}_title`)}
                                    <Badge>{todo.length}</Badge>
                                </CardTitle>
                                <div className="flex flex-wrap gap-2">
                                    {(['all', ...DOCS] as const).map((d) =>
                                        d === 'all' || counts[d] > 0 ? (
                                            <Button
                                                key={d}
                                                size="sm"
                                                variant={
                                                    filter === d
                                                        ? 'default'
                                                        : 'outline'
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
                                            <ItemRow
                                                key={item.key}
                                                item={item}
                                            />
                                        ))}
                                    </ul>
                                )}
                                {filtered.length > PAGE_SIZE && (
                                    <div className="border-t p-3">
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() =>
                                                setShowAll((v) => !v)
                                            }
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

                        {waiting.length > 0 && (
                            <details className="group rounded-xl border bg-card">
                                <summary className="flex cursor-pointer items-center gap-2 px-4 py-3 font-semibold">
                                    {t('inbox.waiting.title')}
                                    <Badge variant="secondary">
                                        {waiting.length}
                                    </Badge>
                                </summary>
                                <ul className="border-t">
                                    {waiting.map((item) => (
                                        <ItemRow
                                            key={item.key}
                                            item={item}
                                            waiting
                                        />
                                    ))}
                                </ul>
                            </details>
                        )}
                    </>
                )}
            </div>
        </>
    );
}
