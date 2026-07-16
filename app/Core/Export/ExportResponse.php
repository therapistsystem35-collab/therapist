<?php

declare(strict_types=1);

namespace App\Core\Export;

use Barryvdh\DomPDF\PDF as DomPdf;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ExportResponse
{
    public static function stream(ExportBinary $binary): StreamedResponse
    {
        return response()->streamDownload(
            static function () use ($binary): void {
                echo $binary->contents;
            },
            $binary->fileName,
            ['Content-Type' => $binary->mimeType],
        );
    }

    public static function streamPdf(DomPdf $pdf, string $fileName): StreamedResponse
    {
        return response()->streamDownload(
            static function () use ($pdf): void {
                echo $pdf->output();
            },
            $fileName,
            ['Content-Type' => 'application/pdf'],
        );
    }
}
