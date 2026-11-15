<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Support;

use Carbon\CarbonImmutable;

/**
 * The import_batch label of a lead file. theralink_leads_2026-11-15.xlsx (also with a browser
 * suffix such as " (1)") gives "2026-11-15"; any other name gives its cleaned base name.
 */
final class TherapistLeadImportBatch
{
    public const int MAX_LENGTH = 64;

    public static function fromFileName(string $fileName): string
    {
        $base = basename(str_replace('\\', '/', trim($fileName)));

        if (preg_match('/^theralink_leads_(\d{4}-\d{2}-\d{2})/i', $base, $matches) === 1) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $matches[1]);

            if ($date !== false && $date->format('Y-m-d') === $matches[1]) {
                return $matches[1];
            }
        }

        $stem = preg_replace('/\.[A-Za-z0-9]{1,5}$/', '', $base) ?? $base;
        $clean = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $stem), '-._');
        $clean = mb_substr($clean, 0, self::MAX_LENGTH);

        return $clean !== '' ? $clean : 'import-'.CarbonImmutable::today()->toDateString();
    }
}
