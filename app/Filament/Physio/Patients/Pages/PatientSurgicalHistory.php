<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Patients\Actions\SurgicalHistory\CreateSurgicalHistoryAction;
use App\Domains\Patients\Actions\SurgicalHistory\DeleteSurgicalHistoryAction;
use App\Domains\Patients\Actions\SurgicalHistory\UpdateSurgicalHistoryAction;
use App\Domains\Patients\DTO\SurgicalHistory\CreateSurgicalHistoryData;
use App\Domains\Patients\DTO\SurgicalHistory\UpdateSurgicalHistoryData;
use App\Domains\Patients\Exceptions\ClinicalHistoryRequiredFieldException;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Interface\Services\ISurgicalHistoryService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\SurgicalHistory;
use App\Filament\Physio\Concerns\BuildsPhysioPatientBreadcrumbs;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class PatientSurgicalHistory extends Page
{
    use AuthorizesPhysioPatientAccess;
    use BuildsPhysioPatientBreadcrumbs;
    use DecryptsRouteIds;

    public string $encryptedPatientId = '';

    protected static ?string $slug = 'patients/surgical-history';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = '';

    protected ?string $heading = '';

    protected ?string $subheading = '';

    protected string $view = 'filament.physio.patients.folders.surgical-history';

    public static function canAccess(): bool
    {
        return auth()->user()?->isPhysioTherapist() ?? false;
    }

    public Patient $patient;

    public Collection $records;

    public bool $showAddForm = false;

    public ?string $form_surgery_name = null;

    public ?string $form_surgery_date = null;

    public ?string $form_hospital = null;

    public ?string $form_surgeon = null;

    public ?string $form_notes = null;

    public ?int $editingId = null;

    public ?string $editForm_surgery_name = null;

    public ?string $editForm_surgery_date = null;

    public ?string $editForm_hospital = null;

    public ?string $editForm_surgeon = null;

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
            'Surgical History',
        );
    }

    public function loadRecords(): void
    {
        $this->records = app(ISurgicalHistoryService::class)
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
        $this->form_surgery_name = null;
        $this->form_surgery_date = null;
        $this->form_hospital = null;
        $this->form_surgeon = null;
        $this->form_notes = null;
    }

    public function save(): void
    {
        $this->authorize('update', $this->patient);

        $this->validateSurgicalHistory([
            'form_surgery_name' => ['required', 'string', 'max:255'],
            'form_surgery_date' => ['nullable', 'date'],
            'form_hospital' => ['nullable', 'string', 'max:255'],
            'form_surgeon' => ['nullable', 'string', 'max:255'],
            'form_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $data = new CreateSurgicalHistoryData(
            patientUserId: $this->patient->user_id,
            surgeryName: (string) $this->form_surgery_name,
            surgeryDate: $this->form_surgery_date,
            hospital: $this->form_hospital,
            surgeon: $this->form_surgeon,
            notes: $this->form_notes,
        );

        try {
            app(CreateSurgicalHistoryAction::class)->execute($data);
        } catch (ClinicalHistoryRequiredFieldException $exception) {
            $this->notifyError($exception->getMessage());

            return;
        }

        $this->showAddForm = false;
        $this->resetAddForm();
        $this->loadRecords();
        $this->notifySuccess('Surgical history record added.');
    }

    public function edit(int $id): void
    {
        $this->authorize('update', $this->patient);

        $record = $this->findOwnedRecord($id);
        if (! $record instanceof SurgicalHistory) {
            $this->notifyError('Record not found.');

            return;
        }

        $this->editingId = $id;
        $this->showAddForm = false;
        $this->deletingId = null;
        $this->editForm_surgery_name = $record->surgery_name;
        $this->editForm_surgery_date = $record->surgery_date?->format('Y-m-d');
        $this->editForm_hospital = $record->hospital;
        $this->editForm_surgeon = $record->surgeon;
        $this->editForm_notes = $record->notes;
    }

    public function cancelEdit(): void
    {
        $this->editingId = null;
    }

    public function update(): void
    {
        $this->authorize('update', $this->patient);

        $this->validateSurgicalHistory([
            'editForm_surgery_name' => ['required', 'string', 'max:255'],
            'editForm_surgery_date' => ['nullable', 'date'],
            'editForm_hospital' => ['nullable', 'string', 'max:255'],
            'editForm_surgeon' => ['nullable', 'string', 'max:255'],
            'editForm_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $record = $this->findOwnedRecord((int) $this->editingId);
        if (! $record instanceof SurgicalHistory) {
            $this->notifyError('Record not found.');

            return;
        }

        $data = new UpdateSurgicalHistoryData(
            surgeryName: (string) $this->editForm_surgery_name,
            surgeryDate: $this->editForm_surgery_date,
            hospital: $this->editForm_hospital,
            surgeon: $this->editForm_surgeon,
            notes: $this->editForm_notes,
        );

        try {
            app(UpdateSurgicalHistoryAction::class)->execute($record, $data);
        } catch (ClinicalHistoryRequiredFieldException $exception) {
            $this->notifyError($exception->getMessage());

            return;
        }

        $this->editingId = null;
        $this->loadRecords();
        $this->notifySuccess('Surgical history updated.');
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
        if (! $record instanceof SurgicalHistory) {
            $this->notifyError('Record not found.');

            return;
        }

        app(DeleteSurgicalHistoryAction::class)->execute($record);

        $this->deletingId = null;
        $this->loadRecords();
        $this->notifySuccess('Surgical history record deleted.');
    }

    /**
     * @param  array<string, array<int, mixed>>  $rules
     */
    private function validateSurgicalHistory(array $rules): void
    {
        try {
            $this->validate($rules);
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

    private function findOwnedRecord(int $id): ?SurgicalHistory
    {
        $record = app(ISurgicalHistoryService::class)->findById($id);
        if (! $record instanceof SurgicalHistory || $record->user_id !== $this->patient->user_id) {
            return null;
        }

        return $record;
    }
}
