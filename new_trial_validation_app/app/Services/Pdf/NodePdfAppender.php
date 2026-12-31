<?php

namespace App\Services\Pdf;

use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Runs resources/node/append-pdfs.mjs (@cantoo/pdf-lib). Node is already
 * needed on the server for Browsershot; a PHP merger would miss the
 * compressed PDFs that drawing tools write.
 */
class NodePdfAppender implements PdfAppender
{
    private const TIMEOUT_SECONDS = 60;

    public function append(string $pdf, array $attachments): string
    {
        if ($attachments === []) {
            return $pdf;
        }

        // Browsershot looks in the same extra folder: PHP-FPM may run without a PATH.
        $node = (new ExecutableFinder)->find('node', null, ['/usr/local/bin', '/usr/bin'])
            ?? throw new RuntimeException('Node was not found.');

        $form = $this->tempFile();
        $output = $this->tempFile();

        try {
            file_put_contents($form, $pdf);

            $process = new Process([$node, resource_path('node/append-pdfs.mjs')], base_path(), timeout: self::TIMEOUT_SECONDS);
            $process->setInput((string) json_encode(
                ['form' => $form, 'output' => $output, 'attachments' => $attachments],
                JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE,
            ));
            $process->mustRun();

            if (trim($process->getErrorOutput()) !== '') {
                Log::warning('PDF attachments replaced by a notice page', ['details' => trim($process->getErrorOutput())]);
            }

            $result = (string) file_get_contents($output);

            return $result !== '' ? $result : throw new RuntimeException('The combined PDF is empty.');
        } finally {
            @unlink($form);
            @unlink($output);
        }
    }

    private function tempFile(): string
    {
        return tempnam(sys_get_temp_dir(), 'pdf') ?: throw new RuntimeException('Cannot create a temporary file.');
    }
}
