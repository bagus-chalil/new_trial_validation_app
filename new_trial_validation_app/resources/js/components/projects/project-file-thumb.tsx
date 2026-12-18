import { FileText, FileWarning, Film } from 'lucide-react';
import { AttachmentImagePreview } from '@/components/attachment-image-preview';
import { FilePreviewLink } from '@/components/file-preview-link';

const IMAGE_EXT = ['png', 'jpg', 'jpeg', 'gif', 'webp'];
const VIDEO_EXT = ['mp4', 'webm', 'mov', 'm4v'];

function extOf(name: string): string {
    return name.split('.').pop()?.toLowerCase() ?? '';
}

/**
 * One attached file of a project/stage: images show a small thumbnail that
 * opens the same zoom/rotate viewer the Trial pages use, PDFs open the shared
 * PDF popup, anything else is a plain download link.
 */
export function ProjectFileThumb({
    url,
    name,
    missing = false,
    missingLabel,
    description,
    meta,
    noteLabel,
}: {
    readonly url: string;
    readonly name: string;
    readonly missing?: boolean;
    readonly missingLabel?: string;
    readonly description?: string | null;
    readonly meta?: string;
    readonly noteLabel?: string;
}) {
    const ext = extOf(name);
    const details =
        meta || description ? (
            <div className="mt-2 space-y-1 border-t pt-2 text-xs">
                {meta && <p className="text-muted-foreground">{meta}</p>}
                {description && (
                    <div>
                        {noteLabel && (
                            <p className="text-[11px] text-muted-foreground">
                                {noteLabel}
                            </p>
                        )}
                        <p className="whitespace-pre-line">{description}</p>
                    </div>
                )}
            </div>
        ) : null;

    if (missing) {
        return (
            <div className="max-w-full rounded-lg border border-dashed p-2 text-xs text-muted-foreground">
                <div className="flex items-center gap-2">
                    <FileWarning className="size-4 shrink-0" />
                    <span className="truncate">
                        {name}
                        {missingLabel ? ` · ${missingLabel}` : ''}
                    </span>
                </div>
                {details}
            </div>
        );
    }

    return (
        <div className="max-w-full overflow-hidden rounded-lg border bg-background p-2">
            <div className="flex items-center gap-3">
                {IMAGE_EXT.includes(ext) ? (
                    <div className="size-14 shrink-0">
                        <AttachmentImagePreview
                            src={url}
                            alt={name}
                            fileName={name}
                            className="size-14 rounded-md object-cover"
                        />
                    </div>
                ) : (
                    <FilePreviewLink
                        url={url}
                        fileName={name}
                        className="flex size-14 shrink-0 items-center justify-center rounded-md bg-muted"
                    >
                        {VIDEO_EXT.includes(ext) ? (
                            <Film className="size-6 text-muted-foreground" />
                        ) : (
                            <FileText className="size-6 text-muted-foreground" />
                        )}
                    </FilePreviewLink>
                )}
                <FilePreviewLink
                    url={url}
                    fileName={name}
                    className="min-w-0 flex-1 truncate text-xs font-medium hover:underline"
                >
                    {name}
                </FilePreviewLink>
            </div>
            {details}
        </div>
    );
}
