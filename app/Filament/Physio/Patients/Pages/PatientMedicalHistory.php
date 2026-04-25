<?php

namespace App\Filament\Physio\Patients\Pages;

use App\Filament\Physio\Pages\PatientsList;
use Filament\Pages\Page;

class PatientMedicalHistory extends Page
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
            route(PatientsList::getRouteName()) => 'Patients',
            PatientProfile::getUrl(['patient_id' => $this->patientId]) => 'John Anderson',
            null => 'Medical History',
        ];
    }
}

