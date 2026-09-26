<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Livewire;

use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientService;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Patients\Concerns\ManagesSubjectiveClinicalIntake;
use App\Filament\Physio\Patients\Concerns\PersistsSubjectiveProfileSection;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class SubjectiveClinicalIntakeSection extends Component
{
    use AuthorizesPhysioPatientAccess;
    use ManagesSubjectiveClinicalIntake;
    use NotifiesWithFilament;
    use PersistsSubjectiveProfileSection;

    public string $encryptedPatientId = '';

    #[Locked]
    public int $patientId = 0;

    public function mount(string $encryptedPatientId): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->encryptedPatientId = $encryptedPatientId;
        $this->patientId = EncryptedId::decode($encryptedPatientId);
        $this->authorizePatientOwnership($this->patientId);

        $patient = app(PatientService::class)
            ->findForTherapist($this->patientId, $this->therapistUserId());
        if (! $patient instanceof Patient) {
            abort(404);
        }

        $this->authorize('view', $patient);
        $this->fillProfileFormFromPatient($patient);
    }

    public function render(): View
    {
        return view('filament.physio.patients.livewire.subjective-clinical-intake-section');
    }
}
