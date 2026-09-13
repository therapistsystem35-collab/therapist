<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Livewire;

use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientService;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Patients\Concerns\GuardsClosedPhysioCase;
use App\Filament\Physio\Patients\Concerns\ManagesPatientCaseFieldModals;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

final class PatientCaseFieldModals extends Component
{
    use AuthorizesPhysioPatientAccess;
    use GuardsClosedPhysioCase;
    use ManagesPatientCaseFieldModals;
    use NotifiesWithFilament;

    #[Locked]
    public int $patientId = 0;

    #[Locked]
    public int $caseId = 0;

    public string $encryptedPatientId = '';

    public function getPatientProperty(): ?Patient
    {
        if ($this->patientId <= 0) {
            return null;
        }

        return app(PatientService::class)
            ->findForTherapist($this->patientId, $this->therapistUserId());
    }

    public function getCaseProperty(): ?Injury
    {
        if ($this->caseId <= 0 || $this->patientId <= 0) {
            return null;
        }

        $patient = $this->patient;
        if ($patient === null) {
            return null;
        }

        return app(InjuryService::class)
            ->findForPatient($this->caseId, (int) $patient->user_id);
    }

    #[On('open-edit-case')]
    public function handleOpenEditCase(): void
    {
        $this->editCaseInfo();
    }

    #[On('open-edit-case-notes')]
    public function handleOpenEditCaseNotes(): void
    {
        $this->openEditCaseNotes();
    }

    #[On('open-edit-case-referral')]
    public function handleOpenEditCaseReferral(): void
    {
        $this->openEditCaseReferral();
    }

    #[On('open-edit-case-activities')]
    public function handleOpenEditCaseActivities(): void
    {
        $this->openEditCaseActivities();
    }

    #[On('open-edit-case-discharge')]
    public function handleOpenEditCaseDischarge(): void
    {
        $this->openEditCaseDischargeSummary();
    }

    #[On('open-close-case')]
    public function handleOpenCloseCase(): void
    {
        $this->openCloseCaseModal();
    }

    public function render(): View
    {
        return view('filament.physio.patients.livewire.patient-case-field-modals');
    }
}
