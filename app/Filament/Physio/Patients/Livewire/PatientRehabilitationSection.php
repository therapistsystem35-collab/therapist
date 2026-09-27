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
use App\Filament\Physio\Patients\Concerns\ManagesPatientRehabilitation;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\On;
use Livewire\Component;

final class PatientRehabilitationSection extends Component
{
    use AuthorizesPhysioPatientAccess;
    use ClearsMedicalHistorySiblingUi;
    use HostsMedicalHistorySection;
    use ManagesPatientRehabilitation;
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
        $this->activeSection = 'rehab';

        $patientId = EncryptedId::decode($encryptedPatientId);
        $this->authorizePatientOwnership($patientId);

        $patient = app(PatientService::class)
            ->findForTherapist($patientId, $this->therapistUserId());
        if (! $patient instanceof Patient) {
            abort(404);
        }

        $this->patient = $patient;
        $this->authorize('view', $this->patient);

        $this->rehabRecords = new Collection;

        if ($this->eagerLoad) {
            $this->ensureRehabSectionLoaded();
        }
    }

    #[On('load-mh-section')]
    public function handleLoadMhSection(?string $section = null): void
    {
        if ($section !== 'rehab') {
            return;
        }

        $this->ensureRehabSectionLoaded();
    }

    public function showAdd(string $section = 'rehab'): void
    {
        $this->authorize('update', $this->patient);
        $this->clearSiblingClinicalUiState();
        $this->activeSection = $section;
        $this->showAddForm = true;
        $this->rehabEditingId = null;
        $this->rehabDeletingId = null;
        $this->resetAddForm();
        $this->ensureRehabSectionLoaded();
        $this->rehabPage = $this->rehabLastPage;
        $this->loadRehabPage();
    }

    public function cancelAdd(): void
    {
        $this->showAddForm = false;
        $this->resetAddForm();
    }

    public function resetAddForm(): void
    {
        $this->resetNamedAddFormFields([
            'form_rehab_notes',
            'form_condition',
            'form_treatment_type',
            'form_duration',
            'form_clinic',
        ]);
    }

    public function render(): View
    {
        $mhQuickAddBlocked = $this->showAddForm
            || $this->rehabEditingId !== null
            || $this->rehabDeletingId !== null;

        return view('filament.physio.patients.livewire.patient-rehabilitation-section', [
            'mhQuickAddBlocked' => $mhQuickAddBlocked,
        ]);
    }

    private function ensureRehabSectionLoaded(): void
    {
        if (($this->loadedSections['rehab'] ?? false) === true) {
            return;
        }

        $this->loadedSections['rehab'] = true;
        $this->reloadRehabSection();
    }
}
