<?php

namespace App\Filament\Physio\Patient;

use App\Filament\Physio\Pages\Patients;
use Filament\Pages\Page;

class PatientCaseDetailsPage extends Page
{
    public ?int $patientId = null;

    protected static ?string $navigationLabel = null;

    protected static ?string $slug = 'patient-case-details';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.Patient.patient-case-details';

    public function mount(): void
    {
        $this->patientId = (int) request()->get('patient_id', 1);
    }

    public function getTitle(): string
    {
        return 'Case Details';
    }

    public function getBreadcrumbs(): array
    {
        return [
            route(Patients::getRouteName()) => 'Patients',
            PatientProfile::getUrl(['patient_id' => $this->patientId]) => 'John Anderson',
            PatientCasesPage::getUrl(['patient_id' => $this->patientId]) => 'Cases',
            null => 'Case Details',
        ];
    }
}

