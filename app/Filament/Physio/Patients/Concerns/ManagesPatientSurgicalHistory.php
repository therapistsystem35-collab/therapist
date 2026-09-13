<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use App\Domains\Patients\Actions\SurgicalHistory\CreateSurgicalHistoryAction;
use App\Domains\Patients\Actions\SurgicalHistory\DeleteSurgicalHistoryAction;
use App\Domains\Patients\Actions\SurgicalHistory\UpdateSurgicalHistoryAction;
use App\Domains\Patients\DTO\SurgicalHistory\CreateSurgicalHistoryData;
use App\Domains\Patients\DTO\SurgicalHistory\UpdateSurgicalHistoryData;
use App\Domains\Patients\Exceptions\ClinicalHistoryRequiredFieldException;
use App\Domains\Patients\Services\SurgicalHistoryService;
use App\Domains\Patients\Models\SurgicalHistory;
use App\Domains\Patients\Requests\SurgicalHistoryRecordRules;
use App\Domains\Patients\Support\SectionPaginationHelper;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Surgical history CRUD for Physio patient medical history.
 *
 * Host must expose `$this->patient`, `$this->loadedSections`, notify helpers,
 * `emptyToNull()`, `completeInlineAddForm()`, `clearSiblingClinicalUiState()`, and shared add-form / clinical
 * clear helpers when coordinating with sibling sections.
 */
trait ManagesPatientSurgicalHistory
{

    public const SURGICAL_NAME_MAX_LENGTH = SurgicalHistoryRecordRules::NAME_MAX_LENGTH;

    public const SURGICAL_HOSPITAL_MAX_LENGTH = SurgicalHistoryRecordRules::HOSPITAL_MAX_LENGTH;

    public const SURGICAL_SURGEON_MAX_LENGTH = SurgicalHistoryRecordRules::SURGEON_MAX_LENGTH;

    public const SURGICAL_NOTES_MAX_LENGTH = SurgicalHistoryRecordRules::NOTES_MAX_LENGTH;

    public Collection $surgicalRecords;

    public int $surgicalTotal = 0;

    public ?string $form_surgery_name = null;

    public ?string $form_surgery_date = null;

    public ?string $form_hospital = null;

    public ?string $form_surgeon = null;

    public ?string $form_surgical_notes = null;

    public ?int $surgicalEditingId = null;

    public ?string $editForm_surgery_name = null;

    public ?string $editForm_surgery_date = null;

    public ?string $editForm_hospital = null;

    public ?string $editForm_surgeon = null;

    public ?string $editForm_surgical_notes = null;

    public ?int $surgicalDeletingId = null;

    public int $surgicalPage = 1;

    public int $surgicalPerPage = 10;

    public function surgicalNameMaxLength(): int
    {
        return self::SURGICAL_NAME_MAX_LENGTH;
    }

    public function surgicalHospitalMaxLength(): int
    {
        return self::SURGICAL_HOSPITAL_MAX_LENGTH;
    }

    public function surgicalSurgeonMaxLength(): int
    {
        return self::SURGICAL_SURGEON_MAX_LENGTH;
    }

    public function surgicalNotesMaxLength(): int
    {
        return self::SURGICAL_NOTES_MAX_LENGTH;
    }

    public function saveSurgical(): void
    {
        $this->authorize('update', $this->patient);

        $this->validateSurgicalHistory(SurgicalHistoryRecordRules::storeRules());

        $data = new CreateSurgicalHistoryData(
            patientUserId: $this->patient->user_id,
            surgeryName: trim((string) $this->form_surgery_name),
            surgeryDate: $this->emptyToNull($this->form_surgery_date),
            hospital: $this->emptyToNull($this->form_hospital),
            surgeon: $this->emptyToNull($this->form_surgeon),
            notes: $this->emptyToNull($this->form_surgical_notes),
        );

        try {
            app(CreateSurgicalHistoryAction::class)->execute($data);
        } catch (ClinicalHistoryRequiredFieldException $exception) {
            $this->notifyError($exception->getMessage());

            return;
        }

        $this->completeInlineAddForm();
        $this->reloadSurgicalSection();
        $this->notifySuccess('Surgical history record added.');
        $this->dispatch('medical-history-updated', section: 'surgical');
    }

