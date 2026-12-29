import { Form } from '@inertiajs/react';
import { FileText, Pencil, Trash2, Upload } from 'lucide-react';
import ProjectFileController from '@/actions/App/Http/Controllers/ProjectFileController';
import ProjectStageLinkController from '@/actions/App/Http/Controllers/ProjectStageLinkController';
import { AttachmentImagePreview } from '@/components/attachment-image-preview';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { FilePreviewLink } from '@/components/file-preview-link';
import InputError from '@/components/input-error';
import type {
    ProjectFileItem,
    Stage,
    StageLink,
} from '@/components/projects/project-dialogs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { VideoWithSpeed } from '@/components/video-with-speed';
import { useTranslation } from '@/hooks/use-translation';
import { formatBytes } from '@/lib/project';

const IMAGE_EXT = ['png', 'jpg', 'jpeg', 'gif', 'webp'];
const VIDEO_EXT = ['mp4', 'webm', 'mov', 'm4v'];

function extOf(name: string): string {
    return name.split('.').pop()?.toLowerCase() ?? '';
}

function DocCard({
    file,
    canUpdate,
    projectId,
    onEditDescription,
}: {
    readonly file: ProjectFileItem;
    readonly canUpdate: boolean;
    readonly projectId: number;
    readonly onEditDescription: (file: ProjectFileItem) => void;
}) {
    const { t } = useTranslation();
    const ext = extOf(file.file_name);

    return (
        <div className="space-y-2 rounded-lg border p-3">
            {file.is_missing ? (
                <p className="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground">
                    {file.file_name} · {t('projects.files.missing')}
                </p>
            ) : IMAGE_EXT.includes(ext) ? (
                <AttachmentImagePreview
                    src={file.url}
                    alt={file.file_name}
                    fileName={file.file_name}
                    caption={file.description}
                    className="max-h-80 w-full rounded-md bg-muted object-contain"
                />
            ) : VIDEO_EXT.includes(ext) ? (
                <VideoWithSpeed
                    src={file.url}
                    className="max-h-80 w-full rounded-md bg-black"
                />
            ) : (
                <div className="flex items-center gap-2 rounded-md bg-muted p-6 text-sm">
                    <FileText className="size-5 shrink-0" />
                    <FilePreviewLink url={file.url} fileName={file.file_name}>
                        {file.file_name}
                    </FilePreviewLink>
                </div>
            )}

            <div className="space-y-1 text-xs">
                <p className="truncate font-medium">{file.file_name}</p>
                <p className="text-muted-foreground">
                    {formatBytes(file.size_bytes)} · {file.uploaded_by_name}
                    {file.uploaded_at ? ` · ${file.uploaded_at}` : ''}
                </p>
                {file.description ? (
                    <p className="text-sm whitespace-pre-line">
                        {file.description}
                    </p>
                ) : (
                    <Badge
                        variant="outline"
                        className="border-amber-300 text-amber-700"
                    >
                        {t('projects.files.needs_description')}
                    </Badge>
                )}
            </div>

            {canUpdate && (
                <div className="flex justify-end gap-1">
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => onEditDescription(file)}
                    >
                        <Pencil />
                        {t('projects.files.edit_description')}
                    </Button>
                    <ConfirmDialog
                        trigger={
                            <Button variant="destructive" size="sm">
                                <Trash2 />
                                {t('projects.actions.delete')}
                            </Button>
                        }
                        title={t('projects.files.delete_title')}
                        description={t('projects.files.delete_description', {
                            name: file.file_name,
                        })}
                        confirmLabel={t('projects.actions.delete')}
                        formProps={ProjectFileController.destroy.form({
                            project: projectId,
                            file: file.id,
                        })}
                    />
                </div>
            )}
        </div>
    );
}

/**
 * Everything documented for one stage on a single screen: large photos with
 * their description, videos, documents and OneDrive/SharePoint links, plus an
 * inline upload. Same idea as the old tracker's per-stage "Dokumentasi" window.
 */
