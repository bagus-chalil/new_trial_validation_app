import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { useTranslation } from '@/hooks/use-translation';

type RelatedCase = { id: number; no: string; tier: string };

type DraftResponse = {
    ok?: boolean;
    text?: string;
    error?: string;
    draft_id?: number;
    none?: boolean;
    cases?: RelatedCase[];
};

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}

async function postJson(url: string, body?: unknown): Promise<Response> {
    return fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: body === undefined ? undefined : JSON.stringify(body),
    });
}

/**
 * One AI suggestion box: a button that asks the server for advice text, shows it with a "not a decision"
 * hint and collects a thumbs up/down (+ short correction on thumbs down). Nothing is saved or linked from
 * here besides the rating. Labels come from `${i18nPrefix}.*` (button, busy, label, hint, network, rate_q,
 * rate_thanks, correction_placeholder, rate_send; optional related + tier.* when the answer lists cases).
 */
export function AiDraftBox({
    runUrl,
    rateUrl,
    i18nPrefix,
}: {
    runUrl: string;
    rateUrl: (draftId: number) => string;
    i18nPrefix: string;
}) {
    const { t } = useTranslation();
    const [state, setState] = useState<{
        loading: boolean;
        text?: string;
        error?: string;
        draftId?: number;
        none?: boolean;
        cases?: RelatedCase[];
    }>({ loading: false });
    const [rated, setRated] = useState<number | null>(null);
    const [correcting, setCorrecting] = useState(false);
    const [correction, setCorrection] = useState('');

    async function rate(rating: 1 | -1, note?: string) {
        if (!state.draftId) {
            return;
        }

        setRated(rating);
        setCorrecting(false);

        await postJson(rateUrl(state.draftId), {
            rating,
            correction: note ?? null,
        }).catch(() => undefined);
    }

    async function run() {
        setState({ loading: true });
        setRated(null);
        setCorrecting(false);
        setCorrection('');

        try {
            const response = await postJson(runUrl);
            const data = (await response
                .json()
                .catch(() => ({}))) as DraftResponse;

            setState(
                data.ok && data.text
                    ? {
                          loading: false,
                          text: data.text,
                          draftId: data.draft_id,
                          none: data.none,
                          cases: data.cases,
                      }
                    : {
                          loading: false,
                          error: data.error ?? t('insight.errors.failed'),
                      },
            );
        } catch {
            setState({ loading: false, error: t(`${i18nPrefix}.network`) });
        }
    }

    return (
        <div className="space-y-2">
            <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={state.loading}
                onClick={run}
            >
                {state.loading
                    ? t(`${i18nPrefix}.busy`)
                    : t(`${i18nPrefix}.button`)}
            </Button>
            {state.loading && (
                <p className="text-xs text-muted-foreground">
                    {t('insight.wait_hint')}
                </p>
            )}
            {state.error && (
                <p className="text-xs text-destructive">{state.error}</p>
            )}
            {state.text && state.none && (
                <p className="text-xs text-muted-foreground">{state.text}</p>
            )}
            {state.text && !state.none && (
                <div className="space-y-1 rounded-md border border-dashed bg-muted/30 p-3">
                    <div className="text-xs font-medium text-muted-foreground">
                        {t(`${i18nPrefix}.label`)}
                    </div>
                    <p className="text-sm whitespace-pre-line">{state.text}</p>
                    {state.cases && state.cases.length > 0 && (
                        <p className="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground">
                            <span>{t(`${i18nPrefix}.related`)}:</span>
                            {state.cases.map((c) => (
                                <a
                                    key={c.id}
                                    href={`/journey/${c.id}`}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="underline underline-offset-2 hover:text-foreground"
                                >
                                    {c.no} ({t(`${i18nPrefix}.tier.${c.tier}`)})
                                </a>
                            ))}
                        </p>
                    )}
                    <p className="text-xs text-muted-foreground">
                        {t(`${i18nPrefix}.hint`)}
                    </p>
                    {state.draftId && (
                        <div className="space-y-2 pt-1">
                            {rated === null ? (
                                <div className="flex items-center gap-2 text-xs text-muted-foreground">
                                    <span>{t(`${i18nPrefix}.rate_q`)}</span>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() => rate(1)}
                                    >
                                        👍
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() => setCorrecting(true)}
                                    >
                                        👎
                                    </Button>
                                </div>
                            ) : (
                                <p className="text-xs text-muted-foreground">
                                    {t(`${i18nPrefix}.rate_thanks`)}
                                </p>
                            )}
                            {correcting && (
                                <div className="space-y-2">
                                    <Textarea
                                        value={correction}
                                        maxLength={1000}
                                        placeholder={t(
                                            `${i18nPrefix}.correction_placeholder`,
                                        )}
                                        onChange={(e) =>
                                            setCorrection(e.target.value)
                                        }
                                    />
                                    <Button
                                        type="button"
                                        size="sm"
                                        onClick={() => rate(-1, correction)}
                                    >
                                        {t(`${i18nPrefix}.rate_send`)}
                                    </Button>
                                </div>
                            )}
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}
