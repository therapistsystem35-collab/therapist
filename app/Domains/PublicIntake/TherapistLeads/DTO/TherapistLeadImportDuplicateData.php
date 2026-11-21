<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\DTO;

/**
 * A row skipped as a duplicate. existingLeadId is set when it matches a lead already saved
 * (the import may fill that lead's empty fields); duplicateOfRow is set when it repeats an
 * earlier row of the same file.
 */
final readonly class TherapistLeadImportDuplicateData
{
    public const string REASON_PHONE = 'Phone already a lead';

    public const string REASON_INSTAGRAM = 'Instagram already a lead';

    public const string REASON_EMAIL = 'Email already a lead';

    public function __construct(
        public TherapistLeadImportRowData $row,
        public string $reason,
        public ?int $existingLeadId = null,
        public ?int $duplicateOfRow = null,
    ) {}

    public static function ofEarlierRow(TherapistLeadImportRowData $row, int $earlierRow): self
    {
        return new self($row, sprintf('Duplicate of row %d in this file', $earlierRow), null, $earlierRow);
    }
}
