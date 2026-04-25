<?php

namespace App\Filament\Physio\Patients\Pages;

use App\Filament\Physio\Pages\PatientsList;
use Filament\Pages\Page;

class PatientCases extends Page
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
            route(PatientsList::getRouteName()) => 'Patients',
            url()->current() . '?patient_id=' . $this->patientId => 'John Anderson',
            null => 'Cases',
        ];
    }
}

