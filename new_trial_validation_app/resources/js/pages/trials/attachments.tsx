import { Form, Head, Link } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import type { ChangeEvent } from 'react';
import TrialAttachmentController from '@/actions/App/Http/Controllers/TrialAttachmentController';
import { AttachmentImagePreview } from '@/components/attachment-image-preview';
import { Combobox } from '@/components/combobox';
import { ConfirmDialog } from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import { StickyActionBar } from '@/components/sticky-action-bar';
import { TrialWizardSteps } from '@/components/trial-wizard-steps';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import {
    trialStatusBadgeClassName,
    trialStatusLabel,
} from '@/lib/trial-status';
import { dashboard } from '@/routes';
import { edit as reviewEdit } from '@/routes/trials/review';
import weighing from '@/routes/trials/weighing';

type TrialData = {
    id: number;
    trial_code: string;
    current_step: string | null;
    attachments_count: number;
    progress_status: string;
    final_decision: string | null;
    product_type: string;
};

type AttachmentFile = {
    id: number;
    category: string;
    file_name: string;
    caption: string | null;
    url: string;
};

type PageProps = {
    trial: TrialData;
    categories: string[];
    files: AttachmentFile[];
    canEdit: boolean;
};

// Server post_max_size is 18M (deploy/README.md); keep the check below it.
const MAX_TOTAL_BYTES = 15 * 1024 * 1024;
const ACCEPTED_TYPES = 'image/jpeg,image/png,image/webp,image/gif';

function groupByCategory(
    files: AttachmentFile[],
): [string, AttachmentFile[]][] {
    const groups = new Map<string, AttachmentFile[]>();

    for (const file of files) {
        const bucket = groups.get(file.category) ?? [];
        bucket.push(file);
        groups.set(file.category, bucket);
    }

    return Array.from(groups.entries());
}

function UploadPreview({
    files,
    onRemove,
}: {
    files: File[];
    onRemove: (index: number) => void;
}) {
    const { t } = useTranslation();
    const urls = useMemo(
        () => files.map((f) => URL.createObjectURL(f)),
        [files],
    );

    useEffect(() => {
        return () => urls.forEach((url) => URL.revokeObjectURL(url));
    }, [urls]);

    if (files.length === 0) {
        return null;
    }

    return (
        <div className="grid grid-cols-2 gap-3 sm:grid-cols-4 md:grid-cols-6">
            {files.map((file, index) => (
                <figure key={index} className="space-y-1 rounded-md border p-2">
                    <img
                        src={urls[index]}
                        alt={file.name}
                        className="aspect-square w-full rounded object-cover"
                    />
                    <figcaption className="truncate text-xs text-muted-foreground">
                        {file.name}
                    </figcaption>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        className="w-full text-destructive"
                        onClick={() => onRemove(index)}
                    >
                        {t('wizard.attachments.remove')}
                    </Button>
                </figure>
            ))}
        </div>
    );
}

