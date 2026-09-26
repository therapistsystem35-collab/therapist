<?php

declare(strict_types=1);

namespace App\Domains\Patients\Events;

/**
 * Fired after an existing patient user is linked to an additional therapist
 * (not their first care-team relationship). PatientPortal writes the inbox row.
 */
final readonly class PatientLinkedToExistingTherapist
{
    public function __construct(
        public int $patientUserId,
        public int $therapistUserId,
    ) {}
}
