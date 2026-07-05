<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Patients\Actions\MedicalHistory\CreateMedicalHistoryAction;
use App\Domains\Patients\Actions\MedicalHistory\DeleteMedicalHistoryAction;
use App\Domains\Patients\Actions\MedicalHistory\UpdateMedicalHistoryAction;
use App\Domains\Patients\DTO\MedicalHistory\CreateMedicalHistoryData;
use App\Domains\Patients\DTO\MedicalHistory\UpdateMedicalHistoryData;
use App\Domains\Patients\Interface\Services\IMedicalHistoryService;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\MedicalHistory;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Requests\StoreMedicalHistoryRecordRequest;
use App\Domains\Patients\Requests\UpdateMedicalHistoryRecordRequest;
use App\Filament\Physio\Concerns\BuildsPhysioPatientBreadcrumbs;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;

class PatientMedicalHistory extends Page
{
    use AuthorizesPhysioPatientAccess;
    use BuildsPhysioPatientBreadcrumbs;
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
        $this->encryptedPatientId = $this->encryptedPatientIdFromRequest($patientId);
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

    /**
     * @return list<array{label: string, url: string|null}>
     */
    public function getPageBreadcrumbItems(): array
    {
        return $this->patientSectionPageBreadcrumbItems(
            $this->patient,
            $this->encryptedPatientId,
            'Medical History',
        );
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
        $this->deletingId = null;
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

    public function saveChronicCondition(): void
    {
        $this->authorize('update', $this->patient);
        $this->validate(StoreMedicalHistoryRecordRequest::chronicRules());

        $data = new CreateMedicalHistoryData(
            patientUserId: $this->patient->user_id,
            chronicDisease: trim((string) $this->form_chronic_disease),
            allergies: null,
            since: $this->emptyToNull($this->form_since),
            notes: $this->emptyToNull($this->form_notes),
        );

        app(CreateMedicalHistoryAction::class)->execute($data);

        $this->finishSave('Chronic condition added.');
    }

    public function saveAllergy(): void
    {
        $this->authorize('update', $this->patient);
        $this->validate(StoreMedicalHistoryRecordRequest::allergyRules());

        $data = new CreateMedicalHistoryData(
            patientUserId: $this->patient->user_id,
            chronicDisease: null,
            allergies: trim((string) $this->form_allergies),
            since: $this->emptyToNull($this->form_since),
            notes: $this->emptyToNull($this->form_notes),
        );

        app(CreateMedicalHistoryAction::class)->execute($data);

        $this->finishSave('Allergy added.');
    }

    public function edit(int $id): void
    {
        $this->authorize('update', $this->patient);

        $record = $this->findOwnedRecord($id);
        if (! $record instanceof MedicalHistory) {
            return;
        }

        $this->editingId = $id;
        $this->showAddForm = false;
        $this->deletingId = null;
        $this->activeSection = filled($record->chronic_disease) ? 'chronic' : 'allergy';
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

        $record = $this->findOwnedRecord((int) $this->editingId);
        if (! $record instanceof MedicalHistory) {
            return;
        }

        $isChronic = filled($record->chronic_disease);

        $this->validate(
            $isChronic
                ? UpdateMedicalHistoryRecordRequest::chronicRules()
                : UpdateMedicalHistoryRecordRequest::allergyRules()
        );

        $data = new UpdateMedicalHistoryData(
            chronicDisease: $isChronic ? trim((string) $this->editForm_chronic_disease) : null,
            allergies: $isChronic ? null : trim((string) $this->editForm_allergies),
            since: $this->emptyToNull($this->editForm_since),
            notes: $this->emptyToNull($this->editForm_notes),
        );

        app(UpdateMedicalHistoryAction::class)->execute($record, $data);

        $this->editingId = null;
        $this->loadRecords();
        $this->dispatch('notify', message: $isChronic ? 'Chronic condition updated.' : 'Allergy updated.');
    }

    public function confirmDelete(int $id): void
    {
        $this->authorize('update', $this->patient);
        $this->deletingId = $id;
        $this->editingId = null;
        $this->showAddForm = false;
    }

    public function cancelDelete(): void
    {
        $this->deletingId = null;
    }

    public function delete(): void
    {
        $this->authorize('update', $this->patient);

        $record = $this->findOwnedRecord((int) $this->deletingId);
        if (! $record instanceof MedicalHistory) {
            return;
        }

        app(DeleteMedicalHistoryAction::class)->execute($record);

        $this->deletingId = null;
        $this->loadRecords();
        $this->dispatch('notify', message: 'Record deleted.');
    }

    private function finishSave(string $message): void
    {
        $this->showAddForm = false;
        $this->resetAddForm();
        $this->loadRecords();
        $this->dispatch('notify', message: $message);
    }

    private function findOwnedRecord(int $id): ?MedicalHistory
    {
        $record = app(IMedicalHistoryService::class)->findById($id);
        if (! $record instanceof MedicalHistory || $record->user_id !== $this->patient->user_id) {
            return null;
        }

        return $record;
    }

    private function emptyToNull(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
