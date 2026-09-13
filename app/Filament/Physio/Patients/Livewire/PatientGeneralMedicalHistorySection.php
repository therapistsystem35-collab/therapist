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
use App\Filament\Physio\Patients\Concerns\ManagesPatientGeneralMedicalHistory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Component;

final class PatientGeneralMedicalHistorySection extends Component
{
    use AuthorizesPhysioPatientAccess;
    use ClearsMedicalHistorySiblingUi;
    use HostsMedicalHistorySection;
    use ManagesPatientGeneralMedicalHistory;
    use NotifiesWithFilament;

    public Patient $patient;

    public string $encryptedPatientId = '';

    /** @var array<string, bool> */
    public array $loadedSections = [];

    /** @var 'chronic'|'allergy' */
    public string $panel = 'chronic';

    public function mount(string $encryptedPatientId, string $panel = 'chronic'): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);
        abort_unless(in_array($panel, ['chronic', 'allergy'], true), 404);

        $this->encryptedPatientId = $encryptedPatientId;
        $this->panel = $panel;
        $this->activeSection = $panel;

        $patientId = EncryptedId::decode($encryptedPatientId);
        $this->authorizePatientOwnership($patientId);

        $patient = app(PatientService::class)
            ->findForTherapist($patientId, $this->therapistUserId());
        if (! $patient instanceof Patient) {
            abort(404);
        }

        $this->patient = $patient;
        $this->authorize('view', $this->patient);

        $this->chronicRecords = new Collection;
        $this->allergyRecords = new Collection;

        if ($panel === 'chronic') {
            $this->reloadChronicSection();
            $this->loadedSections['chronic'] = true;
        } else {
            $this->reloadAllergySection();
            $this->loadedSections['allergy'] = true;
        }
    }

    public function showAdd(string $section = 'chronic'): void
    {
        $this->authorize('update', $this->patient);
        $this->clearSiblingClinicalUiState();
        $this->activeSection = $section;
        $this->showAddForm = true;
        $this->editingId = null;
        $this->deletingId = null;
        $this->resetAddForm();

        if ($section === 'chronic') {
            $this->chronicPage = $this->chronicLastPage;
            $this->loadChronicPage();
        } elseif ($section === 'allergy') {
            $this->allergyPage = $this->allergyLastPage;
            $this->loadAllergyPage();
        }
    }

    public function cancelAdd(): void
    {
        $this->showAddForm = false;
        $this->resetAddForm();
    }

    public function resetAddForm(): void
    {
        $this->resetNamedAddFormFields([
            'form_chronic_disease',
            'form_allergies',
            'form_chronic_notes',
            'form_allergy_notes',
            'form_chronic_since',
            'form_allergy_since',
        ]);
    }

    public function render(): View
    {
        $mhQuickAddBlocked = $this->showAddForm
            || $this->editingId !== null
            || $this->deletingId !== null;

        return view('filament.physio.patients.livewire.patient-general-medical-history-section', [
            'mhQuickAddBlocked' => $mhQuickAddBlocked,
            'panel' => $this->panel,
        ]);
    }
}
