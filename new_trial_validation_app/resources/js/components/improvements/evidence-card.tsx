import { FileText } from 'lucide-react';
import ImprovementFileController from '@/actions/App/Http/Controllers/ImprovementFileController';
import { AttachmentImagePreview } from '@/components/attachment-image-preview';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { FilePreviewLink } from '@/components/file-preview-link';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { VideoWithSpeed } from '@/components/video-with-speed';
import { useTranslation } from '@/hooks/use-translation';
import { formatBytes } from '@/lib/project';

export type ImprovementFileItem = {
    id: number;
    file_name: string;
    size_bytes: number;
    description: string | null;
    uploaded_at: string | null;
    is_missing: boolean;
    phase: string;
    url: string;
};

const IMAGE = /\.(png|jpe?g|gif|webp)$/i;
const VIDEO = /\.(mp4|webm|mov|m4v)$/i;

/** One improvement attachment, with its photo or video visible right away. */
export function EvidenceCard({
    file,
    improvementId,
    canDelete,
}: {
    readonly file: ImprovementFileItem;
    readonly improvementId: number;
    readonly canDelete: boolean;
}) {
    const { t } = useTranslation();

    return (
        <div className="flex flex-col gap-2 rounded-lg border p-3">
            {file.is_missing ? (
                <p className="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground">
                    {t('projects.files.missing')}
                </p>
            ) : IMAGE.test(file.file_name) ? (
                <AttachmentImagePreview
                    src={file.url}
                    alt={file.description ?? file.file_name}
                    fileName={file.file_name}
                    caption={file.description}
                    className="max-h-80 w-full rounded-md bg-muted object-contain"
                />
            ) : VIDEO.test(file.file_name) ? (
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

            {file.description && (
                <p className="text-sm whitespace-pre-line">
                    {file.description}
                </p>
            )}

            <div className="mt-auto flex items-end justify-between gap-2">
                <div className="min-w-0 text-xs text-muted-foreground">
                    <p className="truncate font-medium text-foreground">
                        {file.file_name}
                    </p>
                    {file.phase === 'after' && (
                        <Badge
                            variant="outline"
                            className="mr-1.5 border-emerald-300 text-emerald-800 dark:text-emerald-200"
                        >
                            {t('improvements.show.file_phase_after')}
                        </Badge>
                    )}
                    {formatBytes(file.size_bytes)}
                    {file.uploaded_at ? ` · ${file.uploaded_at}` : ''}
                </div>
                {canDelete && (
                    <ConfirmDialog
                        trigger={
                            <Button variant="destructive" size="sm">
                                {t('improvements.delete')}
                            </Button>
                        }
                        title={t('improvements.delete')}
                        description={file.file_name}
                        confirmLabel={t('improvements.delete')}
                        formProps={ImprovementFileController.destroy.form({
                            improvement: improvementId,
                            file: file.id,
                        })}
                    />
                )}
            </div>
        </div>
    );
}
