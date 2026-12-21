import { Head, Link, router } from '@inertiajs/react';
import { ChevronDown, ChevronRight, Download } from 'lucide-react';
import type { FormEvent } from 'react';
import { Fragment, useState } from 'react';
import ProjectExportController from '@/actions/App/Http/Controllers/ProjectExportController';
import { FilePreviewLink } from '@/components/file-preview-link';
import { FilterBar, FilterSelect } from '@/components/filter-bar';
import Heading from '@/components/heading';
import { PaginationFooter } from '@/components/pagination-footer';
import { SectionTabs } from '@/components/projects/section-tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTranslation } from '@/hooks/use-translation';
import {
    formatMoney,
    quotationStatusClassName,
    quotationStatusLabel,
} from '@/lib/project';
import { show } from '@/routes/projects';
import { index as quotationsIndex } from '@/routes/projects/quotations';
import type { Paginated } from '@/types';

type Quotation = {
    id: number;
    vendor_name: string;
    quotation_no: string;
    amount: number;
    currency: string;
    quotation_date: string | null;
    valid_until: string | null;
    status: string;
    note: string | null;
    link: string;
    file: { name: string; url: string } | null;
};

type ProjectBlock = {
    project_id: number;
    project_name: string;
    project_code: string;
    mixed_currency: boolean;
    lowest: {
        id: number;
        amount: number;
        currency: string;
        vendor_name: string;
    } | null;
    quotations: Quotation[];
};

type Filters = { q: string; status: string; vendor: string };

type PageProps = {
    items: Paginated<ProjectBlock>;
    filters: Filters;
    options: { statuses: string[]; vendors: string[] };
};

