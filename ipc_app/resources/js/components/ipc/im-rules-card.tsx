import { router } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { useState } from 'react';

export type ImOutcomeRow = {
    rule_key: string;
    label: string;
    outcome: 'pass' | 'fail' | 'review';
    expected: string | null;
    actual: string | null;
    detail: string | null;
    confirmed: boolean;
    confirmed_decision: string | null;
    confirmed_reason: string | null;
    confirmed_by: string | null;
};

export type ImRules = {
    snapshot: { im_number: string; revision_no: number; effective_from: string | null; captured_at: string } | null;
    current: { im_number: string; revision_no: number; effective_from: string | null } | null;
    change_pending: boolean;
    can_decide: boolean;
    outcomes: ImOutcomeRow[];
    events: { event: string; user: string | null; reason: string | null; at: string }[];
};

const BADGE: Record<string, string> = {
    pass: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200',
    fail: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-200',
    review: 'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200',
};
const LABEL: Record<string, string> = { pass: 'PASS', fail: 'FAIL', review: 'REVIEW' };

function ReasonForm({ url, options, submitLabel }: { url: string; options: { value: string; label: string }[]; submitLabel: string }) {
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);
    const send = (decision: string) => {
        if (!reason.trim()) return;
        setBusy(true);
        router.post(url, { decision, reason }, { preserveScroll: true, onFinish: () => setBusy(false), onSuccess: () => setReason('') });
    };

    return (
        <div className="mt-2 flex flex-col gap-1.5">
            <input
                className="border-border bg-background min-h-[38px] rounded-lg border px-2.5 text-[12.5px]"
                placeholder="Alasan (wajib)"
                value={reason}
                maxLength={1000}
                onChange={(e) => setReason(e.target.value)}
            />
            <div className="flex flex-wrap gap-1.5">
                {options.map((o) => (
                    <button
                        key={o.value}
                        type="button"
                        disabled={busy || !reason.trim()}
                        onClick={() => send(o.value)}
                        className="border-border bg-card rounded-lg border px-3 py-1.5 text-[12px] font-bold disabled:opacity-50"
                        title={submitLabel}
                    >
                        {o.label}
                    </button>
                ))}
            </div>
        </div>
    );
}

/** IM rules pinned to this batch + PASS/FAIL/REVIEW outcomes. Advisory only: QC (Approver L1 / Admin) can confirm, QA decides when the IM changed. */
export function ImRulesCard({ batchId, rules }: { batchId: number; rules: ImRules | null | undefined }) {
    if (!rules?.snapshot) return null;

    return (
        <div className="border-border-soft bg-card flex flex-col gap-3 rounded-3xl border p-5 shadow-sm">
            <div className="flex items-center gap-2 text-[13.5px] font-bold">
                <ShieldCheck className="size-4" strokeWidth={2.2} />
                Aturan IM batch ini
            </div>
            <p className="text-muted-foreground text-[12.5px] break-words">
                Disematkan: <span className="text-foreground font-semibold">{rules.snapshot.im_number}</span> · Rev {rules.snapshot.revision_no}
                {rules.snapshot.effective_from ? ` · berlaku ${rules.snapshot.effective_from}` : ''}
            </p>

            {rules.change_pending && rules.current && (
                <div className="rounded-xl border-[1.5px] border-amber-300 bg-amber-50 px-3.5 py-2.5 text-[12.5px] text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">
                    <p className="font-bold">IM berubah di tengah batch</p>
                    <p>
                        IM efektif sekarang: {rules.current.im_number} · Rev {rules.current.revision_no}. Batch masih memakai Rev{' '}
                        {rules.snapshot.revision_no}.
                    </p>
                    {rules.can_decide ? (
                        <ReasonForm
                            url={`/batches/${batchId}/im-disposition`}
                            submitLabel="Keputusan QA"
                            options={[
                                { value: 'keep', label: `Tetap Rev ${rules.snapshot.revision_no}` },
                                { value: 'switch', label: `Pindah ke Rev ${rules.current.revision_no}` },
                            ]}
                        />
                    ) : (
                        <p className="mt-1">Menunggu keputusan QA (Approver L1 / Admin).</p>
                    )}
                </div>
            )}

            <div className="flex flex-col gap-2">
                {rules.outcomes.map((o) => (
                    <div key={o.rule_key} className="border-border rounded-xl border px-3.5 py-2.5 text-[12.5px]">
                        <div className="flex items-center justify-between gap-2">
                            <span className="font-semibold">{o.label}</span>
                            <span className={`rounded-full px-2.5 py-0.5 text-[11px] font-bold ${BADGE[o.outcome]}`}>{LABEL[o.outcome]}</span>
                        </div>
                        <p className="text-muted-foreground mt-0.5">
                            {o.expected ? `Batas: ${o.expected}` : null}
                            {o.expected && o.actual ? ' · ' : null}
                            {o.actual ? `Aktual: ${o.actual}` : null}
                        </p>
                        {o.detail && <p className="text-muted-foreground">{o.detail}</p>}
                        {o.confirmed ? (
                            <p className="mt-1 font-semibold">
                                Dikonfirmasi {o.confirmed_decision === 'pass' ? 'PASS' : 'FAIL'} oleh {o.confirmed_by ?? '—'}: {o.confirmed_reason}
                            </p>
                        ) : (
                            o.outcome !== 'pass' &&
                            rules.can_decide && (
                                <ReasonForm
                                    url={`/batches/${batchId}/im-rules/${o.rule_key}/confirm`}
                                    submitLabel="Konfirmasi QC"
                                    options={[
                                        { value: 'pass', label: 'Konfirmasi PASS' },
                                        { value: 'fail', label: 'Konfirmasi FAIL' },
                                    ]}
                                />
                            )
                        )}
                    </div>
                ))}
            </div>
        </div>
    );
}
