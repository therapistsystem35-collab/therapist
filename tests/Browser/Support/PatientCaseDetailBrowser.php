<?php

declare(strict_types=1);

namespace Tests\Browser\Support;

use App\Core\Support\EncryptedId;
use App\Domains\Users\Models\User;
use App\Filament\Patient\Pages\CaseDetail;
use App\Filament\Patient\Pages\TherapistDetail;

/**
 * Browser helper for patient case-detail payment journeys.
 */
final class PatientCaseDetailBrowser
{
    /**
     * Open a case detail page after logging in as the patient.
     */
    public static function openCase(User $patientUser, int $injuryId): mixed
    {
        $path = self::caseDetailPath($injuryId);

        $page = AuthBrowser::loginToDashboard($patientUser);
        $page->navigate($path);

        return $page;
    }

    public static function caseDetailPath(int $injuryId): string
    {
        $url = CaseDetail::getUrl([
            'encryptedInjuryId' => EncryptedId::encode($injuryId),
        ], panel: 'patient');

        return (string) (parse_url($url, PHP_URL_PATH) ?: $url);
    }

    public static function therapistDetailPath(int $patientRelationshipId): string
    {
        $url = TherapistDetail::getUrl([
            'encryptedPatientId' => EncryptedId::encode($patientRelationshipId),
        ], panel: 'patient');

        return (string) (parse_url($url, PHP_URL_PATH) ?: $url);
    }
}
