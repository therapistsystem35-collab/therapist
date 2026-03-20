<?php

namespace App\Filament\Physio\Patient;

use App\Filament\Physio\Pages\Patients;
use Filament\Pages\Page;

class PatientCasesPage extends Page
{
    public ?int $patientId = null;

    protected static ?string $navigationLabel = null;

    protected static ?string $slug = 'patient-cases';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.Patient.patient-cases';

    public function mount(): void
    {
        $this->patientId = (int) request()->get('patient_id', 1);
    }

    public function getTitle(): string
    {
        return 'Cases';
    }

    public function getBreadcrumbs(): array
    {
        return [
            route(Patients::getRouteName()) => 'Patients',
            url()->current() . '?patient_id=' . $this->patientId => 'John Anderson',
            null => 'Cases',
        ];
    }
}

