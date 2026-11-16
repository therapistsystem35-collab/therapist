<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\DTO;

/**
 * One non-empty data row as read from the sheet, before any validation. cells is keyed by the
 * column keys in TherapistLeadXlsxReader::COLUMNS; each value is cleaned text or null. Only the
 * columns the sheet has are keys, so array_key_exists tells "column absent" (a directory list has
 * no Source column) from "cell empty".
 */
final readonly class TherapistLeadImportRawRowData
{
    /**
     * @param  array<string, string|null>  $cells
     */
    public function __construct(
        public int $rowNumber,
        public array $cells,
    ) {}

    public function cell(string $key): ?string
    {
        return $this->cells[$key] ?? null;
    }
}
