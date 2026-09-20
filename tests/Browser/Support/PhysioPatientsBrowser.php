<?php

declare(strict_types=1);

namespace Tests\Browser\Support;

use App\Core\Support\EncryptedId;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\PatientsList;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use App\Filament\Physio\Patients\Pages\PatientCaseDocuments;
use App\Filament\Physio\Patients\Pages\PatientMedicalHistory;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use App\Filament\Physio\Patients\Pages\PatientSubjectiveInfo;

/**
 * Browser helper for physio patients list → profile → case → session journeys.
 */
final class PhysioPatientsBrowser
{
    public static function patientsListPath(): string
    {
        return self::pathFromUrl(PatientsList::getUrl(panel: 'physio'));
    }

    public static function profilePath(int $patientId): string
    {
        return self::pathFromUrl(PatientProfile::getUrl([
            'patient_id' => EncryptedId::encode($patientId),
        ], panel: 'physio'));
    }

    public static function caseDetailPath(int $patientId, int $caseId, ?int $sessionId = null): string
    {
        $params = [
            'patient_id' => EncryptedId::encode($patientId),
            'case_id' => EncryptedId::encode($caseId),
        ];

        if ($sessionId !== null) {
            $params['session_id'] = EncryptedId::encode($sessionId);
        }

        return self::pathFromUrl(PatientCaseDetail::getUrl($params, panel: 'physio'));
    }

    public static function medicalHistoryPath(int $patientId): string
    {
        return self::pathFromUrl(PatientMedicalHistory::getUrl([
            'patient_id' => EncryptedId::encode($patientId),
        ], panel: 'physio'));
    }

    public static function subjectiveInfoPath(int $patientId): string
    {
        return self::pathFromUrl(PatientSubjectiveInfo::getUrl([
            'patient_id' => EncryptedId::encode($patientId),
        ], panel: 'physio'));
    }

    public static function caseDocumentsPath(int $patientId, int $caseId): string
    {
        return self::pathFromUrl(PatientCaseDocuments::getUrl([
            'patient_id' => EncryptedId::encode($patientId),
            'case_id' => EncryptedId::encode($caseId),
        ], panel: 'physio'));
    }

    public static function loginAndOpenPatientsList(User $therapist): mixed
    {
        $page = AuthBrowser::loginToDashboard($therapist);
        $page->navigate(self::patientsListPath());

        return $page;
    }

    public static function loginAndOpenProfile(User $therapist, int $patientId): mixed
    {
        $page = AuthBrowser::loginToDashboard($therapist);
        $page->navigate(self::profilePath($patientId));

        return $page;
    }

    public static function loginAndOpenCase(
        User $therapist,
        int $patientId,
        int $caseId,
        ?int $sessionId = null,
    ): mixed {
        $page = AuthBrowser::loginToDashboard($therapist);
        $page->navigate(self::caseDetailPath($patientId, $caseId, $sessionId));

        return $page;
    }

    public static function loginAndOpenMedicalHistory(User $therapist, int $patientId): mixed
    {
        $page = AuthBrowser::loginToDashboard($therapist);
        $page->navigate(self::medicalHistoryPath($patientId));

        return $page;
    }

    public static function loginAndOpenSubjectiveInfo(User $therapist, int $patientId): mixed
    {
        $page = AuthBrowser::loginToDashboard($therapist);
        $page->navigate(self::subjectiveInfoPath($patientId));

        return $page;
    }

    public static function loginAndOpenCaseDocuments(User $therapist, int $patientId, int $caseId): mixed
    {
        $page = AuthBrowser::loginToDashboard($therapist);
        $page->navigate(self::caseDocumentsPath($patientId, $caseId));

        return $page;
    }

    private static function pathFromUrl(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH) ?: $url;
        $query = parse_url($url, PHP_URL_QUERY);

        return $query ? $path.'?'.$query : $path;
    }
}
