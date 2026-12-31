<?php

namespace App\Services\Pdf;

use App\Support\ProjectOptions;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Prints a form together with its attachments: pictures inside the form, the
 * pages of attached PDFs behind it. Everything else (Word, Excel, video, a
 * lost file) is named with the reason, so no attachment goes missing silently.
 * The view gets `prints`, keyed like `$files`; show `photo` or else `note`.
 *
 * @phpstan-type PrintFile array{name: string, disk: string, path: string, mime?: string}
 * @phpstan-type PrintEntry array{name: string, photo: string|null, note: string}
 */
class AttachmentPrinter
{
    /** Together, per print: pictures are held in memory as text, PDFs are read by Node. */
    private const MAX_PHOTO_BYTES = 30 * 1024 * 1024;

    private const MAX_PDF_BYTES = 50 * 1024 * 1024;

    public function __construct(private readonly PdfService $pdf, private readonly PdfAppender $appender) {}

    /**
     * @param  view-string  $view
     * @param  array<string, mixed>  $data
     * @param  array<int|string, PrintFile>  $files
     * @param  string  $reference  what to look for in the app, e.g. "Check Tooling 1210/NPD"
     * @param  string|null  $locale  language of a form that is always printed in one language
     */
    public function print(string $view, array $data, array $files, string $filename, string $reference, ?string $locale = null): Response
    {
        [$prints, $pdfs] = $this->sort($files, $locale);
        $form = $this->pdf->render($view, [...$data, 'prints' => $prints]);

        if ($pdfs !== []) {
            // The notice page is drawn with a Latin font.
            $latin = ($locale ?? app()->getLocale()) === 'ko' ? 'en' : $locale;

            try {
                $form = $this->appender->append($form, array_map(fn (array $pdf) => [
                    'path' => $pdf['path'],
                    'title' => __('exports.attachments.number', ['number' => $pdf['number']], $latin).': '.$pdf['name'],
                    'notice' => [
                        __('exports.attachments.unreadable', [], $latin),
                        __('exports.attachments.open_reference', ['reference' => $reference], $latin),
                    ],
                ], array_values($pdfs)));
            } catch (Throwable $e) {
                // The form itself must always print.
                report($e);
                foreach (array_keys($pdfs) as $key) {
                    $prints[$key]['note'] = __('exports.attachments.open_in_app', [], $locale);
                }
                $form = $this->pdf->render($view, [...$data, 'prints' => $prints]);
            }
        }

        return $this->pdf->inline($form, $filename);
    }

    /**
     * For the Word version, which can't carry pictures or PDF pages.
     *
     * @param  array<int|string, PrintFile>  $files
     * @return array<int|string, PrintEntry>
     */
    public function listed(array $files, ?string $locale = null): array
    {
        return array_map(fn (array $file) => $this->named($file, $locale), $files);
    }

    /**
     * @param  array<int|string, PrintFile>  $files
     * @return array{array<int|string, PrintEntry>, array<int|string, array{path: string, name: string, number: int}>}
     */
    private function sort(array $files, ?string $locale): array
    {
        $prints = [];
        $pdfs = [];
        $photoBytes = 0;
        $pdfBytes = 0;

        foreach ($files as $key => $file) {
            $disk = Storage::disk($file['disk']);
            $prints[$key] = $this->named($file, $locale);
            if (! $disk->exists($file['path'])) {
                continue;
            }

            $mime = $file['mime'] ?? ProjectOptions::INLINE_TYPES[strtolower(pathinfo($file['path'], PATHINFO_EXTENSION))] ?? '';
            $size = $disk->size($file['path']);

            if (str_starts_with($mime, 'image/') && $photoBytes + $size <= self::MAX_PHOTO_BYTES) {
                $photoBytes += $size;
                // The headless browser has no session, so it can't load the policy-gated file route.
                $prints[$key]['photo'] = 'data:'.$mime.';base64,'.base64_encode((string) $disk->get($file['path']));
                $prints[$key]['note'] = '';
            } elseif ($mime === 'application/pdf' && $pdfBytes + $size <= self::MAX_PDF_BYTES) {
                $pdfBytes += $size;
                $number = count($pdfs) + 1;
                $pdfs[$key] = ['path' => $disk->path($file['path']), 'name' => $file['name'], 'number' => $number];
                $prints[$key]['note'] = __('exports.attachments.printed_after', ['number' => $number], $locale);
            }
        }

        return [$prints, $pdfs];
    }

    /**
     * @param  PrintFile  $file
     * @return PrintEntry
     */
    private function named(array $file, ?string $locale): array
    {
        $found = Storage::disk($file['disk'])->exists($file['path']);

        return [
            'name' => $file['name'],
            'photo' => null,
            'note' => __($found ? 'exports.attachments.open_in_app' : 'exports.attachments.file_not_found', [], $locale),
        ];
    }
}
