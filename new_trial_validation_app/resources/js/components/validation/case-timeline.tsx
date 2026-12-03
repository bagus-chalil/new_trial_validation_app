import { Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import { journeyResultLabel } from '@/lib/journey';

export type TimelineEvent = {
    kind: string;
    date: string | null;
    title: string;
    detail: string | null;
    status: string | null;
    href: string | null;
};

const DOT: Record<string, string> = {
    assessment: 'bg-sky-500',
    plan: 'bg-indigo-500',
    tooling: 'bg-violet-500',
    trial: 'bg-emerald-500',
    mixing: 'bg-amber-500',
    qco: 'bg-pink-500',
    im: 'bg-teal-500',
    ipc: 'bg-orange-500',
};

const TRIAL_RESULTS = new Set([
    'Pass',
    'Pass with Client Approval',
    'Waiting Client',
    'Fail',
    'Pending',
]);

/** One chronological list across every module of a Case (Tahap 9). */
export function CaseTimeline({ events }: { events: TimelineEvent[] }) {
    const { t, formatDateOnly } = useTranslation();

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('journey.full_timeline.title')}</CardTitle>
                <CardDescription>
                    {t('journey.full_timeline.description')}
                </CardDescription>
            </CardHeader>
            <CardContent>
                {events.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t('journey.full_timeline.empty')}
                    </p>
                ) : (
                    <ol className="space-y-3 border-l pl-4">
                        {events.map((event, index) => (
                            <li
                                key={`${event.kind}-${index}`}
                                className="relative text-sm"
                            >
                                <span
                                    className={`absolute top-1.5 -left-[21px] size-2.5 rounded-full ${DOT[event.kind] ?? 'bg-muted-foreground'}`}
                                />
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="text-xs text-muted-foreground">
                                        {event.date
                                            ? formatDateOnly(event.date)
                                            : '-'}
                                    </span>
                                    <Badge variant="outline">
                                        {t(
                                            `journey.full_timeline.kinds.${event.kind}`,
                                        )}
                                    </Badge>
                                    {event.href ? (
                                        <Link
                                            href={event.href}
                                            className="font-medium text-primary underline-offset-4 hover:underline"
                                        >
                                            {event.title}
                                        </Link>
                                    ) : (
                                        <span className="font-medium">
                                            {event.title}
                                        </span>
                                    )}
                                    {event.status && (
                                        <Badge variant="secondary">
                                            {TRIAL_RESULTS.has(event.status)
                                                ? journeyResultLabel(
                                                      t,
                                                      event.status,
                                                  )
                                                : event.status}
                                        </Badge>
                                    )}
                                </div>
                                {event.detail && (
                                    <div className="text-xs text-muted-foreground">
                                        {event.detail}
                                    </div>
                                )}
                            </li>
                        ))}
                    </ol>
                )}
            </CardContent>
        </Card>
    );
}
