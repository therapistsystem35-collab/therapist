<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Filament\Physio\Pages\PatientsList;
use Filament\Pages\Page;

class PatientNotes extends Page
{
    use AuthorizesPhysioPatientAccess;
    use DecryptsRouteIds;

    public string $encryptedPatientId = '';

    private int $patientId = 0;

    protected static ?string $navigationLabel = null;

    protected static ?string $slug = 'patient-notes';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.patients.patient-notes';

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->patientId = $this->decryptPatientId();
        $this->encryptedPatientId = EncryptedId::encode($this->patientId);
        $this->authorizePatientOwnership($this->patientId);
    }

    public function getTitle(): string
    {
        return 'Notes';
    }

    public function getBreadcrumbs(): array
    {
        $patientName = 'John Anderson';
        $patient = app(IPatientService::class)
            ->findForTherapist($this->patientId, $this->therapistUserId());

        if ($patient !== null) {
            $patientName = $patient->fullName();
        }

        return [
            route(PatientsList::getRouteName()) => 'Patients',
            PatientProfile::getUrl(['patient_id' => $this->encryptedPatientId]) => $patientName,
            null => 'Notes',
        ];
    }
}
