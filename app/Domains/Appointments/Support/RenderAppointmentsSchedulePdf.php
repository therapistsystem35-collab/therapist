<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Support;

use App\Core\Export\ExportBinary;
use App\Core\Pdf\PdfRenderer;

/**
 * One PdfRenderer call site for every appointments schedule PDF (day / week / month).
 */
final class RenderAppointmentsSchedulePdf
{
    public function __construct(
        private readonly PdfRenderer $pdfRenderer,
    ) {}

    /**
     * @param  array<string, mixed>  $props
     */
    public function execute(array $props, string $fileName): ExportBinary
    {
        return new ExportBinary(
            contents: $this->pdfRenderer->render('appointments-schedule', $props, 'en'),
            fileName: $fileName,
            mimeType: 'application/pdf',
        );
    }
}
