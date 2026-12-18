import { ZoomIn } from 'lucide-react';
import { useState } from 'react';
import { ImageViewerDialog } from '@/components/image-viewer-dialog';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { handleAttachmentImageError } from '@/lib/image-fallback';

type AttachmentImagePreviewProps = {
    src: string;
    alt: string;
    fileName: string;
    caption?: string | null;
    className?: string;
};

export function AttachmentImagePreview({
    src,
    alt,
    fileName,
    caption,
    className = 'aspect-square w-full rounded object-cover',
}: AttachmentImagePreviewProps) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);

    return (
        <>
            <Button
                type="button"
                variant="ghost"
                className="group relative h-auto w-full overflow-hidden rounded p-0"
                aria-label={t('common.image_preview.view', {
                    name: fileName,
                })}
                onClick={() => setOpen(true)}
            >
                <img
                    src={src}
                    alt={alt}
                    onError={handleAttachmentImageError}
                    className={className}
                />
                <span className="absolute inset-0 flex items-center justify-center bg-black/0 text-white opacity-0 transition group-hover:bg-black/35 group-hover:opacity-100 group-focus-visible:bg-black/35 group-focus-visible:opacity-100">
                    <ZoomIn className="size-6" aria-hidden="true" />
                    <span className="sr-only">
                        {t('common.image_preview.zoom')}
                    </span>
                </span>
            </Button>
            <ImageViewerDialog
                open={open}
                onOpenChange={setOpen}
                src={src}
                alt={alt}
                fileName={fileName}
                caption={caption}
            />
        </>
    );
}
