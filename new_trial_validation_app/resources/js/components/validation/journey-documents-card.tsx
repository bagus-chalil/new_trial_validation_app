import { useForm } from '@inertiajs/react';
import { ExternalLink, FileText, Trash2, Upload } from 'lucide-react';
import type { FormEvent } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';

export type JourneyDocumentRow = {
    id: number;
    kind: 'formula' | 'npd';
    form_no: string;
    doc_date: string | null;
    lab_numbers: string[];
    cosmax_pic: string;
    client_pic: string;
    cosmax_signed_at: string | null;
    client_signed_at: string | null;
    notes: string | null;
    file_name: string;
    uploaded_by: string;
    url: string;
};

const KINDS = ['formula', 'npd'] as const;

function UploadForm({
    caseId,
    kind,
}: {
    readonly caseId: number;
    readonly kind: (typeof KINDS)[number];
}) {
    const { t } = useTranslation();
    const form = useForm<{
        kind: string;
        file: File | null;
        doc_date: string;
        lab_numbers: string;
        cosmax_pic: string;
        client_pic: string;
        cosmax_signed_at: string;
        client_signed_at: string;
        notes: string;
    }>({
        kind,
        file: null,
        doc_date: '',
        lab_numbers: '',
        cosmax_pic: '',
        client_pic: '',
        cosmax_signed_at: '',
        client_signed_at: '',
        notes: '',
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        form.post(`/journey/${caseId}/documents`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }

    const text = (
        name: 'doc_date' | 'cosmax_signed_at' | 'client_signed_at',
    ) => (
        <div className="grid gap-1">
            <Label htmlFor={`${kind}-${name}`}>
                {t(`journey.docs.fields.${name}`)}
            </Label>
            <Input
                id={`${kind}-${name}`}
                type="date"
                value={form.data[name]}
                onChange={(e) => form.setData(name, e.target.value)}
            />
            <InputError message={form.errors[name]} />
        </div>
    );

    const plain = (
        name: 'lab_numbers' | 'cosmax_pic' | 'client_pic' | 'notes',
    ) => (
        <div className="grid gap-1">
            <Label htmlFor={`${kind}-${name}`}>
                {t(`journey.docs.fields.${name}`)}
            </Label>
            <Input
                id={`${kind}-${name}`}
                value={form.data[name]}
                onChange={(e) => form.setData(name, e.target.value)}
            />
            <InputError message={form.errors[name]} />
        </div>
    );

    return (
        <form
            onSubmit={submit}
            className="grid gap-3 rounded-lg border border-dashed p-3 sm:grid-cols-2"
        >
            <div className="grid gap-1 sm:col-span-2">
                <Label htmlFor={`${kind}-file`}>
                    {t('journey.docs.fields.file')}
                </Label>
                <Input
                    id={`${kind}-file`}
                    type="file"
                    accept=".pdf,.png,.jpg,.jpeg"
                    onChange={(e) =>
                        form.setData('file', e.target.files?.[0] ?? null)
                    }
                />
                <InputError message={form.errors.file} />
            </div>
            {text('doc_date')}
            {plain('lab_numbers')}
            {plain('cosmax_pic')}
            {plain('client_pic')}
            {text('cosmax_signed_at')}
            {text('client_signed_at')}
            <div className="sm:col-span-2">{plain('notes')}</div>
            <div className="sm:col-span-2">
                <Button
                    type="submit"
                    size="sm"
                    className="gap-1.5"
                    disabled={form.processing || !form.data.file}
                >
                    <Upload className="size-4" />
                    {t('journey.docs.add')}
                </Button>
            </div>
        </form>
    );
}

/**
 * The signed Formula Confirmation and NPD Confirmation that open a Journey:
 * the PDF plus the few data points people look for (date, Lab. No., PICs,
 * who signed when).
 */
export function JourneyDocumentsCard({
    caseId,
    documents,
    canUpload,
}: {
    readonly caseId: number;
    readonly documents: JourneyDocumentRow[];
    readonly canUpload: boolean;
}) {
    const { t } = useTranslation();

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-base">
                    <FileText className="size-4" />
                    {t('journey.docs.title')}
                </CardTitle>
                <p className="text-sm text-muted-foreground">
                    {t('journey.docs.description')}
                </p>
            </CardHeader>
            <CardContent className="grid gap-6 lg:grid-cols-2">
                {KINDS.map((kind) => {
                    const rows = documents.filter((d) => d.kind === kind);

                    return (
                        <div key={kind} className="space-y-3">
                            <h3 className="text-sm font-semibold">
                                {t(`journey.docs.kinds.${kind}`)}
                                <span className="ml-2 text-xs font-normal text-muted-foreground">
                                    {kind === 'formula'
                                        ? 'FR.MKT.038'
                                        : 'FR.MKT.012'}
                                </span>
                            </h3>

                            {rows.length === 0 && (
                                <p className="text-sm text-muted-foreground">
                                    {t('journey.docs.none')}
                                </p>
                            )}

                            {rows.map((d) => (
                                <div
                                    key={d.id}
                                    className="space-y-1.5 rounded-lg border p-3 text-sm"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <a
                                            href={d.url}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="inline-flex items-center gap-1.5 font-medium text-primary underline-offset-4 hover:underline"
                                        >
                                            <ExternalLink className="size-3.5" />
                                            {d.file_name}
                                        </a>
                                        <div className="flex items-center gap-1.5">
                                            <Badge
                                                variant="secondary"
                                                className={
                                                    d.cosmax_signed_at &&
                                                    d.client_signed_at
                                                        ? 'bg-emerald-100 text-emerald-800'
                                                        : 'bg-muted text-muted-foreground'
                                                }
                                            >
                                                {d.cosmax_signed_at &&
                                                d.client_signed_at
                                                    ? t('journey.docs.signed')
                                                    : t(
                                                          'journey.docs.unsigned',
                                                      )}
                                            </Badge>
                                            {canUpload && (
                                                <ConfirmDialog
                                                    trigger={
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="icon"
                                                            aria-label={t(
                                                                'journey.docs.remove',
                                                            )}
                                                        >
                                                            <Trash2 className="size-4" />
                                                        </Button>
                                                    }
                                                    title={t(
                                                        'journey.docs.remove',
                                                    )}
                                                    description={d.file_name}
                                                    confirmLabel={t(
                                                        'journey.docs.remove',
                                                    )}
                                                    confirmVariant="destructive"
                                                    formProps={{
                                                        action: `/journey/${caseId}/documents/${d.id}`,
                                                        method: 'delete',
                                                        options: {
                                                            preserveScroll: true,
                                                        },
                                                    }}
                                                />
                                            )}
                                        </div>
                                    </div>
                                    <dl className="grid grid-cols-2 gap-x-4 gap-y-0.5 text-xs text-muted-foreground">
                                        <dt>
                                            {t('journey.docs.fields.doc_date')}
                                        </dt>
                                        <dd>{d.doc_date ?? '-'}</dd>
                                        <dt>
                                            {t(
                                                'journey.docs.fields.lab_numbers',
                                            )}
                                        </dt>
                                        <dd>
                                            {d.lab_numbers.length > 0
                                                ? d.lab_numbers.join(', ')
                                                : '-'}
                                        </dd>
                                        <dt>
                                            {t(
                                                'journey.docs.fields.cosmax_pic',
                                            )}
                                        </dt>
                                        <dd>{d.cosmax_pic || '-'}</dd>
                                        <dt>
                                            {t(
                                                'journey.docs.fields.client_pic',
                                            )}
                                        </dt>
                                        <dd>{d.client_pic || '-'}</dd>
                                        <dt>
                                            {t(
                                                'journey.docs.fields.cosmax_signed_at',
                                            )}
                                        </dt>
                                        <dd>{d.cosmax_signed_at ?? '-'}</dd>
                                        <dt>
                                            {t(
                                                'journey.docs.fields.client_signed_at',
                                            )}
                                        </dt>
                                        <dd>{d.client_signed_at ?? '-'}</dd>
                                    </dl>
                                    {d.notes && (
                                        <p className="text-xs">{d.notes}</p>
                                    )}
                                </div>
                            ))}

                            {canUpload && (
                                <UploadForm caseId={caseId} kind={kind} />
                            )}
                        </div>
                    );
                })}
            </CardContent>
        </Card>
    );
}
