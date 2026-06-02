<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Domains\Patients\Actions\MedicalHistory\CreateMedicalHistoryAction;
use App\Domains\Patients\Actions\MedicalHistory\DeleteMedicalHistoryAction;
use App\Domains\Patients\Actions\MedicalHistory\UpdateMedicalHistoryAction;
use App\Domains\Patients\DTO\MedicalHistory\CreateMedicalHistoryData;
use App\Domains\Patients\DTO\MedicalHistory\UpdateMedicalHistoryData;
use App\Domains\Patients\Interface\Services\IMedicalHistoryService;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\MedicalHistory;
use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Patients\Models\Patient;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;

class PatientMedicalHistory extends Page
{
    use AuthorizesPhysioPatientAccess;
    use DecryptsRouteIds;

    public string $encryptedPatientId = '';

    protected static ?string $slug = 'patients/medical-history';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = '';

    protected ?string $heading = '';

    protected ?string $subheading = '';

    protected string $view = 'filament.physio.patients.folders.medical-history';

    public static function canAccess(): bool
    {
        return auth()->user()?->isPhysioTherapist() ?? false;
    }

    public Patient $patient;

    public Collection $records;

    public bool $showAddForm = false;

    public string $activeSection = 'chronic';

    public ?string $form_chronic_disease = null;

    public ?string $form_allergies = null;

    public ?string $form_notes = null;

    public ?string $form_since = null;

    public ?int $editingId = null;

    public ?string $editForm_chronic_disease = null;

    public ?string $editForm_allergies = null;

    public ?string $editForm_notes = null;

    public ?string $editForm_since = null;

    public ?int $deletingId = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $patientId = $this->decryptPatientId();
        $this->encryptedPatientId = EncryptedId::encode($patientId);
        $this->authorizePatientOwnership($patientId);

        $patient = app(IPatientService::class)
            ->findForTherapist($patientId, $this->therapistUserId());
        if (! $patient) {
            abort(404);
        }

        $this->patient = $patient;
        $this->authorize('view', $this->patient);

        $this->loadRecords();
    }

    public function loadRecords(): void
    {
        $this->records = app(IMedicalHistoryService::class)
            ->listForPatient($this->patient->user_id);
    }

    public function showAdd(string $section = 'chronic'): void
    {
        $this->authorize('update', $this->patient);
        $this->activeSection = $section;
        $this->showAddForm = true;
        $this->editingId = null;
        $this->resetAddForm();
    }

    public function cancelAdd(): void
    {
        $this->showAddForm = false;
        $this->resetAddForm();
    }

    public function resetAddForm(): void
    {
        $this->form_chronic_disease = null;
        $this->form_allergies = null;
        $this->form_notes = null;
        $this->form_since = null;
    }

    public function save(): void
    {
        $this->authorize('update', $this->patient);

        if (filled($this->form_chronic_disease)) {
            $this->validate([
                'form_chronic_disease' => ['required', 'string', 'max:500'],
                'form_since' => ['nullable', 'date'],
                'form_notes' => ['nullable', 'string', 'max:2000'],
            ]);
        } elseif (filled($this->form_allergies)) {
            $this->validate([
                'form_allergies' => ['required', 'string', 'max:500'],
                'form_since' => ['nullable', 'date'],
                'form_notes' => ['nullable', 'string', 'max:2000'],
            ]);
        } else {
            $field = $this->activeSection === 'allergy' ? 'form_allergies' : 'form_chronic_disease';
            $this->addError($field, $this->activeSection === 'allergy'
                ? 'Enter an allergy name.'
                : 'Enter a condition name.');

            return;
        }

        $data = new CreateMedicalHistoryData(
            patientUserId: $this->patient->user_id,
            chronicDisease: $this->form_chronic_disease,
            allergies: $this->form_allergies,
            since: $this->form_since,
            notes: $this->form_notes,
        );

        app(CreateMedicalHistoryAction::class)->execute($data);

        $this->showAddForm = false;
        $this->resetAddForm();
        $this->loadRecords();
        $this->dispatch('notify', message: 'Medical history record added.');
    }

    public function edit(int $id): void
    {
        $this->authorize('update', $this->patient);

        $record = app(IMedicalHistoryService::class)->findById($id);
        if (! $record instanceof MedicalHistory || $record->user_id !== $this->patient->user_id) {
            return;
        }

        $this->editingId = $id;
        $this->showAddForm = false;
        $this->editForm_chronic_disease = $record->chronic_disease;
        $this->editForm_allergies = $record->allergies;
        $this->editForm_notes = $record->notes;
        $this->editForm_since = $record->since?->format('Y-m-d');
    }

    public function cancelEdit(): void
    {
        $this->editingId = null;
    }

    public function update(): void
    {
        $this->authorize('update', $this->patient);

        $record = app(IMedicalHistoryService::class)
            ->findById((int) $this->editingId);
        if (! $record instanceof MedicalHistory || $record->user_id !== $this->patient->user_id) {
            return;
        }

        if (filled($record->chronic_disease)) {
            $this->validate([
                'editForm_chronic_disease' => ['required', 'string', 'max:500'],
                'editForm_since' => ['nullable', 'date'],
                'editForm_notes' => ['nullable', 'string', 'max:2000'],
            ]);
        } else {
            $this->validate([
                'editForm_allergies' => ['required', 'string', 'max:500'],
                'editForm_since' => ['nullable', 'date'],
                'editForm_notes' => ['nullable', 'string', 'max:2000'],
            ]);
        }

        $data = new UpdateMedicalHistoryData(
            chronicDisease: $this->editForm_chronic_disease,
            allergies: $this->editForm_allergies,
            since: $this->editForm_since,
            notes: $this->editForm_notes,
        );

        app(UpdateMedicalHistoryAction::class)->execute($record, $data);

        $this->editingId = null;
        $this->loadRecords();
        $this->dispatch('notify', message: 'Medical history updated.');
    }

    public function confirmDelete(int $id): void
    {
        $this->authorize('update', $this->patient);
        $this->deletingId = $id;
    }

    public function cancelDelete(): void
    {
        $this->deletingId = null;
    }

    public function delete(): void
    {
        $this->authorize('update', $this->patient);

        $record = app(IMedicalHistoryService::class)
            ->findById((int) $this->deletingId);
        if (! $record instanceof MedicalHistory || $record->user_id !== $this->patient->user_id) {
            return;
        }

        app(DeleteMedicalHistoryAction::class)->execute($record);

        $this->deletingId = null;
        $this->loadRecords();
        $this->dispatch('notify', message: 'Record deleted.');
    }
}
