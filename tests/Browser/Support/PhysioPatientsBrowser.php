<?php

declare(strict_types=1);

namespace Tests\Browser\Support;

use App\Core\Support\EncryptedId;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\PatientsList;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use App\Filament\Physio\Patients\Pages\PatientProfile;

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

    private static function pathFromUrl(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH) ?: $url;
        $query = parse_url($url, PHP_URL_QUERY);

        return $query ? $path.'?'.$query : $path;
    }
}
