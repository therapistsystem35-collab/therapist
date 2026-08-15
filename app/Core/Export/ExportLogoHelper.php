<?php

declare(strict_types=1);

namespace App\Core\Export;

final class ExportLogoHelper
{
    public const LOGO_RELATIVE_PATH = 'Images/Logo-dashboards.png';

    /** Display width in PDF headers (px at 96 DPI). */
    public const DISPLAY_WIDTH = 180;

    /** Matching height for 3509×2481 source aspect ratio. */
    public const DISPLAY_HEIGHT = 128;

    public static function logoPath(): string
    {
        return public_path(self::LOGO_RELATIVE_PATH);
    }

    public static function logoDataUri(): string
    {
        $logoPath = self::logoPath();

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
