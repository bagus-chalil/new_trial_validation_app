import { Download, ExternalLink } from 'lucide-react';
import { useEffect, useState } from 'react';
import { DocxPreview } from '@/components/docx-preview';
import { ImageViewerDialog } from '@/components/image-viewer-dialog';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { VideoWithSpeed } from '@/components/video-with-speed';

type Kind = 'image' | 'pdf' | 'video' | 'docx' | null;

function kindOf(name: string): Kind {
    const ext = name.split('.').pop()?.toLowerCase() ?? '';

    if (['png', 'jpg', 'jpeg', 'gif', 'webp'].includes(ext)) {
        return 'image';
    }

    if (['mp4', 'webm', 'mov', 'm4v'].includes(ext)) {
        return 'video';
    }

    if (ext === 'docx') {
        return 'docx';
    }

    return ext === 'pdf' ? 'pdf' : null;
}

/**
 * File name that opens an in-page popup preview (image, PDF, video with a
 * speed picker, or DOCX rendered as HTML) instead of a new
 * tab. Other file types fall back to a normal download link. PDFs are fetched
 * into a blob first because the file route sends a sandbox CSP that would stop
 * the browser's PDF viewer inside an iframe.
 */
export function FilePreviewLink({
    url,
    fileName,
    className,
    children,
}: {
    url: string;
    fileName: string;
    className?: string;
    children: React.ReactNode;
}) {
    const kind = kindOf(fileName);
    const [open, setOpen] = useState(false);
    const [blobUrl, setBlobUrl] = useState<string | null>(null);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        if (!open || kind !== 'pdf') {
            return;
        }

        let objectUrl: string | null = null;
        let cancelled = false;
        fetch(url, { credentials: 'same-origin' })
            .then((r) => (r.ok ? r.blob() : Promise.reject(new Error('fail'))))
            .then((b) => {
                if (cancelled) {
                    return;
                }

                objectUrl = URL.createObjectURL(b);
                setBlobUrl(objectUrl);
            })
            .catch(() => !cancelled && setFailed(true));

        return () => {
            cancelled = true;

            if (objectUrl) {
                URL.revokeObjectURL(objectUrl);
            }

            setBlobUrl(null);
            setFailed(false);
        };
    }, [open, kind, url]);

    if (kind === null) {
        return (
            <a
                href={url}
                target="_blank"
                rel="noopener noreferrer"
                className={className}
            >
                {children}
            </a>
        );
    }

    return (
        <>
            <button
                type="button"
                onClick={() => setOpen(true)}
                className={`${className ?? ''} cursor-pointer text-left`}
            >
                {children}
            </button>
            {kind === 'image' ? (
                <ImageViewerDialog
                    open={open}
                    onOpenChange={setOpen}
                    src={url}
                    alt={fileName}
                    fileName={fileName}
                />
            ) : (
                <Dialog open={open} onOpenChange={setOpen}>
                    <DialogContent className="flex h-[90vh] w-[95vw] max-w-5xl flex-col gap-3 sm:max-w-5xl">
                        <DialogTitle className="pr-8 text-base break-all">
                            {fileName}
                        </DialogTitle>
                        <DialogDescription className="sr-only">
                            {fileName}
                        </DialogDescription>
                        <div
                            className={`min-h-0 flex-1 overflow-auto rounded border bg-muted/30 ${kind === 'video' ? 'flex items-center justify-center' : ''}`}
                        >
                            {kind === 'video' ? (
                                <VideoWithSpeed
                                    src={url}
                                    autoPlay
                                    className="max-h-[75vh] max-w-full"
                                />
                            ) : kind === 'docx' ? (
                                <DocxPreview url={url} />
                            ) : blobUrl ? (
                                <iframe
                                    src={blobUrl}
                                    title={fileName}
                                    className="size-full"
                                />
                            ) : (
                                <p className="p-4 text-sm text-muted-foreground">
                                    {failed ? '⚠' : '…'}
                                </p>
                            )}
                        </div>
                        <div className="flex justify-end gap-2">
                            <Button asChild variant="outline" size="sm">
                                <a href={url} target="_blank" rel="noreferrer">
                                    <ExternalLink className="size-4" />
                                </a>
                            </Button>
                            <Button asChild variant="outline" size="sm">
                                <a href={url} download={fileName}>
                                    <Download className="size-4" />
                                </a>
                            </Button>
                        </div>
                    </DialogContent>
                </Dialog>
            )}
        </>
    );
}
