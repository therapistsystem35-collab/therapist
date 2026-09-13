<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use App\Domains\Patients\Actions\MedicalHistory\CreateMedicalHistoryAction;
use App\Domains\Patients\Actions\MedicalHistory\DeleteMedicalHistoryAction;
use App\Domains\Patients\Actions\MedicalHistory\UpdateMedicalHistoryAction;
use App\Domains\Patients\DTO\MedicalHistory\CreateMedicalHistoryData;
use App\Domains\Patients\DTO\MedicalHistory\UpdateMedicalHistoryData;
use App\Domains\Patients\Exceptions\ClinicalHistoryRequiredFieldException;
use App\Domains\Patients\Services\MedicalHistoryService;
use App\Domains\Patients\Models\MedicalHistory;
use App\Domains\Patients\Requests\StoreMedicalHistoryRecordRules;
use App\Domains\Patients\Requests\UpdateMedicalHistoryRecordRules;
use App\Domains\Patients\Support\SectionPaginationHelper;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Chronic conditions + allergies CRUD for Physio patient medical history.
 *
 * Host must expose `$this->patient`, `$this->loadedSections`, notify helpers,
 * `clearDocumentUiState()`, `clearMedicationUiState()`, `emptyToNull()`,
 * `completeInlineAddForm()`, `clearSiblingClinicalUiState()`, and shared add-form state (`showAddForm`, etc.).
 */
trait ManagesPatientGeneralMedicalHistory
{

    public Collection $chronicRecords;

    public Collection $allergyRecords;

    public int $chronicTotal = 0;

    public int $allergyTotal = 0;

    public ?string $form_chronic_disease = null;

    public ?string $form_allergies = null;

    public ?string $form_chronic_notes = null;

    public ?string $form_allergy_notes = null;

    public ?string $form_chronic_since = null;

    public ?string $form_allergy_since = null;

    public ?int $editingId = null;

    public ?string $editForm_chronic_disease = null;

    public ?string $editForm_allergies = null;

    public ?string $editForm_chronic_notes = null;

    public ?string $editForm_allergy_notes = null;

    public ?string $editForm_chronic_since = null;

    public ?string $editForm_allergy_since = null;

    public ?int $deletingId = null;

    public int $chronicPage = 1;

    public int $allergyPage = 1;

    public int $chronicPerPage = 10;

    public int $allergyPerPage = 10;

    public function saveChronicCondition(): void
    {
        $this->authorize('update', $this->patient);
        $this->validateMedicalHistory(
            StoreMedicalHistoryRecordRules::chronicRules(),
            StoreMedicalHistoryRecordRules::messages(),
        );

        $data = new CreateMedicalHistoryData(
            patientUserId: $this->patient->user_id,
            chronicDisease: trim((string) $this->form_chronic_disease),
            allergies: null,
            since: $this->emptyToNull($this->form_chronic_since),
            notes: $this->emptyToNull($this->form_chronic_notes),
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
            StoreMedicalHistoryRecordRules::allergyRules(),
            StoreMedicalHistoryRecordRules::messages(),
        );

        $data = new CreateMedicalHistoryData(
            patientUserId: $this->patient->user_id,
            chronicDisease: null,
            allergies: trim((string) $this->form_allergies),
            since: $this->emptyToNull($this->form_allergy_since),
            notes: $this->emptyToNull($this->form_allergy_notes),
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

        $this->clearSiblingClinicalUiState();
        $this->editingId = $id;
        $this->deletingId = null;
        $this->activeSection = filled($record->chronic_disease) ? 'chronic' : 'allergy';
        $this->editForm_chronic_disease = $record->chronic_disease;
        $this->editForm_allergies = $record->allergies;
        $this->editForm_chronic_notes = filled($record->chronic_disease) ? $record->notes : null;
        $this->editForm_allergy_notes = filled($record->allergies) ? $record->notes : null;
        $this->editForm_chronic_since = filled($record->chronic_disease) ? $record->since?->format('Y-m-d') : null;
        $this->editForm_allergy_since = filled($record->allergies) ? $record->since?->format('Y-m-d') : null;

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
                ? UpdateMedicalHistoryRecordRules::chronicRules()
                : UpdateMedicalHistoryRecordRules::allergyRules(),
            UpdateMedicalHistoryRecordRules::messages(),
        );

        $data = new UpdateMedicalHistoryData(
            chronicDisease: $isChronic ? trim((string) $this->editForm_chronic_disease) : null,
            allergies: $isChronic ? null : trim((string) $this->editForm_allergies),
            since: $this->emptyToNull($isChronic ? $this->editForm_chronic_since : $this->editForm_allergy_since),
            notes: $this->emptyToNull($isChronic ? $this->editForm_chronic_notes : $this->editForm_allergy_notes),
        );

        try {
            app(UpdateMedicalHistoryAction::class)->execute($record, $data);
        } catch (ClinicalHistoryRequiredFieldException $exception) {
            $this->notifyError($exception->getMessage());

            return;
        }

        $this->editingId = null;

        if ($isChronic) {
            $this->reloadChronicSection();
        } else {
            $this->reloadAllergySection();
        }

        $this->notifySuccess($isChronic ? 'Chronic condition updated.' : 'Allergy updated.');
        $this->dispatch('medical-history-updated', section: $isChronic ? 'chronic' : 'allergy');
    }

