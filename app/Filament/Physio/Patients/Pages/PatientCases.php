<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Patients\Interface\Services\IPatientService;
use Filament\Pages\Page;

/**
 * Legacy cases list URL. Cases now live on {@see PatientProfile}.
 * Kept registered so bookmarks and breadcrumbs still resolve.
 */
class PatientCases extends Page
{
    use AuthorizesPhysioPatientAccess;
    use DecryptsRouteIds;

    protected static ?string $slug = 'patients/cases';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.patients.cases.index';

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
        $encryptedPatientId = $this->encryptedPatientIdFromRequest($patientId);
        $this->authorizePatientOwnership($patientId);

        $patient = app(IPatientService::class)
            ->findForTherapist($patientId, $this->therapistUserId());

        if (! $patient) {
            abort(404);
        }

        $this->authorize('view', $patient);

        $this->redirect(
            PatientProfile::getUrl(['patient_id' => $encryptedPatientId], panel: 'physio').'#section-cases',
            navigate: true,
        );
    }
}
