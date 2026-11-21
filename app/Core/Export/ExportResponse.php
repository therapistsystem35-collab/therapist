<?php

declare(strict_types=1);

namespace App\Core\Export;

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
}