export default function TrialAttachments({
    trial,
    categories,
    files,
    canEdit,
}: PageProps) {
    const { t } = useTranslation();
    const inputRef = useRef<HTMLInputElement>(null);
    const [selected, setSelected] = useState<File[]>([]);
    const [category, setCategory] = useState(categories[0] ?? '');
    const categoryOptions = categories.map((c) => ({ value: c, label: c }));

    function syncInput(next: File[]) {
        if (!inputRef.current) {
            return;
        }

        const dt = new DataTransfer();
        next.forEach((file) => dt.items.add(file));
        inputRef.current.files = dt.files;
    }

    function handleFilesChange(e: ChangeEvent<HTMLInputElement>) {
        setSelected(Array.from(e.target.files ?? []));
    }

    function removeSelected(index: number) {
        const next = selected.filter((_, i) => i !== index);
        setSelected(next);
        syncInput(next);
    }

    const totalBytes = selected.reduce((sum, f) => sum + f.size, 0);
    const tooLarge = totalBytes > MAX_TOTAL_BYTES;

    const backHref = weighing.edit({ trial: trial.id, section: 'Filling' }).url;
    const grouped = groupByCategory(files);

    return (
        <>
            <Head
                title={t('wizard.attachments.page_title', {
                    code: trial.trial_code,
                })}
            />

            <div className="mx-auto max-w-6xl space-y-6 p-4">
                <div className="flex items-center justify-between gap-4">
                    <Heading
                        title={t('wizard.attachments.title')}
                        description={t('wizard.attachments.description', {
                            code: trial.trial_code,
                        })}
                    />
                    <Badge
                        variant="outline"
                        className={trialStatusBadgeClassName(
                            trial.progress_status,
                            trial.final_decision,
                        )}
                    >
                        {trialStatusLabel(t, trial.progress_status)}
                    </Badge>
                </div>

                <TrialWizardSteps currentStep={5} trial={trial} />

                {canEdit ? (
                    <Form
                        {...TrialAttachmentController.store.form(trial.id)}
                        options={{ preserveScroll: true }}
                        onSuccess={() => {
                            setSelected([]);
                            syncInput([]);
                            setCategory(categories[0] ?? '');
                            const captionInput = document.getElementById(
                                'caption',
                            ) as HTMLInputElement | null;

                            if (captionInput) {
                                captionInput.value = '';
                            }
                        }}
                        className="space-y-4"
                    >
                        {({ processing, errors }) => (
                            <Card>
                                <CardHeader>
                                    <CardTitle>
                                        {t('wizard.attachments.upload_title')}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    {errors.category && (
                                        <Alert variant="destructive">
                                            <AlertDescription>
                                                {errors.category}
                                            </AlertDescription>
                                        </Alert>
                                    )}
                                    {errors.photos && (
                                        <Alert variant="destructive">
                                            <AlertDescription>
                                                {errors.photos}
                                            </AlertDescription>
                                        </Alert>
                                    )}

                                    <div className="grid gap-2">
                                        <Label htmlFor="category">
                                            {t('wizard.attachments.category')}
                                        </Label>
                                        <Combobox
                                            options={categoryOptions}
                                            value={category}
                                            onChange={setCategory}
                                            placeholder={t(
                                                'wizard.attachments.category_placeholder',
                                            )}
                                            searchPlaceholder={t(
                                                'wizard.attachments.category_search',
                                            )}
                                            disabled={categories.length === 0}
                                            className="w-full sm:w-2/3"
                                        />
                                        <input
                                            type="hidden"
                                            name="category"
                                            value={category}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="caption">
                                            {t('wizard.attachments.caption')}
                                        </Label>
                                        <Input
                                            id="caption"
                                            name="caption"
                                            placeholder={t(
                                                'wizard.attachments.caption_placeholder',
                                            )}
                                            maxLength={255}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="photos">
                                            {t('wizard.attachments.photos')}
                                        </Label>
                                        <Input
                                            id="photos"
                                            ref={inputRef}
                                            type="file"
                                            name="photos[]"
                                            multiple
                                            accept={ACCEPTED_TYPES}
                                            onChange={handleFilesChange}
                                        />
                                    </div>

                                    {tooLarge && (
                                        <Alert variant="destructive">
                                            <AlertDescription>
                                                {t(
                                                    'wizard.attachments.total_too_large',
                                                    {
                                                        size: (
                                                            totalBytes /
                                                            1024 /
                                                            1024
                                                        ).toFixed(1),
                                                        max: String(
                                                            MAX_TOTAL_BYTES /
                                                                1024 /
                                                                1024,
                                                        ),
                                                    },
                                                )}
                                            </AlertDescription>
                                        </Alert>
                                    )}

                                    <UploadPreview
                                        files={selected}
                                        onRemove={removeSelected}
                                    />

                                    <div className="flex justify-end">
                                        <Button
                                            type="submit"
                                            disabled={
                                                processing ||
                                                tooLarge ||
                                                categories.length === 0
                                            }
                                        >
                                            {t('wizard.attachments.upload')}
                                        </Button>
                                    </div>
                                </CardContent>
                            </Card>
                        )}
                    </Form>
                ) : (
                    <Alert>
                        <AlertDescription>
                            {t('wizard.attachments.readonly')}
                        </AlertDescription>
                    </Alert>
                )}

                {grouped.map(([category, categoryFiles]) => (
                    <Card key={category}>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0">
                            <CardTitle>{category}</CardTitle>
                            <span className="text-sm text-muted-foreground">
                                {t('wizard.attachments.photo_count', {
                                    count: categoryFiles.length,
                                })}
                            </span>
                        </CardHeader>
                        <CardContent>
                            <div className="grid grid-cols-2 gap-3 sm:grid-cols-4 md:grid-cols-6">
                                {categoryFiles.map((file) => (
                                    <figure
                                        key={file.id}
                                        className="space-y-1 rounded-md border p-2"
                                    >
                                        <AttachmentImagePreview
                                            src={file.url}
                                            alt={file.file_name}
                                            fileName={file.file_name}
                                            caption={file.caption}
                                        />
                                        <figcaption className="space-y-0.5 text-xs text-muted-foreground">
                                            {file.caption && (
                                                <span className="block font-medium break-words whitespace-pre-wrap text-foreground">
                                                    {file.caption}
                                                </span>
                                            )}
                                            <span className="block truncate">
                                                {file.file_name}
                                            </span>
                                        </figcaption>
                                        {canEdit && (
                                            <ConfirmDialog
                                                trigger={
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="sm"
                                                        className="w-full text-destructive"
                                                    >
                                                        {t(
                                                            'wizard.attachments.delete',
                                                        )}
                                                    </Button>
                                                }
                                                title={t(
                                                    'wizard.attachments.delete_confirm',
                                                )}
                                                description={file.file_name}
                                                confirmLabel={t(
                                                    'wizard.attachments.delete',
                                                )}
                                                formProps={TrialAttachmentController.destroy.form(
                                                    {
                                                        trial: trial.id,
                                                        attachment: file.id,
                                                    },
                                                )}
                                            />
                                        )}
                                    </figure>
                                ))}
                            </div>
                        </CardContent>
                    </Card>
                ))}

                {files.length === 0 && (
                    <Card>
                        <CardContent className="py-6 text-center text-muted-foreground">
                            {t('wizard.attachments.empty')}
                        </CardContent>
                    </Card>
                )}

                <StickyActionBar className="justify-between">
                    <Button type="button" variant="secondary" asChild>
                        <Link href={backHref}>{t('common.actions.back')}</Link>
                    </Button>
                    <Button type="button" asChild>
                        <Link href={reviewEdit({ trial: trial.id }).url}>
                            {t('wizard.attachments.continue_review')}
                        </Link>
                    </Button>
                </StickyActionBar>
            </div>
        </>
    );
}

TrialAttachments.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Attachments', href: '#' },
    ],
};
