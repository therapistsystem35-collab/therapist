<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\DTO;

use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSource;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadType;

/**
 * One normalized row of the lead file. rowNumber is the spreadsheet row (header is row 1).
 * invalidReason is set when the row cannot be imported. warnings list fields that were dropped
 * while the row itself is still imported.
 */
final readonly class TherapistLeadImportRowData
{
    /**
     * @param  list<string>  $warnings
     */
    public function __construct(
        public int $rowNumber,
        public ?string $name,
        public ?string $phone,
        public ?string $phoneDigits,
        public ?string $instagramHandle,
        public ?TherapistLeadType $type,
        public ?string $city,
        public ?string $region,
        public ?string $website,
        public ?int $followers,
        public ?string $foundAt,
        public ?TherapistLeadSource $source,
        public ?string $notes,
        public ?string $externalId,
        public ?string $invalidReason = null,
        public array $warnings = [],
        public ?string $email = null,
    ) {}

    public function isValid(): bool
    {
        return $this->invalidReason === null;
    }
}