export default function ProjectQuotations({
    items,
    filters,
    options,
}: PageProps) {
    const { t, formatDateOnly, intlLocale } = useTranslation();
    const [form, setForm] = useState<Filters>(filters);
    const url = quotationsIndex().url;
    const today = new Date().toISOString().slice(0, 10);
    const filtering = Object.values(filters).some(Boolean);
    // First block open by default; every block open while searching/filtering.
    const [closed, setClosed] = useState<Set<number>>(
        () =>
            new Set(
                filtering ? [] : items.data.slice(1).map((p) => p.project_id),
            ),
    );
    const [notesOpen, setNotesOpen] = useState<Set<number>>(new Set());

    function toggle(set: Set<number>, id: number): Set<number> {
        const next = new Set(set);

        if (next.has(id)) {
            next.delete(id);
        } else {
            next.add(id);
        }

        return next;
    }

    function submit(e: FormEvent) {
        e.preventDefault();
        router.get(url, form, { preserveState: true, replace: true });
    }

    function reset() {
        setForm({ q: '', status: '', vendor: '' });
        router.get(url);
    }

    function setSelect(patch: Partial<Filters>) {
        const next = { ...form, ...patch };
        setForm(next);
        router.get(url, next, { preserveState: true, replace: true });
    }

    return (
        <>
            <Head title={t('projects.quotation.page.head_title')} />

            <div className="space-y-6 p-4">
                <SectionTabs section="finance" active="quotations" />
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        className="space-y-0.5"
                        title={t('projects.quotation.page.title')}
                        description={t('projects.quotation.page.description')}
                    />
                    <div className="flex flex-wrap items-center gap-2">
                        <Button variant="outline" asChild>
                            <a href={ProjectExportController.quotations().url}>
                                <Download />
                                {t('projects.export.quotations')}
                            </a>
                        </Button>
                        <Button variant="outline" asChild>
                            <a
                                href={
                                    ProjectExportController.purchaseOrders().url
                                }
                            >
                                <Download />
                                {t('projects.export.purchase_orders')}
                            </a>
                        </Button>
                    </div>
                </div>

                <FilterBar
                    searchValue={form.q}
                    onSearchChange={(q) => setForm({ ...form, q })}
                    searchPlaceholder={t(
                        'projects.quotation.page.search_placeholder',
                    )}
                    onSubmit={submit}
                    onReset={reset}
                    hasActiveFilters={Object.values(filters).some(Boolean)}
                >
                    <FilterSelect
                        label={t('projects.fields.status')}
                        value={form.status}
                        onChange={(status) => setSelect({ status })}
                        options={options.statuses.map((value) => ({
                            value,
                            label: quotationStatusLabel(t, value),
                        }))}
                    />
                    <FilterSelect
                        label={t('projects.quotation.vendor')}
                        value={form.vendor}
                        onChange={(vendor) => setSelect({ vendor })}
                        options={options.vendors}
                    />
                </FilterBar>

                <div className="space-y-3">
                    {items.data.map((p) => {
                        const open = !closed.has(p.project_id);

                        return (
                            <Card key={p.project_id}>
                                <CardContent className="space-y-3">
                                    <button
                                        type="button"
                                        aria-expanded={open}
                                        onClick={() =>
                                            setClosed(
                                                toggle(closed, p.project_id),
                                            )
                                        }
                                        className="flex w-full flex-wrap items-center justify-between gap-2 text-left"
                                    >
                                        <span className="flex min-w-0 items-center gap-2">
                                            {open ? (
                                                <ChevronDown className="size-4 shrink-0" />
                                            ) : (
                                                <ChevronRight className="size-4 shrink-0" />
                                            )}
                                            <b className="truncate">
                                                {p.project_code &&
                                                    `${p.project_code} · `}
                                                {p.project_name}
                                            </b>
                                            <span className="shrink-0 text-xs text-muted-foreground">
                                                {p.quotations.length}{' '}
                                                {t(
                                                    'projects.quotation.page.item_label',
                                                )}
                                            </span>
                                        </span>
                                        <span className="text-xs text-muted-foreground">
                                            {p.mixed_currency
                                                ? t(
                                                      'projects.quotation.page.mixed_currency',
                                                  )
                                                : p.lowest &&
                                                  t(
                                                      'projects.quotation.page.lowest_summary',
                                                      {
                                                          price: formatMoney(
                                                              p.lowest.amount,
                                                              p.lowest.currency,
                                                              intlLocale,
                                                          ),
                                                          vendor: p.lowest
                                                              .vendor_name,
                                                      },
                                                  )}
                                        </span>
                                    </button>
                                    {open && (
                                        <>
                                            <div className="flex justify-end">
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    <Link
                                                        href={
                                                            show(p.project_id)
                                                                .url
                                                        }
                                                    >
                                                        {t(
                                                            'projects.quotation.page.manage',
                                                        )}
                                                    </Link>
                                                </Button>
                                            </div>
                                            <Table>
                                                <TableHeader>
                                                    <TableRow>
                                                        <TableHead>
                                                            {t(
                                                                'projects.quotation.vendor',
                                                            )}
                                                        </TableHead>
                                                        <TableHead>
                                                            {t(
                                                                'projects.quotation.number',
                                                            )}
                                                        </TableHead>
                                                        <TableHead className="text-right">
                                                            {t(
                                                                'projects.quotation.amount',
                                                            )}
                                                        </TableHead>
                                                        <TableHead>
                                                            {t(
                                                                'projects.quotation.page.received',
                                                            )}
                                                        </TableHead>
                                                        <TableHead>
                                                            {t(
                                                                'projects.quotation.valid_until',
                                                            )}
                                                        </TableHead>
                                                        <TableHead>
                                                            {t(
                                                                'projects.fields.status',
                                                            )}
                                                        </TableHead>
                                                        <TableHead>
                                                            {t(
                                                                'projects.quotation.file',
                                                            )}
                                                        </TableHead>
                                                        <TableHead>
                                                            {t(
                                                                'projects.quotation.note',
                                                            )}
                                                        </TableHead>
                                                    </TableRow>
                                                </TableHeader>
                                                <TableBody>
                                                    {p.quotations.map((q) => {
                                                        const expired =
                                                            !!q.valid_until &&
                                                            q.valid_until <
                                                                today &&
                                                            q.status !==
                                                                'Terpilih' &&
                                                            q.status !==
                                                                'Ditolak';
                                                        const hasNote =
                                                            !!q.note ||
                                                            !!q.link;

                                                        return (
                                                            <Fragment
                                                                key={q.id}
                                                            >
                                                                <TableRow>
                                                                    <TableCell className="font-semibold">
                                                                        {
                                                                            q.vendor_name
                                                                        }
                                                                    </TableCell>
                                                                    <TableCell>
                                                                        {q.quotation_no ||
                                                                            '-'}
                                                                    </TableCell>
                                                                    <TableCell className="text-right whitespace-nowrap tabular-nums">
                                                                        {formatMoney(
                                                                            q.amount,
                                                                            q.currency,
                                                                            intlLocale,
                                                                        )}
                                                                        {p
                                                                            .lowest
                                                                            ?.id ===
                                                                            q.id && (
                                                                            <Badge className="ml-2 bg-emerald-600 text-[10px] text-white">
                                                                                {t(
                                                                                    'projects.quotation.page.badge_lowest',
                                                                                )}
                                                                            </Badge>
                                                                        )}
                                                                    </TableCell>
                                                                    <TableCell>
                                                                        {formatDateOnly(
                                                                            q.quotation_date,
                                                                        )}
                                                                    </TableCell>
                                                                    <TableCell className="whitespace-nowrap">
                                                                        {formatDateOnly(
                                                                            q.valid_until,
                                                                        )}
                                                                        {expired && (
                                                                            <Badge
                                                                                variant="destructive"
                                                                                className="ml-2 text-[10px]"
                                                                            >
                                                                                {t(
                                                                                    'projects.quotation.page.badge_expired',
                                                                                )}
                                                                            </Badge>
                                                                        )}
                                                                    </TableCell>
                                                                    <TableCell>
                                                                        <Badge
                                                                            variant="outline"
                                                                            className={quotationStatusClassName(
                                                                                q.status,
                                                                            )}
                                                                        >
                                                                            {quotationStatusLabel(
                                                                                t,
                                                                                q.status,
                                                                            )}
                                                                        </Badge>
                                                                    </TableCell>
                                                                    <TableCell>
                                                                        {q.file ? (
                                                                            <FilePreviewLink
                                                                                url={
                                                                                    q
                                                                                        .file
                                                                                        .url
                                                                                }
                                                                                fileName={
                                                                                    q
                                                                                        .file
                                                                                        .name
                                                                                }
                                                                                className="rounded-md border px-2 py-1 text-xs font-medium hover:bg-muted"
                                                                            >
                                                                                {t(
                                                                                    'projects.quotation.page.open_file',
                                                                                )}
                                                                            </FilePreviewLink>
                                                                        ) : (
                                                                            <span className="text-muted-foreground">
                                                                                -
                                                                            </span>
                                                                        )}
                                                                    </TableCell>
                                                                    <TableCell>
                                                                        {hasNote ? (
                                                                            <button
                                                                                type="button"
                                                                                onClick={() =>
                                                                                    setNotesOpen(
                                                                                        toggle(
                                                                                            notesOpen,
                                                                                            q.id,
                                                                                        ),
                                                                                    )
                                                                                }
                                                                                className="text-xs font-medium text-red-600 hover:underline"
                                                                            >
                                                                                {notesOpen.has(
                                                                                    q.id,
                                                                                )
                                                                                    ? t(
                                                                                          'projects.quotation.page.notes_hide',
                                                                                      )
                                                                                    : t(
                                                                                          'projects.quotation.page.notes_show',
                                                                                      )}
                                                                            </button>
                                                                        ) : (
                                                                            <span className="text-muted-foreground">
                                                                                -
                                                                            </span>
                                                                        )}
                                                                    </TableCell>
                                                                </TableRow>
                                                                {hasNote &&
                                                                    notesOpen.has(
                                                                        q.id,
                                                                    ) && (
                                                                        <TableRow className="bg-muted/30 hover:bg-muted/30">
                                                                            <TableCell
                                                                                colSpan={
                                                                                    8
                                                                                }
                                                                                className="space-y-1 text-sm"
                                                                            >
                                                                                {q.note && (
                                                                                    <p className="whitespace-pre-line">
                                                                                        {
                                                                                            q.note
                                                                                        }
                                                                                    </p>
                                                                                )}
                                                                                {q.link && (
                                                                                    <a
                                                                                        href={
                                                                                            q.link
                                                                                        }
                                                                                        target="_blank"
                                                                                        rel="noopener noreferrer"
                                                                                        className="text-xs break-all text-sky-700 underline"
                                                                                    >
                                                                                        {
                                                                                            q.link
                                                                                        }
                                                                                    </a>
                                                                                )}
                                                                            </TableCell>
                                                                        </TableRow>
                                                                    )}
                                                            </Fragment>
                                                        );
                                                    })}
                                                </TableBody>
                                            </Table>
                                        </>
                                    )}
                                </CardContent>
                            </Card>
                        );
                    })}
                    {items.data.length === 0 && (
                        <Card>
                            <CardContent className="p-4 text-center text-muted-foreground">
                                {t('projects.quotation.page.empty')}
                            </CardContent>
                        </Card>
                    )}
                    <Card>
                        <CardContent>
                            <PaginationFooter
                                url={url}
                                query={filters}
                                currentPage={items.current_page}
                                lastPage={items.last_page}
                                total={items.total}
                                itemLabel={t(
                                    'projects.quotation.page.item_label',
                                )}
                            />
                        </CardContent>
                    </Card>
                </div>
            </div>
        </>
    );
}
