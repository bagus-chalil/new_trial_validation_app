import { useEffect, useRef, useState } from 'react';
import { useTranslation } from '@/hooks/use-translation';

const SPEEDS = [0.5, 0.75, 1, 1.25, 1.5, 2];

/**
 * A native video player with a playback-speed picker under it (0.5x to 2x),
 * like the old Project Tracking media viewer. Handy for slowing down a
 * machine-run clip to see what happens frame by frame.
 */
export function VideoWithSpeed({
    src,
    className,
    autoPlay = false,
}: {
    readonly src: string;
    readonly className?: string;
    readonly autoPlay?: boolean;
}) {
    const { t } = useTranslation();
    const ref = useRef<HTMLVideoElement>(null);
    const [speed, setSpeed] = useState(1);

    useEffect(() => {
        if (ref.current) {
            ref.current.playbackRate = speed;
        }
    }, [speed]);

    return (
        <div className="flex min-h-0 flex-col gap-1">
            <video
                ref={ref}
                src={src}
                controls
                playsInline
                autoPlay={autoPlay}
                preload="metadata"
                className={className}
                onLoadedMetadata={(e) => {
                    e.currentTarget.playbackRate = speed;
                }}
            />
            <label className="flex items-center justify-end gap-2 text-xs text-muted-foreground">
                {t('common.file_preview.speed')}
                <select
                    value={speed}
                    onChange={(e) => setSpeed(Number(e.target.value))}
                    className="rounded border bg-background px-1.5 py-0.5 text-xs text-foreground"
                >
                    {SPEEDS.map((s) => (
                        <option key={s} value={s}>
                            {s === 1
                                ? t('common.file_preview.normal')
                                : `${s}×`}
                        </option>
                    ))}
                </select>
            </label>
        </div>
    );
}
