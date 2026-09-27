<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use App\Domains\Patients\Actions\Medication\CreateMedicationAction;
use App\Domains\Patients\Actions\Medication\DeleteMedicationAction;
use App\Domains\Patients\Actions\Medication\UpdateMedicationAction;
use App\Domains\Patients\DTO\Medication\CreateMedicationData;
use App\Domains\Patients\DTO\Medication\UpdateMedicationData;
use App\Domains\Patients\Exceptions\MedicationEndDateBeforeStartDateException;
use App\Domains\Patients\Interface\Services\IMedicationService;
use App\Domains\Patients\Models\MedicationHistory;
use App\Domains\Patients\Models\Patient;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;

/**
 * Medication / Antecedents CRUD for Physio patient pages.
 *
 * Host must expose `$this->patient` (Patient|null), `$this->loadedSections`,
 * and `notifySuccess(string)`.
 */
trait ManagesPatientMedications
{
    public bool $showAddMedication = false;

    public string $medForm_name = '';

    public ?string $medForm_dosage = null;

    public ?string $medForm_frequency = null;

    public ?string $medForm_start_date = null;

    public ?string $medForm_end_date = null;

    #[Locked]
    public ?int $editingMedicationId = null;

    public string $medEditForm_name = '';

    public ?string $medEditForm_dosage = null;

    public ?string $medEditForm_frequency = null;

    public ?string $medEditForm_start_date = null;

    public ?string $medEditForm_end_date = null;

    #[Locked]
    public ?int $deletingMedicationId = null;

    public Collection $medicationRecords;

    public int $medicationTotal = 0;

    public int $medicationPage = 1;

    public int $medicationPerPage = 10;

    public function getMedicationLastPageProperty(): int
    {
        return max(1, (int) ceil($this->medicationTotal / max(1, $this->medicationPerPage)));
    }

    public function getEffectiveMedicationPageProperty(): int
    {
        return max(1, min($this->medicationPage, $this->medicationLastPage));
    }

    public function getMedicationRowOffsetProperty(): int
    {
        return ($this->effectiveMedicationPage - 1) * $this->medicationPerPage;
    }

    public function gotoMedicationPage(int $page): void
    {
        $this->medicationPage = max(1, min($page, $this->medicationLastPage));
        $this->loadMedicationPage();
    }

    public function refreshMedications(): void
    {
        $this->reloadMedicationSection();
    }

    public function showAddMedicationForm(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            return;
        }

        $this->authorize('update', $patient);

        if (method_exists($this, 'clearClinicalEditState')) {
            $this->clearClinicalEditState();
        }
        if (method_exists($this, 'clearDocumentUiState')) {
            $this->clearDocumentUiState();
        }

        $this->ensureMedicationSectionLoaded();
        $this->medicationPage = $this->medicationLastPage;
        $this->loadMedicationPage();