export function StageDocsDialog({
    open,
    onOpenChange,
    projectId,
    stage,
    files,
    links,
    canUpdate,
    limitMb,
    extensions,
    onEditDescription,
}: {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly projectId: number;
    readonly stage: Stage | null;
    readonly files: ProjectFileItem[];
    readonly links: StageLink[];
    readonly canUpdate: boolean;
    readonly limitMb: number;
    readonly extensions: string[];
    readonly onEditDescription: (file: ProjectFileItem) => void;
}) {
    const { t } = useTranslation();

    if (!stage) {
        return null;
    }

    const stageFiles = files.filter((f) => f.stage_id === stage.id);
    const stageLinks = links.filter((l) => l.stage_id === stage.id);
    const missingDescription = stageFiles.filter((f) => !f.description).length;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-5xl">
                <DialogHeader>
                    <DialogTitle>
                        {t('projects.docs.title', { name: stage.name })}
                    </DialogTitle>
                    <DialogDescription>
                        {t('projects.docs.summary', {
                            files: stageFiles.length,
                            links: stageLinks.length,
                        })}
                        {missingDescription > 0 &&
                            ` · ${t('projects.docs.missing', { count: missingDescription })}`}
                    </DialogDescription>
                </DialogHeader>

                {canUpdate && (
                    <Form
                        {...ProjectFileController.store.form(projectId)}
                        options={{ preserveScroll: true }}
                        resetOnSuccess
                        className="grid gap-3 rounded-lg border bg-muted/30 p-3 md:grid-cols-[1fr_1fr_auto] md:items-end"
                    >
                        {({ processing, errors }) => (
                            <>
                                <input
                                    type="hidden"
                                    name="context"
                                    value="stage"
                                />
                                <input
                                    type="hidden"
                                    name="stage_id"
                                    value={stage.id}
                                />
                                <div className="grid gap-1">
                                    <Label>{t('projects.files.file')}</Label>
                                    <Input type="file" name="file" required />
                                    <InputError message={errors.file} />
                                </div>
                                <div className="grid gap-1">
                                    <Label>
                                        {t('projects.files.description_label')}
                                    </Label>
                                    <Input
                                        name="description"
                                        maxLength={500}
                                        placeholder={t(
                                            'projects.files.description_hint',
                                        )}
                                    />
                                    <InputError message={errors.description} />
                                </div>
                                <Button type="submit" disabled={processing}>
                                    <Upload />
                                    {t('projects.files.upload')}
                                </Button>
                                <p className="text-xs text-muted-foreground md:col-span-3">
                                    {t('projects.files.hint', {
                                        mb: limitMb,
                                        types: extensions.join(', '),
                                    })}{' '}
                                    {t('projects.files.public_hint')}
                                </p>
                            </>
                        )}
                    </Form>
                )}

                {stageFiles.length === 0 ? (
                    <p className="py-8 text-center text-sm text-muted-foreground">
                        {t('projects.docs.empty')}
                    </p>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2">
                        {stageFiles.map((f) => (
                            <DocCard
                                key={f.id}
                                file={f}
                                canUpdate={canUpdate}
                                projectId={projectId}
                                onEditDescription={onEditDescription}
                            />
                        ))}
                    </div>
                )}

                {stageLinks.length > 0 && (
                    <div className="space-y-2">
                        <h4 className="text-sm font-semibold">
                            {t('projects.links.title')}
                        </h4>
                        <ul className="space-y-2 text-sm">
                            {stageLinks.map((l) => (
                                <li
                                    key={l.id}
                                    className="flex flex-wrap items-start justify-between gap-2 rounded-md border p-2"
                                >
                                    <div className="min-w-0 flex-1">
                                        <a
                                            href={l.url}
                                            target="_blank"
                                            rel="noreferrer noopener"
                                            className="font-medium break-all text-primary underline-offset-2 hover:underline"
                                        >
                                            {l.url}
                                        </a>
                                        <div className="text-xs text-muted-foreground">
                                            {l.description} ·{' '}
                                            {l.created_by_name}
                                        </div>
                                    </div>
                                    {canUpdate && (
                                        <ConfirmDialog
                                            trigger={
                                                <Button
                                                    variant="destructive"
                                                    size="sm"
                                                >
                                                    {t(
                                                        'projects.actions.delete',
                                                    )}
                                                </Button>
                                            }
                                            title={t(
                                                'projects.links.delete_title',
                                            )}
                                            description={l.url}
                                            confirmLabel={t(
                                                'projects.actions.delete',
                                            )}
                                            formProps={ProjectStageLinkController.destroy.form(
                                                {
                                                    project: projectId,
                                                    link: l.id,
                                                },
                                            )}
                                        />
                                    )}
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}
