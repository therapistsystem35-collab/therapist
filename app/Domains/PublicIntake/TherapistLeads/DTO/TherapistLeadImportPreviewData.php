<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\DTO;

/**
 * What an import of the file would do. Every data row of the sheet is in exactly one group.
 * invalid rows carry their reason in TherapistLeadImportRowData::$invalidReason.
 */
final readonly class TherapistLeadImportPreviewData
{
    /**
     * @param  list<TherapistLeadImportRowData>  $new
     * @param  list<TherapistLeadImportDuplicateData>  $duplicates
     * @param  list<TherapistLeadImportRowData>  $alreadyTherapist
     * @param  list<TherapistLeadImportRowData>  $invalid
     */
    public function __construct(
        public string $fileName,
        public string $batch,
        public array $new,
        public array $duplicates,
        public array $alreadyTherapist,
        public array $invalid,
    ) {}

    public function totalRows(): int
    {
        return count($this->new) + count($this->duplicates) + count($this->alreadyTherapist) + count($this->invalid);
    }

    /**
     * @return array{new: int, duplicate: int, already_therapist: int, invalid: int, total: int}
     */
    public function counts(): array
    {
        return [
            'new' => count($this->new),
            'duplicate' => count($this->duplicates),
            'already_therapist' => count($this->alreadyTherapist),
            'invalid' => count($this->invalid),
            'total' => $this->totalRows(),
        ];
    }
}
