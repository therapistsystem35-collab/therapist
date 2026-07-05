<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Domains\Patients\Actions\Rehabilitation\CreateRehabilitationAction;
use App\Domains\Patients\Actions\Rehabilitation\DeleteRehabilitationAction;
use App\Domains\Patients\Actions\Rehabilitation\UpdateRehabilitationAction;
use App\Domains\Patients\DTO\Rehabilitation\CreateRehabilitationData;
use App\Domains\Patients\DTO\Rehabilitation\UpdateRehabilitationData;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Interface\Services\IRehabilitationService;
use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PreviousRehabilation;
use App\Filament\Physio\Concerns\BuildsPhysioPatientBreadcrumbs;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;

class PatientRehabilitation extends Page
{
    use AuthorizesPhysioPatientAccess;
    use BuildsPhysioPatientBreadcrumbs;
    use DecryptsRouteIds;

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

        $this->validate([
            'form_condition' => ['required', 'string', 'max:255'],
            'form_treatment_type' => ['nullable', 'string', 'max:255'],
            'form_duration' => ['nullable', 'string', 'max:100'],
            'form_clinic' => ['nullable', 'string', 'max:255'],
            'form_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $data = new CreateRehabilitationData(
            patientUserId: $this->patient->user_id,
            condition: (string) $this->form_condition,
            treatmentType: $this->form_treatment_type,
            duration: $this->form_duration,
            clinic: $this->form_clinic,
            notes: $this->form_notes,
        );

        app(CreateRehabilitationAction::class)->execute($data);

        $this->showAddForm = false;
        $this->resetAddForm();
        $this->loadRecords();
        $this->dispatch('notify', message: 'Rehabilitation record added.');
    }

    public function edit(int $id): void
    {
        $this->authorize('update', $this->patient);

        $record = app(IRehabilitationService::class)->findById($id);
        if (! $record instanceof PreviousRehabilation || $record->user_id !== $this->patient->user_id) {
            return;
        }

        $this->editingId = $id;
        $this->showAddForm = false;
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

        $this->validate([
            'editForm_condition' => ['required', 'string', 'max:255'],
            'editForm_treatment_type' => ['nullable', 'string', 'max:255'],
            'editForm_duration' => ['nullable', 'string', 'max:100'],
            'editForm_clinic' => ['nullable', 'string', 'max:255'],
            'editForm_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $record = app(IRehabilitationService::class)
            ->findById((int) $this->editingId);
        if (! $record instanceof PreviousRehabilation || $record->user_id !== $this->patient->user_id) {
            return;
        }

        $data = new UpdateRehabilitationData(
            condition: (string) $this->editForm_condition,
            treatmentType: $this->editForm_treatment_type,
            duration: $this->editForm_duration,
            clinic: $this->editForm_clinic,
            notes: $this->editForm_notes,
        );

        app(UpdateRehabilitationAction::class)->execute($record, $data);

        $this->editingId = null;
        $this->loadRecords();
        $this->dispatch('notify', message: 'Rehabilitation record updated.');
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

        $record = app(IRehabilitationService::class)
            ->findById((int) $this->deletingId);
        if (! $record instanceof PreviousRehabilation || $record->user_id !== $this->patient->user_id) {
            return;
        }

        app(DeleteRehabilitationAction::class)->execute($record);

        $this->deletingId = null;
        $this->loadRecords();
        $this->dispatch('notify', message: 'Record deleted.');
    }
}
