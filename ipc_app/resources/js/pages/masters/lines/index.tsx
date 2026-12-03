import InputError from '@/components/input-error';
import { MasterSearchBar } from '@/components/ipc/master-search-bar';
import { PaginationFooter } from '@/components/ipc/pagination-footer';
import { ShareLinkDialog, type ShareLinkInfo } from '@/components/ipc/share-link-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { IpcShell } from '@/layouts/ipc-shell';
import { Head, router, useForm } from '@inertiajs/react';
import { ExternalLink, Link2, MapPin, RefreshCw, Share2 } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface MasterLine {
    id: number;
    category: string;
    area: string;
    code: string;
    name: string;
    machine_line_code: string | null;
    is_active: boolean;
    share?: ShareLinkInfo;
}

interface MachineLineOption {
    code: string;
    name: string;
    category: string;
    area: string | null;
    status: string;
}

interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    current_page: number;
    last_page: number;
    total: number;
}

export default function MasterLinesIndex({
    lines,
    filters,
    machineLines,
    masterAvailable,
    unlinkedCount,
    machineMasterUrl,
}: {
    lines: Paginated<MasterLine>;
    filters: { q?: string };
    machineLines: MachineLineOption[];
    masterAvailable: boolean;
    unlinkedCount: number;
    machineMasterUrl: string | null;
}) {
    const machineNames = Object.fromEntries(machineLines.map((m) => [m.code, m.name]));
    const [sharing, setSharing] = useState<MasterLine | null>(null);
    const [linking, setLinking] = useState<MasterLine | null>(null);
    const [syncing, setSyncing] = useState(false);
    const { data, setData, patch, processing, errors, reset, clearErrors } = useForm({ machine_line_code: '' });

    const openLink = (line: MasterLine) => {
        clearErrors();
        reset();
        setLinking(line);
    };

    const submitLink: FormEventHandler = (e) => {
        e.preventDefault();
        if (!linking) return;
        patch(route('master-lines.link', linking.id), { preserveScroll: true, onSuccess: () => setLinking(null) });
    };

    const sync = () =>
        router.post(route('master-lines.sync'), {}, { preserveScroll: true, onStart: () => setSyncing(true), onFinish: () => setSyncing(false) });

    return (
        <IpcShell
            title="Master Line"
            subtitle={`${lines.total} line`}
            backHref="/dashboard"
            headerActions={
                <Button type="button" onClick={sync} disabled={syncing || !masterAvailable} className="h-10 gap-1.5 px-3.5 text-[13px]">
                    <RefreshCw className={`size-4 ${syncing ? 'animate-spin' : ''}`} strokeWidth={2.4} />
                    Sinkronkan sekarang
                </Button>
            }
        >
            <Head title="Master Line" />
            <div className="flex flex-1 flex-col gap-4 overflow-y-auto p-5 md:p-6">
                <div className="border-border-soft bg-card rounded-[20px] border p-4 text-[13px] leading-relaxed">
                    <p className="font-semibold">Line dikelola di Master Mesin (aplikasi Trial Validation)</p>
                    <p className="text-muted-foreground mt-1">
                        Tambah atau nonaktifkan line di Master Mesin, lalu isi <span className="font-medium">Dipakai di IPC sebagai</span> (Filling /
                        Fillpack / Packing). Kategori, area, dan status aktif di sini mengikuti Master Mesin: tersinkron otomatis tiap jam, atau tekan
                        Sinkronkan sekarang. Kode, nama line IPC, dan QR yang sudah tercetak tidak berubah.
                    </p>
                    {machineMasterUrl && (
                        <a
                            href={machineMasterUrl}
                            target="_blank"
                            rel="noreferrer"
                            className="text-primary mt-2 inline-flex items-center gap-1 font-semibold hover:underline"
                        >
                            Buka Master Mesin <ExternalLink className="size-3.5" />
                        </a>
                    )}
                    {!masterAvailable && (
                        <p className="mt-2 font-medium text-amber-600">
                            Master Mesin tidak dapat dibaca saat ini. Daftar di bawah tetap bisa dipakai.
                        </p>
                    )}
                    {unlinkedCount > 0 && (
                        <p className="mt-2 font-medium text-amber-600">
                            {unlinkedCount} line belum terhubung ke Master Mesin. Hubungkan lewat tombol tautan agar ikut dikelola di sana.
                        </p>
                    )}
                </div>

                <MasterSearchBar
                    baseUrl={route('master-lines.index')}
                    initialQ={filters.q ?? ''}
                    placeholder="Cari kategori / area / kode / nama..."
                />

                <div className="flex flex-col gap-3">
                    {lines.data.map((line) => (
                        <div key={line.id} className="border-border-soft bg-card flex items-start justify-between gap-3 rounded-[20px] border p-4">
                            <div className="min-w-0 flex-1">
                                <div className="flex items-center gap-2">
                                    <p className="text-[16px] font-bold tracking-tight">{line.code}</p>
                                    <Badge variant={line.is_active ? 'default' : 'secondary'} className="text-[10.5px]">
                                        {line.is_active ? 'Aktif' : 'Nonaktif'}
                                    </Badge>
                                </div>
                                <p className="mt-0.5 truncate text-[14px] font-semibold">{line.name}</p>
                                <div className="text-muted-foreground/70 mt-1 flex items-center gap-1.5 text-[12.5px] font-medium">
                                    <MapPin className="size-3.5" strokeWidth={2} />
                                    {line.category} &middot; {line.area}
                                </div>
                                <p className="text-muted-foreground/70 mt-1 text-[12px] font-medium">
                                    {line.machine_line_code ? (
                                        <>
                                            Master Mesin: <span className="font-mono">{line.machine_line_code}</span>
                                            {machineNames[line.machine_line_code] ? ` · ${machineNames[line.machine_line_code]}` : ''}
                                        </>
                                    ) : (
                                        <span className="text-amber-600">Belum terhubung ke Master Mesin</span>
                                    )}
                                </p>
                            </div>
                            <div className="flex shrink-0 items-center gap-1.5">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    className="size-10"
                                    disabled={!line.share}
                                    title={line.share ? 'Bagikan status line (QR / link)' : 'Line nonaktif: halaman publik tidak aktif'}
                                    aria-label="Bagikan"
                                    onClick={() => setSharing(line)}
                                >
                                    <Share2 className="size-4" />
                                </Button>
                                {!line.machine_line_code && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="icon"
                                        className="size-10"
                                        disabled={!masterAvailable}
                                        title="Hubungkan ke Master Mesin"
                                        aria-label="Hubungkan ke Master Mesin"
                                        onClick={() => openLink(line)}
                                    >
                                        <Link2 className="size-4" />
                                    </Button>
                                )}
                            </div>
                        </div>
                    ))}

                    {lines.data.length === 0 && (
                        <div className="border-border flex flex-col items-center gap-2 rounded-2xl border border-dashed py-12 text-center">
                            <MapPin className="text-muted-foreground/60 size-8" />
                            <p className="text-muted-foreground text-sm">Belum ada line.</p>
                        </div>
                    )}
                </div>

                <PaginationFooter links={lines.links} lastPage={lines.last_page} />
            </div>

            {sharing?.share && (
                <ShareLinkDialog
                    open
                    onOpenChange={(o) => !o && setSharing(null)}
                    title={`Bagikan ${sharing.name}`}
                    description={`Status line ${sharing.code} bisa dibuka tanpa login lewat link atau QR di bawah (produk, batch, FG, dan PIC). Hanya bisa dibuka dari jaringan kantor.`}
                    share={sharing.share}
                />
            )}

            <Dialog open={linking !== null} onOpenChange={(o) => !o && setLinking(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Hubungkan {linking?.code} ke Master Mesin</DialogTitle>
                        <DialogDescription>
                            Setelah terhubung, kategori, area, dan status aktif line ini mengikuti Master Mesin (kode dan nama tetap). Line di Master
                            Mesin perlu diisi &quot;Dipakai di IPC sebagai&quot; agar tetap aktif.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitLink} className="space-y-4">
                        <div className="grid gap-2">
                            <Label htmlFor="machine_line_code">Line di Master Mesin</Label>
                            <select
                                id="machine_line_code"
                                value={data.machine_line_code}
                                onChange={(e) => setData('machine_line_code', e.target.value)}
                                className="border-input bg-background h-10 w-full rounded-md border px-3 text-sm"
                            >
                                <option value="">Pilih line</option>
                                {machineLines.map((m) => (
                                    <option key={m.code} value={m.code}>
                                        {m.code} - {m.name} ({m.category})
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.machine_line_code} />
                        </div>
                        <DialogFooter>
                            <Button type="submit" disabled={processing || !data.machine_line_code}>
                                Hubungkan
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </IpcShell>
    );
}
