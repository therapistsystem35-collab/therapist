<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\DTO;

/**
 * Outcome of a confirmed import. filled counts existing leads that got at least one empty field
 * filled from a duplicate row; skippedDuplicates counts every duplicate row, filled or not.
 */
final readonly class TherapistLeadImportResultData
{
    public function __construct(
        public string $fileName,
        public string $batch,
        public int $created,
        public int $filled,
        public int $skippedDuplicates,
        public int $skippedAlreadyTherapist,
        public int $invalid,
    ) {}

    /**
     * @return array{created: int, filled: int, skipped_duplicates: int, skipped_already_therapist: int, invalid: int}
     */
    public function counts(): array
    {
        return [
            'created' => $this->created,
            'filled' => $this->filled,
            'skipped_duplicates' => $this->skippedDuplicates,
            'skipped_already_therapist' => $this->skippedAlreadyTherapist,
            'invalid' => $this->invalid,
        ];
    }
}