    public function confirmDelete(int $id): void
    {
        $this->authorize('update', $this->patient);
        $this->clearSiblingClinicalUiState();
        $this->deletingId = $id;
        $this->editingId = null;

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

        if ($isChronic) {
            $this->reloadChronicSection();
        } else {
            $this->reloadAllergySection();
        }

        $this->notifySuccess($isChronic ? 'Chronic condition deleted.' : 'Allergy deleted.');
        $this->dispatch('medical-history-updated', section: $isChronic ? 'chronic' : 'allergy');
    }

    public function getChronicLastPageProperty(): int
    {
        return SectionPaginationHelper::lastPage($this->chronicTotal, $this->chronicPerPage);
    }

    public function getAllergyLastPageProperty(): int
    {
        return SectionPaginationHelper::lastPage($this->allergyTotal, $this->allergyPerPage);
    }

    public function getEffectiveChronicPageProperty(): int
    {
        return SectionPaginationHelper::effectivePage($this->chronicPage, $this->chronicLastPage);
    }

    public function getEffectiveAllergyPageProperty(): int
    {
        return SectionPaginationHelper::effectivePage($this->allergyPage, $this->allergyLastPage);
    }

    public function getChronicRowOffsetProperty(): int
    {
        return SectionPaginationHelper::rowOffset($this->effectiveChronicPage, $this->chronicPerPage);
    }

    public function getAllergyRowOffsetProperty(): int
    {
        return SectionPaginationHelper::rowOffset($this->effectiveAllergyPage, $this->allergyPerPage);
    }

    public function nameMaxLength(): int
    {
        return StoreMedicalHistoryRecordRules::NAME_MAX_LENGTH;
    }

    public function notesMaxLength(): int
    {
        return StoreMedicalHistoryRecordRules::NOTES_MAX_LENGTH;
    }

    public function gotoChronicPage(int $page): void
    {
        $this->chronicPage = SectionPaginationHelper::clampPage($page, $this->chronicTotal, $this->chronicPerPage);
        $this->loadChronicPage();
    }

    public function gotoAllergyPage(int $page): void
    {
        $this->allergyPage = SectionPaginationHelper::clampPage($page, $this->allergyTotal, $this->allergyPerPage);
        $this->loadAllergyPage();
    }

    private function loadChronicPage(): void
    {
        $this->chronicRecords = app(MedicalHistoryService::class)
            ->paginateChronicForPatient(
                $this->patient->user_id,
                $this->effectiveChronicPage,
                $this->chronicPerPage,
            );
    }

    private function loadAllergyPage(): void
    {
        $this->allergyRecords = app(MedicalHistoryService::class)
            ->paginateAllergiesForPatient(
                $this->patient->user_id,
                $this->effectiveAllergyPage,
                $this->allergyPerPage,
            );
    }

    private function reloadChronicSection(): void
    {
        $this->chronicTotal = app(MedicalHistoryService::class)
            ->countChronicForPatient($this->patient->user_id);
        $this->loadChronicPage();
    }

    private function reloadAllergySection(): void
    {
        $this->allergyTotal = app(MedicalHistoryService::class)
            ->countAllergiesForPatient($this->patient->user_id);
        $this->loadAllergyPage();
    }

    private function focusChronicPageForRecord(int $recordId): void
    {
        $this->chronicPage = app(MedicalHistoryService::class)
            ->findChronicPageForPatient(
                $this->patient->user_id,
                $recordId,
                $this->chronicPerPage,
            );
        $this->loadChronicPage();
    }

    private function focusAllergyPageForRecord(int $recordId): void
    {
        $this->allergyPage = app(MedicalHistoryService::class)
            ->findAllergyPageForPatient(
                $this->patient->user_id,
                $recordId,
                $this->allergyPerPage,
            );
        $this->loadAllergyPage();
    }

    private function finishSave(string $message, string $section): void
    {
        $this->completeInlineAddForm();

        if ($section === 'chronic') {
            $this->reloadChronicSection();
            $this->chronicPage = $this->chronicLastPage;
            $this->loadChronicPage();
        } else {
            $this->reloadAllergySection();
            $this->allergyPage = $this->allergyLastPage;
            $this->loadAllergyPage();
        }

        $this->notifySuccess($message);
        $this->dispatch('medical-history-updated', section: $section);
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

    private function findOwnedRecord(int $id): ?MedicalHistory
    {
        $record = app(MedicalHistoryService::class)->findById($id);
        if (! $record instanceof MedicalHistory || $record->user_id !== $this->patient->user_id) {
            return null;
        }

        return $record;
    }

    public function formatSince(MedicalHistory $record): string
    {
        return $record->since?->format('d M Y') ?? '—';
    }

    public function sinceDateMax(): string
    {
        return now()->format('Y-m-d');
    }

}
