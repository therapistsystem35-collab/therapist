<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\DecryptsRouteIds;
use Filament\Pages\Page;

/**
 * Legacy bookmark URL: /patients/session?patient_id&case_id&session_id
 * Redirects into case detail with the session selected in the carousel.
 */
class PatientSessionDetail extends Page
{
    use DecryptsRouteIds;

    protected static ?string $slug = 'patients/session';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.patients.sessions.redirect';

    protected static ?string $title = '';

    protected ?string $heading = '';

    protected ?string $subheading = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->isPhysioTherapist() ?? false;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $patientId = $this->decryptPatientId();
        $caseId = $this->decryptCaseId();
        $sessionId = $this->decryptSessionId();

        $this->redirect(
            PatientCaseDetail::getUrl([
                'patient_id' => $this->encryptedPatientIdFromRequest($patientId),
                'case_id' => EncryptedId::encode($caseId),
                'session_id' => EncryptedId::encode($sessionId),
            ], panel: 'physio'),
            navigate: false,
        );
    }
}
