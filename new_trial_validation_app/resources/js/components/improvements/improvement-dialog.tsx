import { Form } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import ImprovementController from '@/actions/App/Http/Controllers/ImprovementController';
import { AssistedTextarea } from '@/components/assisted-textarea';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useTranslation } from '@/hooks/use-translation';
import { formatBytes } from '@/lib/project';

/** Same as SaveImprovementRequest::MAX_FILES. */
const MAX_FILES = 10;

/** Named image types make an iPhone hand over a JPEG instead of HEIC, which the server refuses. */
const ACCEPT =
    'image/png,image/jpeg,image/gif,image/webp,video/mp4,video/webm,video/quicktime,.m4v,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.csv,.txt';

export type ImprovementFormValues = {
    id: number;
    title: string;
    department: string;
    type: string;
    issue: string | null;
    background: string | null;
    purpose: string | null;
    goals: string | null;
    saving_mp: string | null;
    quality_metric: string | null;
    links: string[];
};

function Field({
    label,
    error,
    hint,
    required = false,
    children,
}: {
    readonly label: string;
    readonly required?: boolean;
    readonly error?: string;
    readonly hint?: string;
    readonly children: ReactNode;
}) {
    return (
        <div className="grid min-w-0 gap-2">
            <Label>
                {label}
                {required && <span className="text-destructive"> *</span>}
            </Label>
            {children}
            {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}

/**
 * A dropdown fed by a master list. A value an old row already holds that is no
 * longer in the master stays selectable so editing never silently drops it.
 */
function MasterSelect({
    name,
    values,
    current,
    placeholder,
    required = false,
}: {
    readonly name: string;
    readonly values: string[];
    readonly current: string;
    readonly placeholder: string;
    readonly required?: boolean;
}) {
    const list =
        current !== '' && !values.includes(current)
            ? [current, ...values]
            : values;

    return (
        <Select
            name={name}
            defaultValue={current || undefined}
            required={required}
        >
            <SelectTrigger className="w-full">
                <SelectValue placeholder={placeholder} />
            </SelectTrigger>
            <SelectContent>
                {list.map((v) => (
                    <SelectItem key={v} value={v}>
                        {v}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

/** Evidence of a new request: at least one file, checked for count and total size before sending. */
function EvidenceFields({
    limitMb,
    errors,
    onValidChange,
}: {
    readonly limitMb: number;
    readonly errors: Record<string, string>;
    readonly onValidChange: (valid: boolean) => void;
}) {
    const { t } = useTranslation();
    const [picked, setPicked] = useState<File[]>([]);
    const total = picked.reduce((sum, f) => sum + f.size, 0);

    const problem = (files: File[]): string | undefined => {
        const size = files.reduce((sum, f) => sum + f.size, 0);

        if (files.length > MAX_FILES) {
            return t('improvements.errors.files_too_many', { max: MAX_FILES });
        }

        return size > limitMb * 1024 * 1024
            ? t('improvements.errors.files_too_large', {
                  size: formatBytes(size),
                  mb: limitMb,
              })
            : undefined;
    };

    const serverError =
        errors.files ??
        Object.entries(errors).find(([key]) => key.startsWith('files.'))?.[1];

    return (
        <div className="grid gap-4 rounded-md border bg-muted/30 p-3">
            <Field
                label={t('improvements.fields.files')}
                required
                hint={t('improvements.fields.files_hint', {
                    max: MAX_FILES,
                    mb: limitMb,
                })}
                error={problem(picked) ?? serverError}
            >
                <Input
                    type="file"
                    name="files[]"
                    multiple
                    required
                    accept={ACCEPT}
                    aria-label={t('improvements.fields.files')}
                    onChange={(e) => {
                        const files = Array.from(e.target.files ?? []);
                        setPicked(files);
                        onValidChange(problem(files) === undefined);
                    }}
                />
                {picked.length > 0 && (
                    <ul className="space-y-0.5 text-xs">
                        {picked.map((f) => (
                            <li
                                key={`${f.name}-${f.lastModified}`}
                                className="flex justify-between gap-2"
                            >
                                <span className="truncate">{f.name}</span>
                                <span className="shrink-0 text-muted-foreground">
                                    {formatBytes(f.size)}
                                </span>
                            </li>
                        ))}
                        {picked.length > 1 && (
                            <li className="text-right font-medium">
                                {formatBytes(total)}
                            </li>
                        )}
                    </ul>
                )}
            </Field>
            <Field
                label={t('improvements.fields.file_description')}
                error={errors.file_description}
            >
                <Input name="file_description" maxLength={1000} />
            </Field>
        </div>
    );
}

/** Create (item = null) or edit dialog for an improvement. */
export function ImprovementDialog({
    open,
    onOpenChange,
    item,
    defaultDepartment,
    options,
    prefill,
    uploadLimitMb = 100,
}: {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly item: ImprovementFormValues | null;
    readonly defaultDepartment?: string;
    /** Masters: the department list (review teams) and the improvement types. */
    readonly options: { departments: string[]; types: string[] };
    readonly prefill?: {
        title: string;
        issue: string;
        background: string;
        purpose?: string;
        department?: string;
        type?: string;
        trial_id?: number;
        trial_code?: string;
    } | null;
    /** Largest total upload of one request (create only). */
    readonly uploadLimitMb?: number;
}) {
    const { t } = useTranslation();
    const [filesOk, setFilesOk] = useState(true);
    const formProps = item
        ? ImprovementController.update.form(item.id)
        : ImprovementController.store.form();

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>
                        {t(
                            item
                                ? 'improvements.form.edit_title'
                                : 'improvements.form.create_title',
                        )}
                    </DialogTitle>
                </DialogHeader>
                <Form
                    {...formProps}
                    options={{ preserveScroll: true }}
                    onSuccess={() => onOpenChange(false)}
                    className="grid gap-4"
                >
                    {({ processing, errors, progress }) => (
                        <>
                            {!item && prefill?.trial_id && (
                                <>
                                    <input
                                        type="hidden"
                                        name="from_trial"
                                        value={prefill.trial_id}
                                    />
                                    <p className="rounded-md border border-teal-300 bg-teal-50 px-3 py-2 text-xs text-teal-800 dark:border-teal-800 dark:bg-teal-950 dark:text-teal-200">
                                        {t('improvements.source.from_trial', {
                                            code: prefill.trial_code ?? '',
                                        })}
                                    </p>
                                </>
                            )}
                            <Field
                                label={t('improvements.fields.title')}
                                required
                                error={errors.title}
                            >
                                <Input
                                    name="title"
                                    required
                                    defaultValue={
                                        item?.title ?? prefill?.title ?? ''
                                    }
                                />
                            </Field>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field
                                    label={t('improvements.fields.department')}
                                    required
                                    error={errors.department}
                                >
                                    <MasterSelect
                                        name="department"
                                        required
                                        placeholder={t(
                                            'improvements.placeholder_department',
                                        )}
                                        values={options.departments}
                                        current={
                                            item?.department ??
                                            prefill?.department ??
                                            defaultDepartment ??
                                            ''
                                        }
                                    />
                                </Field>
                                <Field
                                    label={t('improvements.fields.type')}
                                    error={errors.type}
                                >
                                    <MasterSelect
                                        name="type"
                                        placeholder={t(
                                            'improvements.placeholder_type',
                                        )}
                                        values={options.types}
                                        current={
                                            item?.type ?? prefill?.type ?? ''
                                        }
                                    />
                                </Field>
                            </div>
                            <Field
                                label={t('improvements.fields.issue')}
                                required
                                error={errors.issue}
                            >
                                <AssistedTextarea
                                    name="issue"
                                    rows={3}
                                    required
                                    defaultValue={
                                        item?.issue ?? prefill?.issue ?? ''
                                    }
                                />
                            </Field>
                            <Field
                                label={t('improvements.fields.background')}
                                required
                                hint={t('improvements.fields.background_hint')}
                                error={errors.background}
                            >
                                <AssistedTextarea
                                    name="background"
                                    rows={3}
                                    required
                                    defaultValue={
                                        item?.background ??
                                        prefill?.background ??
                                        ''
                                    }
                                />
                            </Field>
                            {!item && (
                                <EvidenceFields
                                    limitMb={uploadLimitMb}
                                    errors={errors}
                                    onValidChange={setFilesOk}
                                />
                            )}
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field
                                    label={t('improvements.fields.purpose')}
                                    error={errors.purpose}
                                >
                                    <AssistedTextarea
                                        name="purpose"
                                        rows={3}
                                        defaultValue={
                                            item?.purpose ??
                                            prefill?.purpose ??
                                            ''
                                        }
                                    />
                                </Field>
                                <Field
                                    label={t('improvements.fields.goals')}
                                    error={errors.goals}
                                >
                                    <AssistedTextarea
                                        name="goals"
                                        rows={3}
                                        defaultValue={item?.goals ?? ''}
                                    />
                                </Field>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field
                                    label={t('improvements.fields.saving_mp')}
                                    error={errors.saving_mp}
                                >
                                    <Input
                                        name="saving_mp"
                                        defaultValue={item?.saving_mp ?? ''}
                                    />
                                </Field>
                                <Field
                                    label={t(
                                        'improvements.fields.quality_metric',
                                    )}
                                    error={errors.quality_metric}
                                >
                                    <Input
                                        name="quality_metric"
                                        defaultValue={
                                            item?.quality_metric ?? ''
                                        }
                                    />
                                </Field>
                            </div>
                            <Field
                                label={t('improvements.fields.links')}
                                hint={t('improvements.fields.links_hint')}
                                error={errors.links}
                            >
                                <Textarea
                                    name="links"
                                    rows={2}
                                    defaultValue={(item?.links ?? []).join(
                                        '\n',
                                    )}
                                />
                            </Field>
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => onOpenChange(false)}
                                >
                                    {t('improvements.cancel')}
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={processing || !filesOk}
                                >
                                    {!item && processing && progress?.percentage
                                        ? t('improvements.form.uploading', {
                                              percent: progress.percentage,
                                          })
                                        : t(
                                              item
                                                  ? 'improvements.save'
                                                  : 'improvements.form.submit',
                                          )}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
