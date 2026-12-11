import {
    Check,
    ClipboardList,
    FileCheck2,
    FlaskConical,
    Gauge,
    LayoutDashboard,
    TrendingUp,
} from 'lucide-react';
import type { ComponentType } from 'react';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';

export type StageDetail =
    | { code: 'waiting_trial' | 'ready' | 'waiting_im' | 'none' }
    | { code: 'waiting_ipc' | 'clear' }
    | { code: 'effective' | 'draft'; number: string | null }
    | {
          code: 'runs';
          count: number;
          outcome: 'PASS' | 'REVIEW' | 'FAIL' | null;
          batch: string | null;
      }
    | { code: 'loops'; open: number; improvements: number };

export type StageKey = 'qco' | 'trial' | 'im' | 'ipc' | 'surveillance';

/** The Overview tab sits in front of the five stages; it is not a stage. */
export type TabKey = 'overview' | StageKey;

export const STAGE_KEYS: StageKey[] = [
    'qco',
    'trial',
    'im',
    'ipc',
    'surveillance',
];

export type JourneyStage = {
    key: StageKey;
    status: 'done' | 'active' | 'action' | 'todo';
    count: number;
    waiting_me?: boolean;
    detail?: StageDetail;
};

const ICONS: Record<
    JourneyStage['key'],
    ComponentType<{ className?: string }>
> = {
    qco: ClipboardList,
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

const OUTCOME_STYLE = {
    PASS: 'text-emerald-700 dark:text-emerald-300',
    REVIEW: 'text-amber-700 dark:text-amber-300',
    FAIL: 'text-red-700 dark:text-red-300',
} as const;

function DetailLine({ stage }: { stage: JourneyStage }) {
    const { t } = useTranslation();
    const d = stage.detail;

    if (!d) {
        return null;
    }

    const base = `journey.stages.detail.${stage.key}.${d.code}`;
    const params: Record<string, string | number> = {};

    if ('number' in d) {
        params.number = d.number ?? '';
    }

    if (d.code === 'runs') {
        params.count = d.count;
        params.batch = d.batch ?? '';
    }

    if (d.code === 'loops') {
        params.open = d.open;
        params.improvements = d.improvements;
    }

    const text = t(base, params);

    return (
        <span className="block text-xs leading-snug">
            {text}
            {d.code === 'runs' && d.outcome && (
                <span
                    className={cn(
                        'ml-1 font-semibold',
                        OUTCOME_STYLE[d.outcome],
                    )}
                >
                    · {d.outcome}
                </span>
            )}
        </span>
    );
}

/**
 * The Journey Overview tab plus the five Product Journey stages as clickable
 * tabs (QCO [incl. Formula & NPD Confirmation] -> Trial Validation -> Instruksi Mutu -> IPC -> Quality Surveillance): what is
 * done, what is running and the next thing to do. Without `onSelect` the tabs
 * are only a preview (used while the QCO form that starts the Journey is new).
 */
export function JourneyStages({
    stages,
    active,
    onSelect,
}: {
    stages: JourneyStage[];
    active?: TabKey;
    onSelect?: (key: TabKey) => void;
}) {
    const { t } = useTranslation();
    const doneCount = stages.filter((s) => s.status === 'done').length;
    const overviewSelected = active === 'overview';

    return (
        <ol role="tablist" className="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
            <li className="relative">
                <button
                    type="button"
                    role="tab"
                    aria-selected={overviewSelected}
                    disabled={!onSelect}
                    onClick={() => onSelect?.('overview')}
                    className={cn(
                        'flex h-full w-full flex-col gap-1.5 rounded-lg border bg-card p-3 text-left text-sm transition-all',
                        onSelect && 'cursor-pointer hover:shadow-sm',
                        !onSelect && 'cursor-default opacity-70',
                        overviewSelected &&
                            'ring-2 ring-brand ring-offset-2 ring-offset-background',
                    )}
                >
                    <span className="flex items-center justify-between">
                        <span className="text-xs font-semibold opacity-70">
                            &nbsp;
                        </span>
                        <LayoutDashboard className="size-4" />
                    </span>
                    <span className="leading-tight font-semibold">
                        {t('journey.stages.overview.name')}
                    </span>
                    <span className="text-xs opacity-80">
                        {t('journey.stages.overview.hint')}
                    </span>
                    <span className="mt-auto pt-1 text-xs font-medium">
                        {t('journey.stages.overview.progress', {
                            done: doneCount,
                            total: stages.length,
                        })}
                    </span>
                </button>
            </li>
            {stages.map((stage, index) => {
                const Icon = ICONS[stage.key];
                const selected = active === stage.key;

                return (
                    <li key={stage.key} className="relative">
                        <button
                            type="button"
                            role="tab"
                            aria-selected={selected}
                            disabled={!onSelect}
                            onClick={() => onSelect?.(stage.key)}
                            className={cn(
                                'flex h-full w-full flex-col gap-1.5 rounded-lg border p-3 text-left text-sm transition-all',
                                STATUS_STYLE[stage.status],
                                onSelect && 'cursor-pointer hover:shadow-sm',
                                !onSelect && 'cursor-default opacity-70',
                                selected &&
                                    'ring-2 ring-brand ring-offset-2 ring-offset-background',
                            )}
                        >
                            <span className="flex items-center justify-between">
                                <span className="text-xs font-semibold opacity-70">
                                    {index + 1}
                                </span>
                                {stage.status === 'done' ? (
                                    <Check className="size-4" />
                                ) : (
                                    <Icon className="size-4" />
                                )}
                            </span>
                            <span className="leading-tight font-semibold">
                                {t(`journey.stages.${stage.key}.name`)}
                            </span>
                            <span className="text-xs opacity-80">
                                {t(`journey.stages.${stage.key}.hint`)}
                            </span>
                            <DetailLine stage={stage} />
                            <span className="mt-auto pt-1 text-xs font-medium">
                                {t(`journey.stages.status.${stage.status}`)}
                                {stage.count > 0 && ` · ${stage.count}`}
                            </span>
                        </button>
                        {stage.waiting_me && (
                            <span className="pointer-events-none absolute -top-2 right-2 animate-pulse rounded-full bg-brand px-2 py-0.5 text-[10px] font-semibold text-white shadow">
                                {t('risk.waiting.badge')}
                            </span>
                        )}
                    </li>
                );
            })}
        </ol>
    );
}
