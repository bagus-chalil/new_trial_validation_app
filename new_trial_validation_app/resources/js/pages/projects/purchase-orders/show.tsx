import { Head, Link } from '@inertiajs/react';
import {
    ArrowLeft,
    EllipsisVertical,
    ExternalLink,
    FileDown,
    FileText,
    Pencil,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import ProjectPurchaseOrderController from '@/actions/App/Http/Controllers/ProjectPurchaseOrderController';
import cosmaxLogo from '@/assets/cosmax-idn-logo.jpg';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useTranslation } from '@/hooks/use-translation';
import { formatMoney } from '@/lib/project';
import { show as projectShow } from '@/routes/projects';
import {
    edit as poEdit,
    index as poIndex,
    pdf as poPdf,
    word as poWord,
} from '@/routes/projects/purchase-orders';

type Order = {
    id: number;
    po_no: string;
    po_date: string | null;
    vendor_name: string;
    currency: string;
    vendor_address: string;
    attn: string;
    tel: string;
    email: string;
    quotation_no: string;
    subject: string;
    tax_percent: number;
    discount: number;
    discount_type: 'pct' | 'amount';
    terms: string;
    delivery: string;
    lead_time: string;
    note: string;
    ship_name: string;
    ship_address: string;
    ship_tel: string;
    ship_attn: string;
    use_signature: boolean;
    created_by_name: string;
    items: {
        description: string;
        qty: number;
        unit: string;
        unit_price: number;
        due_date: string | null;
    }[];
};

type PoDocument = {
    logo: string | null;
    company: string;
    address: string;
    contact: string;
    doc_code: string;
    title: string;
    billing: string;
    notice: string;
    signers: {
        label: string;
        name: string;
        title: string;
        image: string | null;
    }[];
    labels: Record<string, string>;
    po_date_text: string;
    item_dates: string[];
};

type PageProps = {
    project: { id: number; code: string; name: string; pic_name: string };
    order: Order;
    totals: { sub: number; disc: number; tax: number; total: number };
    documentLanguage: string;
    document: PoDocument;
    canEdit: boolean;
};

function Pair({ label, value }: { label: string; value?: string | null }) {
    if (!value) {
        return null;
    }

    return (
        <div className="flex gap-2 text-[13px]">
            <span className="w-14 shrink-0 text-muted-foreground">{label}</span>
            <span className="min-w-0 break-words whitespace-pre-line">
                : {value}
            </span>
        </div>
    );
}

