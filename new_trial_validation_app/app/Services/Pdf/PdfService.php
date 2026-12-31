<?php

namespace App\Services\Pdf;

use Illuminate\Http\Response;

class PdfService
{
    public function __construct(private readonly PdfRenderer $renderer) {}

    /**
     * @param  view-string  $view
     * @param  array<string, mixed>  $data
     * @param  array{landscape?: bool}  $options
     */
    public function fromView(string $view, array $data, string $filename, array $options = []): Response
    {
        return $this->inline($this->render($view, $data, $options), $filename);
    }

    /**
     * @param  view-string  $view
     * @param  array<string, mixed>  $data
     * @param  array{landscape?: bool}  $options
     */
    public function render(string $view, array $data, array $options = []): string
    {
        return $this->renderer->render(view($view, $data)->render(), $options);
    }

    public function inline(string $pdf, string $filename): Response
    {
        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }
}
