<?php

declare(strict_types=1);

namespace App\Core\Export;

use PhpOffice\PhpSpreadsheet\Style\Fill;

/** The heading row of a Maatwebsite export: bold 11pt on a light grey fill (WithStyles::styles()). */
final class SpreadsheetHeaderStyle
{
    /** @return array<int, array<string, mixed>> */
    public static function firstRow(): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'size' => 11],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'F3F4F6'],
                ],
            ],
        ];
    }
}