export default function PurchaseOrderShow({
    project,
    order,
    totals,
    documentLanguage,
    document: doc,
    canEdit,
}: PageProps) {
    const { t, intlLocale } = useTranslation();
    const [confirmDelete, setConfirmDelete] = useState(false);
    const lb = doc.labels;
    const money = (n: number) => formatMoney(n, order.currency, intlLocale);
    const num = (n: number) =>
        new Intl.NumberFormat(intlLocale, {
            maximumFractionDigits: 2,
        }).format(n);

    const infoRows = [
        [lb.pay, order.terms],
        [lb.lead, order.lead_time],
        [lb.deliv, order.delivery],
    ].filter(([, v]) => v);
    const billing = doc.billing.trim().split(/\r?\n/);
    const noticeParas = doc.notice
        .split(/\r?\n\s*\r?\n/)
        .map((p) => p.trim())
        .filter(Boolean);

    return (
        <>
            <Head title={order.po_no} />

            <div className="mx-auto max-w-4xl space-y-4 p-4">
                {/* Toolbar: one primary action, everything else in a menu */}
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <Button variant="ghost" size="sm" asChild>
                        <Link href={poIndex()}>
                            <ArrowLeft />
                            {t('purchase_orders.back')}
                        </Link>
                    </Button>

                    <div className="flex items-center gap-2">
                        <Badge variant="secondary" className="font-normal">
                            {documentLanguage.toUpperCase()}
                        </Badge>
                        <Button size="sm" asChild>
                            <a
                                href={poPdf(order.id).url}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <FileDown />
                                {t('purchase_orders.print_pdf')}
                            </a>
                        </Button>
                        <Button size="sm" variant="outline" asChild>
                            <a href={poWord(order.id).url}>
                                <FileText />
                                {t('purchase_orders.download_word')}
                            </a>
                        </Button>
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button
                                    variant="outline"
                                    size="icon"
                                    className="size-8"
                                    aria-label="Menu"
                                >
                                    <EllipsisVertical />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                                <DropdownMenuItem asChild>
                                    <Link href={projectShow(project.id)}>
                                        <ExternalLink />
                                        {project.code || project.name}
                                    </Link>
                                </DropdownMenuItem>
                                {canEdit && (
                                    <>
                                        <DropdownMenuItem asChild>
                                            <Link href={poEdit(order.id)}>
                                                <Pencil />
                                                {t('purchase_orders.edit')}
                                            </Link>
                                        </DropdownMenuItem>
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem
                                            variant="destructive"
                                            onSelect={() =>
                                                setConfirmDelete(true)
                                            }
                                        >
                                            <Trash2 />
                                            {t('purchase_orders.delete')}
                                        </DropdownMenuItem>
                                    </>
                                )}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                </div>

                {canEdit && (
                    <ConfirmDialog
                        open={confirmDelete}
                        onOpenChange={setConfirmDelete}
                        title={t('purchase_orders.show.delete_title')}
                        description={t(
                            'purchase_orders.show.delete_description',
                            { no: order.po_no },
                        )}
                        confirmLabel={t('purchase_orders.delete')}
                        confirmVariant="destructive"
                        formProps={ProjectPurchaseOrderController.destroy.form(
                            order.id,
                        )}
                    />
                )}

                {/* The PO itself, laid out like the printed document */}
                <article className="overflow-hidden rounded-xl border bg-white text-neutral-900 shadow-sm">
                    <div className="space-y-5 p-6 sm:p-10">
                        <header className="flex flex-wrap items-start justify-between gap-6">
                            <div className="space-y-1">
                                <img
                                    src={doc.logo ?? cosmaxLogo}
                                    alt={doc.company}
                                    className="h-14 w-auto max-w-56 object-contain"
                                />
                                <div className="text-sm font-bold">
                                    {doc.company}
                                </div>
                                <div className="text-xs leading-snug whitespace-pre-line text-neutral-600">
                                    {doc.address}
                                    {doc.contact ? `\n${doc.contact}` : ''}
                                </div>
                            </div>
                            <div className="min-w-52 space-y-2 sm:text-right">
                                <div className="text-[11px] text-neutral-500">
                                    {doc.doc_code}
                                </div>
                                <h1 className="text-xl font-bold tracking-wide">
                                    {doc.title}
                                </h1>
                                <div className="space-y-0.5 pt-2 text-sm sm:ml-auto sm:w-fit sm:text-left">
                                    <div className="flex gap-3">
                                        <span className="w-20 text-neutral-500">
                                            {lb.po}
                                        </span>
                                        <span className="font-semibold">
                                            : {order.po_no}
                                        </span>
                                    </div>
                                    <div className="flex gap-3">
                                        <span className="w-20 text-neutral-500">
                                            {lb.date}
                                        </span>
                                        <span>: {doc.po_date_text || '-'}</span>
                                    </div>
                                </div>
                            </div>
                        </header>

                        <section className="grid divide-y rounded-lg border sm:grid-cols-2 sm:divide-x sm:divide-y-0">
                            <div className="space-y-1 p-4">
                                <div className="text-[11px] font-bold tracking-wider text-neutral-500">
                                    {lb.to}
                                </div>
                                <div className="text-sm font-bold">
                                    {order.vendor_name}
                                </div>
                                <div className="text-[13px] whitespace-pre-line">
                                    {order.vendor_address}
                                </div>
                                <div className="pt-1">
                                    <Pair label={lb.tel} value={order.tel} />
                                    <Pair label={lb.attn} value={order.attn} />
                                    <Pair
                                        label={lb.email}
                                        value={order.email}
                                    />
                                </div>
                            </div>
                            <div className="space-y-1 p-4">
                                <div className="text-[11px] font-bold tracking-wider text-neutral-500">
                                    {lb.ship}
                                </div>
                                <div className="text-sm font-bold">
                                    {order.ship_name}
                                </div>
                                <div className="text-[13px] whitespace-pre-line">
                                    {order.ship_address}
                                </div>
                                <div className="pt-1">
                                    <Pair
                                        label={lb.tel}
                                        value={order.ship_tel}
                                    />
                                    <Pair
                                        label={lb.attn}
                                        value={order.ship_attn}
                                    />
                                </div>
                            </div>
                        </section>

                        {order.subject && (
                            <p className="text-sm">
                                <span className="text-neutral-500">
                                    {t('purchase_orders.fields.subject')}:
                                </span>{' '}
                                <span className="font-medium">
                                    {order.subject}
                                </span>
                                {order.quotation_no && (
                                    <span className="text-neutral-500">
                                        {' '}
                                        · {order.quotation_no}
                                    </span>
                                )}
                            </p>
                        )}

                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full min-w-[640px] border-collapse text-[13px]">
                                <thead>
                                    <tr className="bg-neutral-50 text-[11px] font-semibold tracking-wide text-neutral-600 uppercase">
                                        <th className="w-10 px-2 py-2 text-center">
                                            {lb.no}
                                        </th>
                                        <th className="px-2 py-2 text-left">
                                            {lb.desc}
                                        </th>
                                        <th className="w-14 px-2 py-2 text-center">
                                            {lb.qty}
                                        </th>
                                        <th className="w-16 px-2 py-2 text-center">
                                            {lb.unit}
                                        </th>
                                        <th className="w-24 px-2 py-2 text-center">
                                            {lb.due}
                                        </th>
                                        <th className="w-28 px-2 py-2 text-right">
                                            {lb.price}
                                            <div className="font-normal">
                                                {order.currency}
                                            </div>
                                        </th>
                                        <th className="w-32 px-2 py-2 text-right">
                                            {lb.total}
                                            <div className="font-normal">
                                                {order.currency}
                                            </div>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="[&_td]:border-t [&_td]:px-2 [&_td]:py-2">
                                    {order.items.map((item, i) => (
                                        <tr key={i} className="align-top">
                                            <td className="text-center text-neutral-500">
                                                {i + 1}
                                            </td>
                                            <td className="whitespace-pre-line">
                                                {item.description}
                                            </td>
                                            <td className="text-center">
                                                {num(item.qty)}
                                            </td>
                                            <td className="text-center">
                                                {item.unit}
                                            </td>
                                            <td className="text-center whitespace-nowrap">
                                                {doc.item_dates[i] || ''}
                                            </td>
                                            <td className="text-right tabular-nums">
                                                {num(item.unit_price)}
                                            </td>
                                            <td className="text-right tabular-nums">
                                                {num(
                                                    item.qty * item.unit_price,
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                                <tfoot className="[&_td]:px-2 [&_td]:py-1.5">
                                    <tr className="border-t">
                                        <td colSpan={5} />
                                        <td className="text-right text-neutral-600">
                                            {lb.sub}
                                        </td>
                                        <td className="text-right tabular-nums">
                                            {num(totals.sub)}
                                        </td>
                                    </tr>
                                    {totals.disc > 0 && (
                                        <tr>
                                            <td colSpan={5} />
                                            <td className="text-right text-neutral-600">
                                                {lb.disc}
                                                {order.discount_type === 'pct'
                                                    ? ` ${order.discount}%`
                                                    : ''}
                                            </td>
                                            <td className="text-right tabular-nums">
                                                -{num(totals.disc)}
                                            </td>
                                        </tr>
                                    )}
                                    {order.tax_percent > 0 && (
                                        <tr>
                                            <td colSpan={5} />
                                            <td className="text-right text-neutral-600">
                                                {lb.tax} {order.tax_percent}%
                                            </td>
                                            <td className="text-right tabular-nums">
                                                {num(totals.tax)}
                                            </td>
                                        </tr>
                                    )}
                                    <tr className="bg-neutral-50 font-bold">
                                        <td colSpan={5} />
                                        <td className="text-right whitespace-nowrap">
                                            {lb.grand}
                                        </td>
                                        <td
                                            className="text-right tabular-nums"
                                            title={money(totals.total)}
                                        >
                                            {num(totals.total)}
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>

                        {infoRows.length > 0 && (
                            <dl className="space-y-0.5 text-[13px] font-semibold">
                                {infoRows.map(([k, v]) => (
                                    <div key={k} className="flex gap-3">
                                        <dt className="w-36 shrink-0">{k}</dt>
                                        <dd className="whitespace-pre-line">
                                            : {v}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        )}

                        {order.note && (
                            <p className="text-[13px] whitespace-pre-line">
                                {order.note}
                            </p>
                        )}

                        {billing[0]?.trim() && (
                            <div className="text-[13px] leading-relaxed">
                                <div className="font-bold underline">
                                    {billing[0]}
                                </div>
                                {billing.slice(1).map((line, i) => (
                                    <div key={i}>{line}</div>
                                ))}
                            </div>
                        )}

                        {noticeParas.length > 0 && (
                            <div className="space-y-2 text-center text-[12px] font-bold">
                                {noticeParas.map((p, i) => (
                                    <p key={i} className="whitespace-pre-line">
                                        {p}
                                    </p>
                                ))}
                            </div>
                        )}

                        {doc.signers.length > 0 && (
                            <div className="flex flex-wrap justify-end gap-6 pt-2">
                                {doc.signers.map((s, i) => (
                                    <div
                                        key={i}
                                        className="w-44 text-center text-[13px]"
                                    >
                                        <div>{s.label}</div>
                                        <div className="flex h-16 items-center justify-center">
                                            {s.image && (
                                                <img
                                                    src={s.image}
                                                    alt=""
                                                    className="max-h-14 max-w-40 object-contain"
                                                />
                                            )}
                                        </div>
                                        <div className="border-t border-neutral-800 pt-0.5 font-bold">
                                            {s.name || ' '}
                                        </div>
                                        <div>{s.title}</div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>

                    <footer className="flex flex-wrap items-center justify-between gap-2 border-t bg-neutral-50 px-6 py-2 text-[11px] text-neutral-500">
                        <span>
                            {t('purchase_orders.fields.created_by')}:{' '}
                            {order.created_by_name || '-'}
                        </span>
                        <span>
                            {project.code} · {project.name}
                        </span>
                    </footer>
                </article>
            </div>
        </>
    );
}
