<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemAdapter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves a stored file the way `Storage::response()` does, but with HTTP Range
 * support (BinaryFileResponse), so a video can be seeked and sped up in the
 * browser. Falls back to the plain streamed response for non-local disks.
 */
class RangeFileResponse
{
    /** @param  array<string, string>  $headers */
    public static function make(Filesystem $disk, string $stored, string $fileName, array $headers, bool $inline): Response
    {
        if (! $disk instanceof FilesystemAdapter || ! is_file($disk->path($stored))) {
            return $disk->response($stored, $fileName, $headers, $inline ? 'inline' : 'attachment');
        }

        $response = new BinaryFileResponse($disk->path($stored), 200, $headers, false);
        $response->setContentDisposition($inline ? 'inline' : 'attachment', $fileName, self::asciiFallback($fileName));

        return $response;
    }

    private static function asciiFallback(string $name): string
    {
        $ascii = preg_replace('/[^\x20-\x7E]/', '_', $name) ?? '_';

        return str_replace(['%', '/', '\\'], '_', $ascii);
    }
}
