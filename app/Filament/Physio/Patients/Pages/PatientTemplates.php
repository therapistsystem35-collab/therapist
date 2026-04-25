<?php

namespace App\Filament\Physio\Patients\Pages;

use App\Filament\Physio\Pages\PatientsList;
use Filament\Pages\Page;

class PatientTemplates extends Page
{
    public ?int $patientId = null;

    protected static ?string $navigationLabel = null;

    protected static ?string $slug = 'patient-templates';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.Patient.patient-templates';

    public function mount(): void
    {
        $this->patientId = (int) request()->get('patient_id', 1);
    }

    public function getTitle(): string
    {
        return 'Templates';
    }

    public function getBreadcrumbs(): array
    {
        return [
            route(PatientsList::getRouteName()) => 'Patients',
            PatientProfile::getUrl(['patient_id' => $this->patientId]) => 'John Anderson',
            null => 'Templates',
        ];
    }
}

