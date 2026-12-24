import { usePage } from '@inertiajs/react';
import { Bot, X } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { openBot } from '@/lib/open-bot';

const EXAMPLES = ['my_queue', 'data_types', 'table_search'];

function wasDismissed(key: string): boolean {
    try {
        return window.localStorage.getItem(key) !== null;
    } catch {
        return false;
    }
}

/** Announces the assistant until the user closes it (remembered per account on this browser). */
export function BotReadyBanner() {
    const { t } = useTranslation();
    const { auth } = usePage().props;
    const storageKey = `bot-ready-banner-closed:${auth.user.id}`;
    const [closed, setClosed] = useState(() => wasDismissed(storageKey));

    if (closed) {
        return null;
    }

    function close() {
        setClosed(true);

        try {
            window.localStorage.setItem(storageKey, '1');
        } catch {
            // Storage blocked: the banner stays closed for this page view only.
        }
    }

    return (
        <section
            aria-label={t('ai.title')}
            className="relative flex flex-col gap-4 rounded-xl border border-brand/30 bg-brand/5 p-4 pr-12 sm:flex-row sm:items-center"
        >
            <span className="flex size-11 shrink-0 items-center justify-center rounded-full bg-brand text-white">
                <Bot className="size-6" />
            </span>
            <div className="min-w-0 flex-1 space-y-2">
                <div>
                    <h2 className="font-semibold">{t('ai.banner.title')}</h2>
                    <p className="text-sm text-muted-foreground">
                        {t('ai.banner.body')}
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <span className="text-xs text-muted-foreground">
                        {t('ai.widget.try_asking')}
                    </span>
                    {EXAMPLES.map((key) => {
                        const question = t(`ai.examples.${key}`);

                        return (
                            <button
                                key={key}
                                type="button"
                                onClick={() => openBot(question)}
                                className="rounded-full border bg-background px-3 py-1 text-left text-xs hover:bg-muted"
                            >
                                {question}
                            </button>
                        );
                    })}
                </div>
                <p className="text-xs text-muted-foreground">
                    {t('ai.banner.hint')}
                </p>
            </div>
            <Button
                type="button"
                onClick={() => openBot()}
                className="shrink-0 self-start sm:self-center"
            >
                {t('ai.banner.open')}
            </Button>
            <button
                type="button"
                aria-label={t('ai.banner.close')}
                title={t('ai.banner.close')}
                onClick={close}
                className="absolute top-2 right-2 rounded p-1 text-muted-foreground hover:bg-muted"
            >
                <X className="size-4" />
            </button>
        </section>
    );
}
