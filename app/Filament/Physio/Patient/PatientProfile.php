<?php

namespace App\Filament\Physio\Patient;

use App\Filament\Physio\Pages\Patients;
use App\Filament\Physio\Patient\Support\PatientFolderStore;
use Filament\Pages\Page;

class PatientProfile extends Page
{
    public ?int $patientId = null;
    public array $folders = [];
    public string $patientName = 'John Anderson';

    protected static ?string $navigationLabel = null;

    protected static ?string $slug = 'patients/profile';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.profile';

    public function mount(): void
    {
        $this->patientId = (int) request()->get('patient_id', 1);
        $this->folders = PatientFolderStore::all($this->patientId);
    }

    public function getBreadcrumbs(): array
    {
        return [
            route(Patients::getRouteName()) => 'Patients',
            null => $this->patientName,
        ];
    }
}

