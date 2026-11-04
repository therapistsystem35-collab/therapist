<?php

declare(strict_types=1);

namespace App\Domains\Patients\Enums;

/**
 * Why an actor may change one identity/contact field. Stored in the audit row, never the value.
 */
enum PatientIdentityEditBasis: string
{
    case BlankFill = 'blank_fill';
    case TherapistUnlocked = 'therapist_unlocked';
    case Admin = 'admin';
    case Patient = 'patient';
    case Guardian = 'guardian';
}
