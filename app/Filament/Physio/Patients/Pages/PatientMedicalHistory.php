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
use App\Domains\Patients\Exceptions\ClinicalHistoryRequiredFieldException;
use App\Domains\Patients\DTO\MedicalHistory\UpdateMedicalHistoryData;
use App\Domains\Patients\Interface\Services\IMedicalHistoryService;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\MedicalHistory;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Requests\StoreMedicalHistoryRecordRequest;
use App\Domains\Patients\Requests\UpdateMedicalHistoryRecordRequest;
use App\Filament\Physio\Concerns\BuildsPhysioPatientBreadcrumbs;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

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

    public int $chronicPage = 1;

    public int $allergyPage = 1;

    public int $chronicPerPage = 10;

    public int $allergyPerPage = 10;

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

        if ($section === 'chronic') {
            $this->chronicPage = $this->chronicLastPage;
        } else {
            $this->allergyPage = $this->allergyLastPage;
        }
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
        $this->validateMedicalHistory(
            StoreMedicalHistoryRecordRequest::chronicRules(),
            StoreMedicalHistoryRecordRequest::messages(),
        );

        $data = new CreateMedicalHistoryData(
            patientUserId: $this->patient->user_id,
            chronicDisease: trim((string) $this->form_chronic_disease),
            allergies: null,
            since: $this->emptyToNull($this->form_since),
            notes: $this->emptyToNull($this->form_notes),
        );

        try {
            app(CreateMedicalHistoryAction::class)->execute($data);
        } catch (ClinicalHistoryRequiredFieldException $exception) {
            $this->notifyError($exception->getMessage());

            return;
        }

        $this->finishSave('Chronic condition added.', 'chronic');
    }

    public function saveAllergy(): void
    {
        $this->authorize('update', $this->patient);
        $this->validateMedicalHistory(
            StoreMedicalHistoryRecordRequest::allergyRules(),
            StoreMedicalHistoryRecordRequest::messages(),
        );

        $data = new CreateMedicalHistoryData(
            patientUserId: $this->patient->user_id,
            chronicDisease: null,
            allergies: trim((string) $this->form_allergies),
            since: $this->emptyToNull($this->form_since),
            notes: $this->emptyToNull($this->form_notes),
        );

        try {
            app(CreateMedicalHistoryAction::class)->execute($data);
        } catch (ClinicalHistoryRequiredFieldException $exception) {
            $this->notifyError($exception->getMessage());

            return;
        }

        $this->finishSave('Allergy added.', 'allergy');
    }

    public function edit(int $id): void
    {
        $this->authorize('update', $this->patient);

        $record = $this->findOwnedRecord($id);
        if (! $record instanceof MedicalHistory) {
            $this->notifyError('Record not found.');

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

        if (filled($record->chronic_disease)) {
            $this->focusChronicPageForRecord($id);
        } else {
            $this->focusAllergyPageForRecord($id);
        }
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
            $this->notifyError('Record not found.');

            return;
        }

        $isChronic = filled($record->chronic_disease);

        $this->validateMedicalHistory(
            $isChronic
                ? UpdateMedicalHistoryRecordRequest::chronicRules()
                : UpdateMedicalHistoryRecordRequest::allergyRules(),
            UpdateMedicalHistoryRecordRequest::messages(),
        );

        $data = new UpdateMedicalHistoryData(
            chronicDisease: $isChronic ? trim((string) $this->editForm_chronic_disease) : null,
            allergies: $isChronic ? null : trim((string) $this->editForm_allergies),
            since: $this->emptyToNull($this->editForm_since),
            notes: $this->emptyToNull($this->editForm_notes),
        );

        try {
            app(UpdateMedicalHistoryAction::class)->execute($record, $data);
        } catch (ClinicalHistoryRequiredFieldException $exception) {
            $this->notifyError($exception->getMessage());

            return;
        }

        $this->editingId = null;
        $this->loadRecords();
        $this->notifySuccess($isChronic ? 'Chronic condition updated.' : 'Allergy updated.');
    }

    public function confirmDelete(int $id): void
    {
        $this->authorize('update', $this->patient);
        $this->deletingId = $id;
        $this->editingId = null;
        $this->showAddForm = false;

        $record = $this->findOwnedRecord($id);
        if ($record instanceof MedicalHistory) {
            if (filled($record->chronic_disease)) {
                $this->focusChronicPageForRecord($id);
            } else {
                $this->focusAllergyPageForRecord($id);
            }
        }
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
            $this->notifyError('Record not found.');

            return;
        }

        $isChronic = filled($record->chronic_disease);

        app(DeleteMedicalHistoryAction::class)->execute($record);

        $this->deletingId = null;
        $this->loadRecords();
        $this->notifySuccess($isChronic ? 'Chronic condition deleted.' : 'Allergy deleted.');
    }

    public function getChronicRecordsProperty(): SupportCollection
    {
        return $this->records
            ->filter(static fn (MedicalHistory $record): bool => filled($record->chronic_disease))
            ->values();
    }

    public function getAllergyRecordsProperty(): SupportCollection
    {
        return $this->records
            ->filter(static fn (MedicalHistory $record): bool => filled($record->allergies))
            ->values();
    }

    public function getChronicTotalProperty(): int
    {
        return $this->chronicRecords->count();
    }

    public function getAllergyTotalProperty(): int
    {
        return $this->allergyRecords->count();
    }

    public function getChronicLastPageProperty(): int
    {
        return max(1, (int) ceil($this->chronicTotal / max(1, $this->chronicPerPage)));
    }

    public function getAllergyLastPageProperty(): int
    {
        return max(1, (int) ceil($this->allergyTotal / max(1, $this->allergyPerPage)));
    }

    public function getEffectiveChronicPageProperty(): int
    {
        return max(1, min($this->chronicPage, $this->chronicLastPage));
    }

    public function getEffectiveAllergyPageProperty(): int
    {
        return max(1, min($this->allergyPage, $this->allergyLastPage));
    }

    public function getPaginatedChronicRecordsProperty(): SupportCollection
    {
        $offset = ($this->effectiveChronicPage - 1) * $this->chronicPerPage;

        return $this->chronicRecords
            ->slice($offset, $this->chronicPerPage)
            ->values();
    }

    public function getPaginatedAllergyRecordsProperty(): SupportCollection
    {
        $offset = ($this->effectiveAllergyPage - 1) * $this->allergyPerPage;

        return $this->allergyRecords
            ->slice($offset, $this->allergyPerPage)
            ->values();
    }

    public function getChronicRowOffsetProperty(): int
    {
        return ($this->effectiveChronicPage - 1) * $this->chronicPerPage;
    }

    public function getAllergyRowOffsetProperty(): int
    {
        return ($this->effectiveAllergyPage - 1) * $this->allergyPerPage;
    }

    public function nameMaxLength(): int
    {
        return StoreMedicalHistoryRecordRequest::NAME_MAX_LENGTH;
    }

    public function notesMaxLength(): int
    {
        return StoreMedicalHistoryRecordRequest::NOTES_MAX_LENGTH;
    }

    public function sinceDateMax(): string
    {
        return now()->format('Y-m-d');
    }

    public function formatSince(MedicalHistory $record): string
    {
        return $record->since?->format('d M Y') ?? '—';
    }

    public function formatNotesPreview(?string $notes): string
    {
        if (! filled($notes)) {
            return '—';
        }

        return Str::limit(
            (string) $notes,
            StoreMedicalHistoryRecordRequest::TABLE_NOTES_PREVIEW_LENGTH,
        );
    }

    public function gotoChronicPage(int $page): void
    {
        $this->chronicPage = max(1, min($page, $this->chronicLastPage));
    }

    public function gotoAllergyPage(int $page): void
    {
        $this->allergyPage = max(1, min($page, $this->allergyLastPage));
    }

    private function focusChronicPageForRecord(int $recordId): void
    {
        $index = $this->chronicRecords->search(
            static fn (MedicalHistory $record): bool => (int) $record->id === $recordId
        );

        if ($index === false) {
            return;
        }

        $this->chronicPage = (int) floor(((int) $index) / max(1, $this->chronicPerPage)) + 1;
    }

    private function focusAllergyPageForRecord(int $recordId): void
    {
        $index = $this->allergyRecords->search(
            static fn (MedicalHistory $record): bool => (int) $record->id === $recordId
        );

        if ($index === false) {
            return;
        }

        $this->allergyPage = (int) floor(((int) $index) / max(1, $this->allergyPerPage)) + 1;
    }

    private function finishSave(string $message, string $section): void
    {
        $this->showAddForm = false;
        $this->resetAddForm();
        $this->loadRecords();

        if ($section === 'chronic') {
            $this->chronicPage = $this->chronicLastPage;
        } else {
            $this->allergyPage = $this->allergyLastPage;
        }

        $this->notifySuccess($message);
    }

    /**
     * @param  array<string, array<int, mixed>>  $rules
     * @param  array<string, string>  $messages
     */
    private function validateMedicalHistory(array $rules, array $messages): void
    {
        try {
            $this->validate($rules, $messages);
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        }
    }

    private function notifySuccess(string $message): void
    {
        Notification::make()
            ->title($message)
            ->success()
            ->send();
    }

    private function notifyError(string $message): void
    {
        Notification::make()
            ->title($message)
            ->danger()
            ->send();
    }

    private function notifyValidationFailure(ValidationException $exception): void
    {
        $messages = collect($exception->errors())
            ->flatten()
            ->take(3)
            ->implode("\n");

        Notification::make()
            ->title('Please fix the highlighted fields')
            ->body($messages !== '' ? $messages : null)
            ->danger()
            ->send();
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
