import { useEffect, useState } from 'react';
import ValidationCaseToolingController from '@/actions/App/Http/Controllers/ValidationCaseToolingController';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useTranslation } from '@/hooks/use-translation';

type Preview = {
    id: number;
    npd_no: string;
    product_name: string;
    client: string;
    brand: string | null;
    packaging_type: string;
    quantity_po: string;
    recommended_machine: string;
    risk_level: string;
    status: string;
    requested_by: string;
    request_date: string | null;
    due_date: string | null;
    is_critical: boolean;
    need_invest: string;
    need_invest_note: string | null;
    production_note: string | null;
    items: { tool: string; actual: string; status: string }[];
    approvals: {
        role: string;
        approved: boolean;
        signer: string;
        date: string | null;
    }[];
    linked_case_id: number | null;
    linked_here: boolean;
    url: string;
};

function Row({ label, value }: { label: string; value?: string | null }) {
    if (!value) {
        return null;
    }

    return (
        <div className="grid gap-0.5">
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="text-sm">{value}</dd>
        </div>
    );
}

/**
 * Quick look at a Check Tooling from the PIE card: the key fields, tooling
 * rows, Need invest answer and approvals, without leaving the Journey. When
 * the request is not linked yet the user can link it right from here.
 */
export function ToolingPreviewDialog({
    caseId,
    toolingId,
    onClose,
    onLink,
}: {
    caseId: number;
    toolingId: number;
    onClose: () => void;
    onLink?: (id: number) => void;
}) {
    const { t } = useTranslation();
    const [data, setData] = useState<Preview | null>(null);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        let alive = true;

        fetch(
            ValidationCaseToolingController.preview.url({
                case: caseId,
                tooling: toolingId,
            }),
            {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            },
        )
            .then((r) => (r.ok ? r.json() : Promise.reject(r)))
            .then((json: Preview) => alive && setData(json))
            .catch(() => alive && setFailed(true));

        return () => {
            alive = false;
        };
    }, [caseId, toolingId]);

    const invest =
        data?.need_invest === 'YES'
            ? t('risk.tooling_values.NEED INVEST')
            : data?.need_invest === 'NO'
              ? t('risk.tooling_values.NO NEED INVEST')
              : t('risk.fields.tooling_pending');

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>
                        {t('risk.tooling_preview.title')}
                        {data && (
                            <span className="ml-2 text-sm font-normal text-muted-foreground">
                                {data.npd_no}
                            </span>
                        )}
                    </DialogTitle>
                </DialogHeader>

                {failed && (
                    <p className="text-sm text-destructive">
                        {t('risk.tooling_preview.error')}
                    </p>
                )}
                {!data && !failed && (
                    <p className="text-sm text-muted-foreground">
                        {t('risk.tooling_preview.loading')}
                    </p>
                )}

                {data && (
                    <div className="grid gap-4">
                        <div className="flex flex-wrap items-center gap-2">
                            <p className="text-base font-semibold">
                                {data.product_name}
                            </p>
                            <span className="rounded-full bg-muted px-2 py-0.5 text-xs">
                                {data.status}
                            </span>
                            {data.is_critical && (
                                <span className="rounded-full bg-rose-500/15 px-2 py-0.5 text-xs font-semibold text-rose-700 dark:text-rose-300">
                                    {t('risk.tooling_preview.critical')}
                                </span>
                            )}
                            <span className="ml-auto rounded-full bg-background px-3 py-1 text-xs font-semibold ring-1 ring-border">
                                {t('risk.tooling_preview.invest')}: {invest}
                            </span>
                        </div>

                        <dl className="grid gap-3 sm:grid-cols-3">
                            <Row
                                label={t('risk.tooling_preview.client')}
                                value={[data.client, data.brand]
                                    .filter(Boolean)
                                    .join(' · ')}
                            />
                            <Row
                                label={t('risk.tooling_preview.packaging')}
                                value={data.packaging_type}
                            />
                            <Row
                                label={t('risk.tooling_preview.qty')}
                                value={data.quantity_po}
                            />
                            <Row
                                label={t('risk.tooling_preview.machine')}
                                value={data.recommended_machine}
                            />
                            <Row
                                label={t('risk.tooling_preview.risk')}
                                value={data.risk_level}
                            />
                            <Row
                                label={t('risk.tooling_preview.requested')}
                                value={[data.requested_by, data.request_date]
                                    .filter(Boolean)
                                    .join(' · ')}
                            />
                            <Row
                                label={t('risk.tooling_preview.due')}
                                value={data.due_date}
                            />
                            <Row
                                label={t('risk.tooling_preview.invest_note')}
                                value={data.need_invest_note}
                            />
                            <Row
                                label={t('risk.tooling_preview.prod_note')}
                                value={data.production_note}
                            />
                        </dl>

                        <div>
                            <h4 className="mb-1 text-xs font-semibold text-muted-foreground uppercase">
                                {t('risk.tooling_preview.tools')}
                            </h4>
                            {data.items.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    {t('risk.tooling_preview.none')}
                                </p>
                            ) : (
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="text-left text-xs text-muted-foreground">
                                            <th className="py-1">
                                                {t('risk.tooling_preview.tool')}
                                            </th>
                                            <th>
                                                {t(
                                                    'risk.tooling_preview.actual',
                                                )}
                                            </th>
                                            <th>
                                                {t(
                                                    'risk.tooling_preview.status',
                                                )}
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {data.items.map((i, n) => (
                                            <tr key={n} className="border-t">
                                                <td className="py-1">
                                                    {i.tool}
                                                </td>
                                                <td>{i.actual}</td>
                                                <td>{i.status}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            )}
                        </div>

                        {data.approvals.length > 0 && (
                            <div>
                                <h4 className="mb-1 text-xs font-semibold text-muted-foreground uppercase">
                                    {t('risk.tooling_preview.approvals')}
                                </h4>
                                <ul className="flex flex-wrap gap-2 text-xs">
                                    {data.approvals.map((a) => (
                                        <li
                                            key={a.role}
                                            className="rounded-full border px-2.5 py-0.5"
                                        >
                                            {a.role}:{' '}
                                            {a.approved
                                                ? `${t('risk.tooling_preview.signed')}${a.signer ? ` · ${a.signer}` : ''}`
                                                : t(
                                                      'risk.tooling_preview.unsigned',
                                                  )}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    </div>
                )}

                <DialogFooter className="gap-2 sm:justify-between">
                    {data ? (
                        <Button asChild type="button" variant="outline">
                            <a href={data.url}>
                                {t('risk.tooling_preview.open_full')}
                            </a>
                        </Button>
                    ) : (
                        <span />
                    )}
                    {data &&
                        (data.linked_here ? (
                            <span className="self-center text-xs text-muted-foreground">
                                {t('risk.tooling_preview.linked_here')}
                            </span>
                        ) : data.linked_case_id !== null ? (
                            <span className="self-center text-xs text-muted-foreground">
                                {t('risk.tooling_preview.linked_other')}
                            </span>
                        ) : (
                            onLink && (
                                <Button
                                    type="button"
                                    onClick={() => onLink(data.id)}
                                >
                                    {t('risk.tooling_preview.link_here')}
                                </Button>
                            )
                        ))}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
