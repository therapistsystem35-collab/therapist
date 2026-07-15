<?php

declare(strict_types=1);

namespace App\Domains\Exports\Support;

final class ExportLogoHelper
{
    public static function logoDataUri(): string
    {
        $logoPath = public_path('Images/Logo.png');

        if (! is_string($logoPath) || ! file_exists($logoPath)) {
            return '';
        }

        $contents = @file_get_contents($logoPath);

        if ($contents === false) {
            return '';
        }

        return 'data:image/png;base64,'.base64_encode($contents);
    }

    /**
     * @return array{therapistName: string, subtitle: string, logoDataUri: string}
     */
    public static function pdfHeader(string $therapistName, string $subtitle): array
    {
        return [
            'therapistName' => $therapistName !== '' ? $therapistName : '—',
            'subtitle' => $subtitle,
            'logoDataUri' => self::logoDataUri(),
        ];
    }
}
