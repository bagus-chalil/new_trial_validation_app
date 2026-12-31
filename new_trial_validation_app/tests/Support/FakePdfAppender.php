<?php

namespace Tests\Support;

use App\Services\Pdf\PdfAppender;

/** Lists the attachments instead of running Node, which CI's test stage doesn't have packages for. */
class FakePdfAppender implements PdfAppender
{
    public function append(string $pdf, array $attachments): string
    {
        return $pdf.implode('', array_map(fn (array $a) => "\nAPPENDED ".$a['title'], $attachments));
    }
}
