<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Livewire;

use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientService;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Patients\Concerns\ClearsMedicalHistorySiblingUi;
use App\Filament\Physio\Patients\Concerns\HostsMedicalHistorySection;
use App\Filament\Physio\Patients\Concerns\ManagesPatientMedications;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\On;
use Livewire\Component;

final class PatientMedicationsSection extends Component
{
    use AuthorizesPhysioPatientAccess;
    use ClearsMedicalHistorySiblingUi;
    use HostsMedicalHistorySection;
    use ManagesPatientMedications;
    use NotifiesWithFilament;

    public Patient $patient;

    public string $encryptedPatientId = '';

    /** @var array<string, bool> */
    public array $loadedSections = [];

    public bool $eagerLoad = true;

    public function mount(string $encryptedPatientId, bool $eagerLoad = true): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->encryptedPatientId = $encryptedPatientId;
        $this->eagerLoad = $eagerLoad;

        $patientId = EncryptedId::decode($encryptedPatientId);
        $this->authorizePatientOwnership($patientId);

        $patient = app(PatientService::class)
            ->findForTherapist($patientId, $this->therapistUserId());
        if (! $patient instanceof Patient) {
            abort(404);
        }

        $this->patient = $patient;
        $this->authorize('view', $this->patient);

        $this->medicationRecords = new Collection;

        if ($this->eagerLoad) {
            $this->ensureMedicationsSectionLoaded();
        }
    }

    #[On('load-mh-section')]
    public function handleLoadMhSection(?string $section = null): void
    {
        if ($section !== 'medications') {
            return;
        }

        $this->ensureMedicationsSectionLoaded();
    }

    public function render(): View
    {
        $mhQuickAddBlocked = $this->showAddMedication
            || $this->editingMedicationId !== null
            || $this->deletingMedicationId !== null;

        return view('filament.physio.patients.livewire.patient-medications-section', [
            'mhQuickAddBlocked' => $mhQuickAddBlocked,
        ]);
    }

    private function ensureMedicationsSectionLoaded(): void
    {
        if (($this->loadedSections['medications'] ?? false) === true) {
            return;
        }

        $this->reloadMedicationSection();
    }
}
