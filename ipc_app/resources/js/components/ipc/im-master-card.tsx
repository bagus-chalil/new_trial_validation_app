import { BookCheck } from 'lucide-react';

export type ImKeyParameter = {
    section: string;
    code: string | null;
    name: string;
    min: string | null;
    max: string | null;
    unit: string | null;
    specification: string | null;
};

export type ImInfo = {
    available: boolean;
    has_master: boolean;
    effective: {
        number: string;
        revision_no: number;
        effective_from: string | null;
        description: string;
        key_parameters: ImKeyParameter[];
    } | null;
    known: Record<string, { status: string; revision_no: number }>;
};

export type ImCheck = { info: ImInfo; saved_status: string; fg_code: string };

type MatchStatus = 'effective' | 'superseded' | 'not_effective' | 'unknown_number' | 'no_master' | 'unavailable' | 'empty';

/** Same rule as App\Services\CentralMaster\ImDirectory::normalize / match (advisory only). */
export function normalizeIm(value: string | null | undefined): string {
    return (value ?? '').replace(/\s+/g, ' ').trim().toUpperCase();
}

export function matchIm(info: ImInfo, typed: string | null | undefined): MatchStatus {
    const number = normalizeIm(typed);
    if (!info.available) return 'unavailable';
    if (!info.has_master) return 'no_master';
    if (number === '') return 'empty';
    if (info.effective && normalizeIm(info.effective.number) === number) return 'effective';
    const known = info.known[number];
    if (!known) return 'unknown_number';
    if (known.status === 'Superseded') return 'superseded';
    return known.status === 'Effective' ? 'effective' : 'not_effective';
}

const MESSAGES: Record<MatchStatus, { tone: 'ok' | 'warn' | 'info'; text: string }> = {
    effective: { tone: 'ok', text: 'Nomor IM sama dengan IM yang berlaku di master QA.' },
    superseded: { tone: 'warn', text: 'Nomor IM ini revisi lama (sudah diganti). Cek IM terbaru di bawah.' },
    not_effective: { tone: 'warn', text: 'Nomor IM ada di master tetapi belum/tidak berlaku (Draft atau Scheduled).' },
    unknown_number: { tone: 'warn', text: 'Nomor IM tidak ditemukan di master QA untuk FG ini. Cocokkan dengan dokumen.' },
    no_master: { tone: 'info', text: 'Belum ada IM master QA untuk FG ini.' },
    unavailable: { tone: 'info', text: 'Master IM tidak dapat dibaca saat ini.' },
    empty: { tone: 'info', text: 'Isi Nomor IM untuk dicocokkan dengan master QA.' },
};

const TONE_CLASS = {
    ok: 'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200',
    warn: 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200',
    info: 'border-border bg-muted/40 text-muted-foreground',
};

/** Advisory card: the effective IM of the batch's FG (number, revision, release date, key limits) + match of the typed number. Never blocks. */
export function ImMasterCard({ imCheck, typed }: { imCheck: ImCheck; typed: string | null | undefined }) {
    const status = matchIm(imCheck.info, typed);
    const message = MESSAGES[status];
    const effective = imCheck.info.effective;

    return (
        <div className={`flex flex-col gap-1.5 rounded-xl border-[1.5px] px-3.5 py-2.5 text-[12.5px] leading-snug ${TONE_CLASS[message.tone]}`}>
            <div className="flex items-center gap-1.5 font-bold">
                <BookCheck className="size-4 shrink-0" strokeWidth={2.2} />
                IM master QA
            </div>
            <p>{message.text}</p>
            {effective ? (
                <div className="text-foreground/80 flex flex-col gap-1">
                    <p className="font-semibold break-words">
                        {effective.number} <span className="font-normal">· Rev {effective.revision_no}</span>
                        {effective.effective_from ? <span className="font-normal"> · berlaku {effective.effective_from}</span> : null}
                    </p>
                    {effective.key_parameters.length > 0 && (
                        <ul className="list-disc pl-4">
                            {effective.key_parameters.map((p, i) => (
                                <li key={`${p.section}-${p.code ?? i}`}>
                                    {p.name}:{' '}
                                    {p.min !== null || p.max !== null
                                        ? `${p.min ?? '…'} – ${p.max ?? '…'}${p.unit ? ` ${p.unit}` : ''}`
                                        : (p.specification ?? '—')}
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            ) : imCheck.info.has_master ? (
                <p>Belum ada revisi IM yang berlaku untuk {imCheck.fg_code}.</p>
            ) : null}
        </div>
    );
}
