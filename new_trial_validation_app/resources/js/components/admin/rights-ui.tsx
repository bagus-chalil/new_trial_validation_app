import {
    Check,
    ClipboardCheck,
    Crown,
    Eye,
    Minus,
    PenLine,
    ShieldCheck,
    Stamp,
    UserRound,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';

/** Roles from most to least powerful; a custom role falls back to a plain icon. */
export const ROLE_ICONS: Record<string, LucideIcon> = {
    'Super Admin': Crown,
    Admin: ShieldCheck,
    Manager: Stamp,
    Staff: PenLine,
    Reviewer: ClipboardCheck,
    Viewer: Eye,
};

/**
 * One colour per work team, the same on every tab. The team name is always
 * written next to it, so nobody has to know the colours.
 */
const TEAM_STYLES: Record<string, { dot: string; soft: string }> = {
    PRNI: {
        dot: 'bg-violet-500',
        soft: 'bg-violet-100 text-violet-900 dark:bg-violet-950 dark:text-violet-200',
    },
    RNI: {
        dot: 'bg-emerald-500',
        soft: 'bg-emerald-100 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200',
    },
    PIE: {
        dot: 'bg-sky-500',
        soft: 'bg-sky-100 text-sky-900 dark:bg-sky-950 dark:text-sky-200',
    },
    PROD: {
        dot: 'bg-orange-500',
        soft: 'bg-orange-100 text-orange-900 dark:bg-orange-950 dark:text-orange-200',
    },
    QAC: {
        dot: 'bg-rose-500',
        soft: 'bg-rose-100 text-rose-900 dark:bg-rose-950 dark:text-rose-200',
    },
    PPIC: {
        dot: 'bg-amber-500',
        soft: 'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200',
    },
};

export function TeamDot({ team }: { team: string | null }) {
    return (
        <span
            aria-hidden
            className={cn(
                'size-2 shrink-0 rounded-full',
                (team && TEAM_STYLES[team]?.dot) || 'bg-muted-foreground/30',
            )}
        />
    );
}

export function TeamBadge({
    team,
    faint = false,
}: {
    team: string;
    /** Inherited from a unit above: outlined instead of filled. */
    faint?: boolean;
}) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-xs font-medium',
                faint
                    ? 'border text-muted-foreground'
                    : (TEAM_STYLES[team]?.soft ?? 'bg-muted'),
            )}
        >
            <TeamDot team={team} />
            {team}
        </span>
    );
}

export function RoleLabel({ role }: { role: string }) {
    const Icon = ROLE_ICONS[role] ?? UserRound;

    return (
        <span className="inline-flex items-center gap-1.5 text-sm">
            <Icon aria-hidden className="size-4 text-muted-foreground" />
            {role}
        </span>
    );
}

export function PersonAvatar({
    name,
    team,
    muted = false,
    className,
}: {
    name: string;
    team: string | null;
    muted?: boolean;
    className?: string;
}) {
    const initials = useInitials();

    return (
        <Avatar aria-hidden className={cn(muted && 'opacity-50', className)}>
            <AvatarFallback
                className={cn(
                    'text-xs font-semibold',
                    team && TEAM_STYLES[team]?.soft,
                )}
            >
                {initials(name)}
            </AvatarFallback>
        </Avatar>
    );
}

/** A Viewer only looks; QA (IM numbers) and PPIC (weekly plan) keep their work. */
const VIEWER_TEAMS = ['QAC', 'PPIC'];

/** "What can this person do?" in plain sentences. */
export function RightsSummary({
    role,
    teams,
    reviewTeam,
}: {
    role: string;
    teams: string[];
    reviewTeam: string | null;
}) {
    const { t } = useTranslation();
    const lines: { key: string; ok: boolean; text: string; team?: string }[] =
        [];

    if (ROLE_ICONS[role]) {
        lines.push({
            key: 'role',
            ok: true,
            text: t(`admin.users.role_help.${role}`),
        });
    }

    for (const team of teams) {
        const ok = role !== 'Viewer' || VIEWER_TEAMS.includes(team);
        lines.push({
            key: team,
            ok,
            team,
            text: ok
                ? t(`admin.users.duties.${team}`)
                : t('admin.users.viewer_only', { team }),
        });
    }

    if (teams.length === 0) {
        lines.push({
            key: 'no-team',
            ok: false,
            text: t('admin.users.cannot_team'),
        });
    }

    lines.push({
        key: 'review',
        ok: reviewTeam !== null,
        text: reviewTeam
            ? t('admin.users.can_review', { team: reviewTeam })
            : t('admin.users.cannot_review'),
    });

    return (
        <ul className="space-y-2.5">
            {lines.map((line) => (
                <li
                    key={`${line.key}-${line.text}`}
                    className="flex animate-in gap-2.5 text-sm duration-300 fade-in slide-in-from-left-1 motion-reduce:animate-none"
                >
                    <span
                        aria-hidden
                        className={cn(
                            'mt-0.5 flex size-4 shrink-0 items-center justify-center rounded-full',
                            line.ok
                                ? 'bg-emerald-600 text-white'
                                : 'bg-muted text-muted-foreground',
                        )}
                    >
                        {line.ok ? (
                            <Check className="size-3" />
                        ) : (
                            <Minus className="size-3" />
                        )}
                    </span>
                    <span className={cn(!line.ok && 'text-muted-foreground')}>
                        {line.team && line.ok && (
                            <span className="mr-1.5 align-middle">
                                <TeamBadge team={line.team} />
                            </span>
                        )}
                        {line.text}
                    </span>
                </li>
            ))}
        </ul>
    );
}
