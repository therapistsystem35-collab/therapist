<?php

declare(strict_types=1);

namespace Tests\Browser\Support;

use App\Core\Support\EncryptedId;
use App\Domains\Users\Models\User;

/**
 * Browser helper for patient case-detail payment journeys.
 */
final class PatientCaseDetailBrowser
{
    /**
     * Open a case detail page after authenticating as the patient.
     */
    public static function openCase(User $patientUser, int $injuryId): mixed
    {
        return AuthBrowser::openAs($patientUser, self::caseDetailPath($injuryId));
    }

    public static function caseDetailPath(int $injuryId): string
    {
        return '/patient-dashboard/case/'.rawurlencode(EncryptedId::encode($injuryId));
    }

    public static function therapistDetailPath(int $patientRelationshipId): string
    {
        return '/patient-dashboard/therapist/'.rawurlencode(EncryptedId::encode($patientRelationshipId));
    }
}
