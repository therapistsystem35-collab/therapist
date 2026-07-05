<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Patients\Actions\Rehabilitation\CreateRehabilitationAction;
use App\Domains\Patients\Actions\Rehabilitation\DeleteRehabilitationAction;
use App\Domains\Patients\Actions\Rehabilitation\UpdateRehabilitationAction;
use App\Domains\Patients\DTO\Rehabilitation\CreateRehabilitationData;
use App\Domains\Patients\DTO\Rehabilitation\UpdateRehabilitationData;
use App\Domains\Patients\Exceptions\ClinicalHistoryRequiredFieldException;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Interface\Services\IRehabilitationService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PreviousRehabilation;
use App\Filament\Physio\Concerns\BuildsPhysioPatientBreadcrumbs;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class PatientRehabilitation extends Page
{
    use AuthorizesPhysioPatientAccess;
    use BuildsPhysioPatientBreadcrumbs;
    use DecryptsRouteIds;

    public const CONDITION_MAX_LENGTH = 255;

    public const TREATMENT_TYPE_MAX_LENGTH = 255;

    public const DURATION_MAX_LENGTH = 100;

    public const CLINIC_MAX_LENGTH = 255;

    public const NOTES_MAX_LENGTH = 2000;

    public string $encryptedPatientId = '';

    protected static ?string $slug = 'patients/rehabilitation';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = '';

    protected ?string $heading = '';

    protected ?string $subheading = '';

    protected string $view = 'filament.physio.patients.folders.rehabilitation';

    public static function canAccess(): bool
    {
        return auth()->user()?->isPhysioTherapist() ?? false;
    }

    public Patient $patient;

    public Collection $records;

    public bool $showAddForm = false;

    public ?string $form_condition = null;

    public ?string $form_treatment_type = null;

    public ?string $form_duration = null;

    public ?string $form_clinic = null;

    public ?string $form_notes = null;

    public ?int $editingId = null;

    public ?string $editForm_condition = null;

    public ?string $editForm_treatment_type = null;

    public ?string $editForm_duration = null;

    public ?string $editForm_clinic = null;

    public ?string $editForm_notes = null;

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
            'Rehabilitation',
        );
    }

    public function loadRecords(): void
    {
        $this->records = app(IRehabilitationService::class)
            ->listForPatient($this->patient->user_id);
    }

    public function showAdd(): void
    {
        $this->authorize('update', $this->patient);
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
        $this->form_condition = null;
        $this->form_treatment_type = null;
        $this->form_duration = null;
        $this->form_clinic = null;
        $this->form_notes = null;
    }

    public function save(): void
    {
        $this->authorize('update', $this->patient);

        $this->validateRehabilitation($this->storeRules());

        $data = new CreateRehabilitationData(
            patientUserId: $this->patient->user_id,
            condition: trim((string) $this->form_condition),
            treatmentType: $this->emptyToNull($this->form_treatment_type),
            duration: $this->emptyToNull($this->form_duration),
            clinic: $this->emptyToNull($this->form_clinic),
            notes: $this->emptyToNull($this->form_notes),
        );

        try {
            app(CreateRehabilitationAction::class)->execute($data);
        } catch (ClinicalHistoryRequiredFieldException $exception) {
            $this->notifyError($exception->getMessage());

            return;
        }

        $this->showAddForm = false;
        $this->resetAddForm();
        $this->loadRecords();
        $this->notifySuccess('Rehabilitation record added.');
    }

    public function edit(int $id): void
    {
        $this->authorize('update', $this->patient);

        $record = $this->findOwnedRecord($id);
        if (! $record instanceof PreviousRehabilation) {
            $this->notifyError('Record not found.');

            return;
        }

        $this->editingId = $id;
        $this->showAddForm = false;
        $this->deletingId = null;
        $this->editForm_condition = $record->condition;
        $this->editForm_treatment_type = $record->treatment_type;
        $this->editForm_duration = $record->duration;
        $this->editForm_clinic = $record->clinic;
        $this->editForm_notes = $record->notes;
    }

    public function cancelEdit(): void
    {
        $this->editingId = null;
    }

    public function update(): void
    {
        $this->authorize('update', $this->patient);

        $this->validateRehabilitation($this->updateRules());

        $record = $this->findOwnedRecord((int) $this->editingId);
        if (! $record instanceof PreviousRehabilation) {
            $this->notifyError('Record not found.');

            return;
        }

        $data = new UpdateRehabilitationData(
            condition: trim((string) $this->editForm_condition),
            treatmentType: $this->emptyToNull($this->editForm_treatment_type),
            duration: $this->emptyToNull($this->editForm_duration),
            clinic: $this->emptyToNull($this->editForm_clinic),
            notes: $this->emptyToNull($this->editForm_notes),
        );

        try {
            app(UpdateRehabilitationAction::class)->execute($record, $data);
        } catch (ClinicalHistoryRequiredFieldException $exception) {
            $this->notifyError($exception->getMessage());

            return;
        }

        $this->editingId = null;
        $this->loadRecords();
        $this->notifySuccess('Rehabilitation record updated.');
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
        if (! $record instanceof PreviousRehabilation) {
            $this->notifyError('Record not found.');

            return;
        }

        app(DeleteRehabilitationAction::class)->execute($record);

        $this->deletingId = null;
        $this->loadRecords();
        $this->notifySuccess('Rehabilitation record deleted.');
    }

    public function conditionMaxLength(): int
    {
        return self::CONDITION_MAX_LENGTH;
    }

    public function treatmentTypeMaxLength(): int
    {
        return self::TREATMENT_TYPE_MAX_LENGTH;
    }

    public function durationMaxLength(): int
    {
        return self::DURATION_MAX_LENGTH;
    }

    public function clinicMaxLength(): int
    {
        return self::CLINIC_MAX_LENGTH;
    }

    public function notesMaxLength(): int
    {
        return self::NOTES_MAX_LENGTH;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function storeRules(): array
    {
        return [
            'form_condition' => ['required', 'string', 'max:'.self::CONDITION_MAX_LENGTH],
            'form_treatment_type' => ['nullable', 'string', 'max:'.self::TREATMENT_TYPE_MAX_LENGTH],
            'form_duration' => ['nullable', 'string', 'max:'.self::DURATION_MAX_LENGTH],
            'form_clinic' => ['nullable', 'string', 'max:'.self::CLINIC_MAX_LENGTH],
            'form_notes' => ['nullable', 'string', 'max:'.self::NOTES_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function updateRules(): array
    {
        return [
            'editForm_condition' => ['required', 'string', 'max:'.self::CONDITION_MAX_LENGTH],
            'editForm_treatment_type' => ['nullable', 'string', 'max:'.self::TREATMENT_TYPE_MAX_LENGTH],
            'editForm_duration' => ['nullable', 'string', 'max:'.self::DURATION_MAX_LENGTH],
            'editForm_clinic' => ['nullable', 'string', 'max:'.self::CLINIC_MAX_LENGTH],
            'editForm_notes' => ['nullable', 'string', 'max:'.self::NOTES_MAX_LENGTH],
        ];
    }

    /**
     * @param  array<string, array<int, mixed>>  $rules
     */
    private function validateRehabilitation(array $rules): void
    {
        try {
            $this->validate($rules, $this->validationMessages());
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        }
    }

    /**
     * @return array<string, string>
     */
    private function validationMessages(): array
    {
        return [
            'form_condition.required' => 'Condition is required.',
            'form_condition.max' => 'Condition may not exceed '.self::CONDITION_MAX_LENGTH.' characters.',
            'editForm_condition.required' => 'Condition is required.',
            'editForm_condition.max' => 'Condition may not exceed '.self::CONDITION_MAX_LENGTH.' characters.',
            'form_treatment_type.max' => 'Treatment type may not exceed '.self::TREATMENT_TYPE_MAX_LENGTH.' characters.',
            'editForm_treatment_type.max' => 'Treatment type may not exceed '.self::TREATMENT_TYPE_MAX_LENGTH.' characters.',
            'form_duration.max' => 'Duration may not exceed '.self::DURATION_MAX_LENGTH.' characters.',
            'editForm_duration.max' => 'Duration may not exceed '.self::DURATION_MAX_LENGTH.' characters.',
            'form_clinic.max' => 'Clinic / facility may not exceed '.self::CLINIC_MAX_LENGTH.' characters.',
            'editForm_clinic.max' => 'Clinic / facility may not exceed '.self::CLINIC_MAX_LENGTH.' characters.',
            'form_notes.max' => 'Notes may not exceed '.self::NOTES_MAX_LENGTH.' characters.',
            'editForm_notes.max' => 'Notes may not exceed '.self::NOTES_MAX_LENGTH.' characters.',
        ];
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

    private function findOwnedRecord(int $id): ?PreviousRehabilation
    {
        $record = app(IRehabilitationService::class)->findById($id);
        if (! $record instanceof PreviousRehabilation || $record->user_id !== $this->patient->user_id) {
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