    public function editSurgical(int $id): void
    {
        $this->authorize('update', $this->patient);

        $record = $this->findOwnedSurgicalRecord($id);
        if (! $record instanceof SurgicalHistory) {
            $this->notifyError('Record not found.');

            return;
        }

        $this->clearSiblingClinicalUiState();
        $this->surgicalEditingId = $id;
        $this->surgicalDeletingId = null;
        $this->editForm_surgery_name = $record->surgery_name;
        $this->editForm_surgery_date = $record->surgery_date?->format('Y-m-d');
        $this->editForm_hospital = $record->hospital;
        $this->editForm_surgeon = $record->surgeon;
        $this->editForm_surgical_notes = $record->notes;
    }

    public function cancelEditSurgical(): void
    {
        $this->surgicalEditingId = null;
    }

    public function updateSurgical(): void
    {
        $this->authorize('update', $this->patient);

        $this->validateSurgicalHistory(SurgicalHistoryRecordRules::updateRules());

        $record = $this->findOwnedSurgicalRecord((int) $this->surgicalEditingId);
        if (! $record instanceof SurgicalHistory) {
            $this->notifyError('Record not found.');

            return;
        }

        $data = new UpdateSurgicalHistoryData(
            surgeryName: trim((string) $this->editForm_surgery_name),
            surgeryDate: $this->emptyToNull($this->editForm_surgery_date),
            hospital: $this->emptyToNull($this->editForm_hospital),
            surgeon: $this->emptyToNull($this->editForm_surgeon),
            notes: $this->emptyToNull($this->editForm_surgical_notes),
        );

        try {
            app(UpdateSurgicalHistoryAction::class)->execute($record, $data);
        } catch (ClinicalHistoryRequiredFieldException $exception) {
            $this->notifyError($exception->getMessage());

            return;
        }

        $this->surgicalEditingId = null;
        $this->reloadSurgicalSection();
        $this->notifySuccess('Surgical history updated.');
        $this->dispatch('medical-history-updated', section: 'surgical');
    }

    public function confirmDeleteSurgical(int $id): void
    {
        $this->authorize('update', $this->patient);
        $this->clearSiblingClinicalUiState();
        $this->surgicalDeletingId = $id;
        $this->surgicalEditingId = null;
    }

    public function cancelDeleteSurgical(): void
    {
        $this->surgicalDeletingId = null;
    }

    public function deleteSurgical(): void
    {
        $this->authorize('update', $this->patient);

        $record = $this->findOwnedSurgicalRecord((int) $this->surgicalDeletingId);
        if (! $record instanceof SurgicalHistory) {
            $this->notifyError('Record not found.');

            return;
        }

        app(DeleteSurgicalHistoryAction::class)->execute($record);

        $this->surgicalDeletingId = null;
        $this->reloadSurgicalSection();
        $this->notifySuccess('Surgical history record deleted.');
        $this->dispatch('medical-history-updated', section: 'surgical');
    }

    public function getSurgicalLastPageProperty(): int
    {
        return SectionPaginationHelper::lastPage($this->surgicalTotal, $this->surgicalPerPage);
    }

    public function getEffectiveSurgicalPageProperty(): int
    {
        return SectionPaginationHelper::effectivePage($this->surgicalPage, $this->surgicalLastPage);
    }

    public function getSurgicalRowOffsetProperty(): int
    {
        return SectionPaginationHelper::rowOffset($this->effectiveSurgicalPage, $this->surgicalPerPage);
    }

    public function gotoSurgicalPage(int $page): void
    {
        $this->surgicalPage = SectionPaginationHelper::clampPage($page, $this->surgicalTotal, $this->surgicalPerPage);
        $this->loadSurgicalPage();
    }

    private function loadSurgicalPage(): void
    {
        $this->surgicalRecords = app(SurgicalHistoryService::class)
            ->paginateForPatient(
                $this->patient->user_id,
                $this->effectiveSurgicalPage,
                $this->surgicalPerPage,
            );
    }

    private function reloadSurgicalSection(): void
    {
        $this->surgicalTotal = app(SurgicalHistoryService::class)
            ->countForPatient($this->patient->user_id);

        if (($this->loadedSections['surgical'] ?? false) === true) {
            $this->loadSurgicalPage();
        }
    }

    /**
     * @param  array<string, array<int, mixed>>  $rules
     */
    private function validateSurgicalHistory(array $rules): void
    {
        try {
            $this->validate($rules, SurgicalHistoryRecordRules::messages());
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        }
    }

    private function findOwnedSurgicalRecord(int $id): ?SurgicalHistory
    {
        $record = app(SurgicalHistoryService::class)->findById($id);
        if (! $record instanceof SurgicalHistory || $record->user_id !== $this->patient->user_id) {
            return null;
        }

        return $record;
    }

}
