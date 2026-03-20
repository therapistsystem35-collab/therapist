<?php

namespace App\Filament\Physio\Patient;

use App\Filament\Physio\Pages\Patients;
use Filament\Pages\Page;

class PatientMedicalHistoryPage extends Page
{
    public ?int $patientId = null;

    protected static ?string $navigationLabel = null;

    protected static ?string $slug = 'patient-medical-history';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.Patient.patient-medical-history';

    public function mount(): void
    {
        $this->patientId = (int) request()->get('patient_id', 1);
    }

    public function getTitle(): string
    {
        return 'Medical History';
    }

    public function getBreadcrumbs(): array
    {
        return [
            route(Patients::getRouteName()) => 'Patients',
            PatientProfile::getUrl(['patient_id' => $this->patientId]) => 'John Anderson',
            null => 'Medical History',
        ];
    }
}

