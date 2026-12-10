import {
    Check,
    ClipboardCheck,
    FileCheck2,
    FlaskConical,
    Gauge,
    Route,
    TrendingUp,
} from 'lucide-react';
import type { ComponentType } from 'react';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';

export type JourneyStage = {
    key: 'journey' | 'pie' | 'trial' | 'im' | 'ipc' | 'surveillance';
    status: 'done' | 'active' | 'action' | 'todo';
    count: number;
    waiting_me?: boolean;
};

const ICONS: Record<
    JourneyStage['key'],
    ComponentType<{ className?: string }>
> = {
    journey: Route,
    pie: ClipboardCheck,
    trial: FlaskConical,
    im: FileCheck2,
    ipc: Gauge,
    surveillance: TrendingUp,
};

const STATUS_STYLE: Record<JourneyStage['status'], string> = {
    done: 'border-emerald-500/60 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    active: 'border-sky-500/60 bg-sky-500/10 text-sky-700 dark:text-sky-300',
    action: 'border-brand bg-brand/10 text-brand',
    todo: 'border-dashed border-muted-foreground/30 bg-muted/30 text-muted-foreground',
};

/**
 * The six Product Journey stages as one pipeline: what is done, what is
 * running and the next thing to do. Read-only, derived from the Case.
 */
export function JourneyStages({ stages }: { stages: JourneyStage[] }) {
    const { t } = useTranslation();

    return (
        <ol className="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
            {stages.map((stage, index) => {
                const Icon = ICONS[stage.key];

                return (
                    <li
                        key={stage.key}
                        className={cn(
                            'relative flex flex-col gap-1.5 rounded-lg border p-3 text-sm transition-colors',
                            STATUS_STYLE[stage.status],
                        )}
                    >
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-semibold opacity-70">
                                {index + 1}
                            </span>
                            {stage.status === 'done' ? (
                                <Check className="size-4" />
                            ) : (
                                <Icon className="size-4" />
                            )}
                        </div>
                        <p className="leading-tight font-semibold">
                            {t(`journey.stages.${stage.key}.name`)}
                        </p>
                        <p className="text-xs opacity-80">
                            {t(`journey.stages.${stage.key}.hint`)}
                        </p>
                        {stage.waiting_me && (
                            <span className="absolute -top-2 right-2 animate-pulse rounded-full bg-brand px-2 py-0.5 text-[10px] font-semibold text-white shadow">
                                {t('risk.waiting.badge')}
                            </span>
                        )}
                        <p className="mt-auto pt-1 text-xs font-medium">
                            {t(`journey.stages.status.${stage.status}`)}
                            {stage.count > 0 && ` · ${stage.count}`}
                        </p>
                    </li>
                );
            })}
        </ol>
    );
}
