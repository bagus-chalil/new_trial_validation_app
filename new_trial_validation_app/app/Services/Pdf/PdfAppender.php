<?php

namespace App\Services\Pdf;

use RuntimeException;

/** Puts the pages of attached PDF files behind a generated PDF. */
interface PdfAppender
{
    /**
     * An attachment that can't be read (damaged, password) gets a page with
     * its title and notice lines instead of its own pages.
     *
     * @param  list<array{path: string, title: string, notice: list<string>}>  $attachments
     *
     * @throws RuntimeException when nothing could be combined
     */
    public function append(string $pdf, array $attachments): string;
}
