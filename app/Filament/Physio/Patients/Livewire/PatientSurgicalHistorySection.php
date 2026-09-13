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
use App\Filament\Physio\Patients\Concerns\ManagesPatientSurgicalHistory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\On;
use Livewire\Component;

final class PatientSurgicalHistorySection extends Component
{
    use AuthorizesPhysioPatientAccess;
    use ClearsMedicalHistorySiblingUi;
    use HostsMedicalHistorySection;
    use ManagesPatientSurgicalHistory;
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
        $this->activeSection = 'surgical';

        $patientId = EncryptedId::decode($encryptedPatientId);
        $this->authorizePatientOwnership($patientId);

        $patient = app(PatientService::class)
            ->findForTherapist($patientId, $this->therapistUserId());
        if (! $patient instanceof Patient) {
            abort(404);
        }

        $this->patient = $patient;
        $this->authorize('view', $this->patient);

        $this->surgicalRecords = new Collection;

        if ($this->eagerLoad) {
            $this->ensureSurgicalSectionLoaded();
        }
    }

    #[On('load-mh-section')]
    public function handleLoadMhSection(?string $section = null): void
    {
        if ($section !== 'surgical') {
            return;
        }

        $this->ensureSurgicalSectionLoaded();
    }

    public function showAdd(string $section = 'surgical'): void
    {
        $this->authorize('update', $this->patient);
        $this->activeSection = $section;
        $this->showAddForm = true;
        $this->surgicalEditingId = null;
        $this->surgicalDeletingId = null;
        $this->clearSiblingClinicalUiState();
        $this->resetAddForm();
        $this->ensureSurgicalSectionLoaded();
        $this->surgicalPage = $this->surgicalLastPage;
        $this->loadSurgicalPage();
    }

    public function cancelAdd(): void
    {
        $this->showAddForm = false;
        $this->resetAddForm();
    }

    public function resetAddForm(): void
    {
        $this->resetNamedAddFormFields([
            'form_surgery_name',
            'form_surgery_date',
            'form_hospital',
            'form_surgeon',
            'form_surgical_notes',
        ]);
    }

    public function sinceDateMax(): string
    {
        return now()->format('Y-m-d');
    }

    public function render(): View
    {
        $mhQuickAddBlocked = $this->showAddForm
            || $this->surgicalEditingId !== null
            || $this->surgicalDeletingId !== null;

        return view('filament.physio.patients.livewire.patient-surgical-history-section', [
            'mhQuickAddBlocked' => $mhQuickAddBlocked,
        ]);
    }

    private function ensureSurgicalSectionLoaded(): void
    {
        if (($this->loadedSections['surgical'] ?? false) === true) {
            return;
        }

        $this->loadedSections['surgical'] = true;
        $this->reloadSurgicalSection();
    }
}