        $this->showAddMedication = true;
        $this->editingMedicationId = null;
        $this->deletingMedicationId = null;
        $this->medForm_name = '';
        $this->medForm_dosage = null;
        $this->medForm_frequency = null;
        $this->medForm_start_date = null;
        $this->medForm_end_date = null;
        $this->resetErrorBag([
            'medForm_name',
            'medForm_dosage',
            'medForm_frequency',
            'medForm_start_date',
            'medForm_end_date',
        ]);
    }

    public function cancelAddMedication(): void
    {
        $this->showAddMedication = false;
        $this->resetErrorBag([
            'medForm_name',
            'medForm_dosage',
            'medForm_frequency',
            'medForm_start_date',
            'medForm_end_date',
        ]);
    }

    public function saveMedication(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            abort(404);
        }

        $this->authorize('update', $patient);

        $this->validate([
            'medForm_name' => ['required', 'string', 'max:255'],
            'medForm_dosage' => ['nullable', 'string', 'max:255'],
            'medForm_frequency' => ['nullable', 'string', 'max:255'],
            'medForm_start_date' => ['nullable', 'date'],
            'medForm_end_date' => [
                'nullable',
                'date',
                Rule::when(
                    filled($this->medForm_start_date),
                    'after_or_equal:medForm_start_date',
                ),
            ],
        ], [
            'medForm_end_date.after_or_equal' => 'End date must be on or after the start date.',
        ]);

        $data = new CreateMedicationData(
            patientUserId: (int) $patient->user_id,
            medicationName: trim($this->medForm_name),
            dosage: $this->medicationEmptyToNull($this->medForm_dosage),
            frequency: $this->medicationEmptyToNull($this->medForm_frequency),
            startDate: $this->medicationEmptyToNull($this->medForm_start_date),
            endDate: $this->medicationEmptyToNull($this->medForm_end_date),
        );

        try {
            app(CreateMedicationAction::class)->execute($data);
        } catch (MedicationEndDateBeforeStartDateException $exception) {
            $this->addError('medForm_end_date', $exception->getMessage());

            return;
        }

        $this->showAddMedication = false;
        $this->reloadMedicationSection();
        $this->medicationPage = $this->medicationLastPage;
        $this->loadMedicationPage();
        $this->notifySuccess('Medication added.');
    }

    public function editMedication(int $id): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            return;
        }

        $this->authorize('update', $patient);

        $medication = app(IMedicationService::class)->findById($id);
        if ($medication === null || ! $this->medicationBelongsToPatient($medication, $patient)) {
            return;
        }

        if (method_exists($this, 'clearClinicalEditState')) {
            $this->clearClinicalEditState();
        }
        if (method_exists($this, 'clearDocumentUiState')) {
            $this->clearDocumentUiState();
        }

        $this->editingMedicationId = $id;
        $this->showAddMedication = false;
        $this->deletingMedicationId = null;
        $this->medEditForm_name = (string) $medication->medicationm_name;
        $this->medEditForm_dosage = $medication->dosage;
        $this->medEditForm_frequency = $medication->frequency;
        $this->medEditForm_start_date = $medication->start_date?->format('Y-m-d');
        $this->medEditForm_end_date = $medication->end_date?->format('Y-m-d');
        $this->resetErrorBag([
            'medEditForm_name',
            'medEditForm_dosage',
            'medEditForm_frequency',
            'medEditForm_start_date',
            'medEditForm_end_date',
        ]);
    }

    public function cancelEditMedication(): void
    {
        $this->editingMedicationId = null;
        $this->resetErrorBag([
            'medEditForm_name',
            'medEditForm_dosage',
            'medEditForm_frequency',
            'medEditForm_start_date',
            'medEditForm_end_date',
        ]);
    }

    public function updateMedication(): void
    {
        $patient = $this->patient;
        if ($patient === null || $this->editingMedicationId === null) {
            return;
        }

        $this->authorize('update', $patient);

        $this->validate([
            'medEditForm_name' => ['required', 'string', 'max:255'],
            'medEditForm_dosage' => ['nullable', 'string', 'max:255'],
            'medEditForm_frequency' => ['nullable', 'string', 'max:255'],
            'medEditForm_start_date' => ['nullable', 'date'],
            'medEditForm_end_date' => [
                'nullable',
                'date',
                Rule::when(
                    filled($this->medEditForm_start_date),
                    'after_or_equal:medEditForm_start_date',
                ),
            ],
        ], [
            'medEditForm_end_date.after_or_equal' => 'End date must be on or after the start date.',
        ]);

        $medication = app(IMedicationService::class)->findById($this->editingMedicationId);
        if ($medication === null || ! $this->medicationBelongsToPatient($medication, $patient)) {
            return;
        }

        $data = new UpdateMedicationData(
            medicationName: trim($this->medEditForm_name),
            dosage: $this->medicationEmptyToNull($this->medEditForm_dosage),
            frequency: $this->medicationEmptyToNull($this->medEditForm_frequency),
            startDate: $this->medicationEmptyToNull($this->medEditForm_start_date),
            endDate: $this->medicationEmptyToNull($this->medEditForm_end_date),
        );

        try {
            app(UpdateMedicationAction::class)->execute($medication, $data);
        } catch (MedicationEndDateBeforeStartDateException $exception) {
            $this->addError('medEditForm_end_date', $exception->getMessage());

            return;
        }

        $this->editingMedicationId = null;
        $this->refreshMedications();
        $this->notifySuccess('Medication updated.');
    }

    public function confirmDeleteMedication(int $id): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            return;
        }

        $this->authorize('update', $patient);

        $medication = app(IMedicationService::class)->findById($id);
        if ($medication === null || ! $this->medicationBelongsToPatient($medication, $patient)) {
            return;
        }

        if (method_exists($this, 'clearClinicalEditState')) {
            $this->clearClinicalEditState();
        }
        if (method_exists($this, 'clearDocumentUiState')) {
            $this->clearDocumentUiState();
        }

        $this->deletingMedicationId = $id;
        $this->showAddMedication = false;
        $this->editingMedicationId = null;
    }

    public function cancelDeleteMedication(): void
    {
        $this->deletingMedicationId = null;
    }

    public function deleteMedication(): void
    {
        $patient = $this->patient;
        if ($patient === null || $this->deletingMedicationId === null) {
            return;
        }

        $this->authorize('update', $patient);

        $medication = app(IMedicationService::class)->findById($this->deletingMedicationId);
        if ($medication === null || ! $this->medicationBelongsToPatient($medication, $patient)) {
            $this->deletingMedicationId = null;

            return;
        }

        app(DeleteMedicationAction::class)->execute($medication);

        $this->deletingMedicationId = null;
        $this->refreshMedications();
        $this->notifySuccess('Medication deleted.');
    }

    public function loadMedicationPage(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            $this->medicationRecords = new Collection;

            return;
        }

        $this->medicationRecords = app(IMedicationService::class)
            ->paginateForPatient(
                (int) $patient->user_id,
                $this->effectiveMedicationPage,
                $this->medicationPerPage,
            );
        $this->loadedSections['medications'] = true;
    }

    public function reloadMedicationSection(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            $this->medicationTotal = 0;
            $this->medicationRecords = new Collection;

            return;
        }

        $this->medicationTotal = app(IMedicationService::class)
            ->countForPatient((int) $patient->user_id);
        $this->loadMedicationPage();
    }

    private function ensureMedicationSectionLoaded(): void
    {
        if (($this->loadedSections['medications'] ?? false) === true) {
            return;
        }

        $this->reloadMedicationSection();
    }

    private function medicationBelongsToPatient(MedicationHistory $medication, Patient $patient): bool
    {
        return (int) $medication->user_id === (int) $patient->user_id;
    }

    private function medicationEmptyToNull(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
