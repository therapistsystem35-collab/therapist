<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Patients;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** What a hard delete of the patient removes, counted (PatientHardDeleteSummary). */
#[MapName(SnakeCaseMapper::class)]
final class PatientDeleteCountsData extends Data
{
    public function __construct(
        public int $relationshipCount,
        public int $injuries,
        public int $sessions,
        public int $patientDocuments,
        public int $injuryDocuments,
        public int $sessionDocuments,
        public int $exerciseDocuments,
        public int $formEntries,
        public int $appointmentSchedules,
        public int $medicalHistory,
        public int $medicationHistory,
        public int $surgicalHistory,
        public int $previousRehabilitation,
        public int $guardianOfOthersCount,
        public int $soleGuardianOfOthersCount,
        public int $reminders,
        public int $notifications,
        public int $accountActivationTokens,
    ) {}
}
