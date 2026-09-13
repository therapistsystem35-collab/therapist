<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use App\Domains\Patients\Actions\Rehabilitation\CreateRehabilitationAction;
use App\Domains\Patients\Actions\Rehabilitation\DeleteRehabilitationAction;
use App\Domains\Patients\Actions\Rehabilitation\UpdateRehabilitationAction;
use App\Domains\Patients\DTO\Rehabilitation\CreateRehabilitationData;
use App\Domains\Patients\DTO\Rehabilitation\UpdateRehabilitationData;
use App\Domains\Patients\Exceptions\ClinicalHistoryRequiredFieldException;
use App\Domains\Patients\Services\RehabilitationService;
use App\Domains\Patients\Models\PreviousRehabilation;
use App\Domains\Patients\Requests\RehabilitationRecordRules;
use App\Domains\Patients\Support\SectionPaginationHelper;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Previous rehabilitation CRUD for Physio patient medical history.
 *
 * Host must expose `$this->patient`, `$this->loadedSections`, notify helpers,
 * `emptyToNull()`, `completeInlineAddForm()`, `clearSiblingClinicalUiState()`, and shared add-form / clinical
 * clear helpers when coordinating with sibling sections.
 */
trait ManagesPatientRehabilitation
{

    public const REHAB_CONDITION_MAX_LENGTH = RehabilitationRecordRules::CONDITION_MAX_LENGTH;

    public const REHAB_TREATMENT_TYPE_MAX_LENGTH = RehabilitationRecordRules::TREATMENT_TYPE_MAX_LENGTH;

    public const REHAB_DURATION_MAX_LENGTH = RehabilitationRecordRules::DURATION_MAX_LENGTH;

    public const REHAB_CLINIC_MAX_LENGTH = RehabilitationRecordRules::CLINIC_MAX_LENGTH;

    public const REHAB_NOTES_MAX_LENGTH = RehabilitationRecordRules::NOTES_MAX_LENGTH;

    public Collection $rehabRecords;

    public int $rehabTotal = 0;

    public ?string $form_rehab_notes = null;

    public ?string $form_condition = null;

    public ?string $form_treatment_type = null;

    public ?string $form_duration = null;

    public ?string $form_clinic = null;

    public ?int $rehabEditingId = null;

    public ?string $editForm_condition = null;

    public ?string $editForm_treatment_type = null;

    public ?string $editForm_duration = null;

    public ?string $editForm_clinic = null;

    public ?string $editForm_rehab_notes = null;

    public ?int $rehabDeletingId = null;

    public int $rehabPage = 1;

    public int $rehabPerPage = 10;

    public function rehabConditionMaxLength(): int
    {
        return self::REHAB_CONDITION_MAX_LENGTH;
    }

    public function rehabTreatmentTypeMaxLength(): int
    {
        return self::REHAB_TREATMENT_TYPE_MAX_LENGTH;
    }

    public function rehabDurationMaxLength(): int
    {
        return self::REHAB_DURATION_MAX_LENGTH;
    }

    public function rehabClinicMaxLength(): int
    {
        return self::REHAB_CLINIC_MAX_LENGTH;
    }

    public function rehabNotesMaxLength(): int
    {
        return self::REHAB_NOTES_MAX_LENGTH;
    }

    public function saveRehab(): void
    {
        $this->authorize('update', $this->patient);

        $this->validateRehabilitation(RehabilitationRecordRules::storeRules());

        $data = new CreateRehabilitationData(
            patientUserId: $this->patient->user_id,
            condition: trim((string) $this->form_condition),
            treatmentType: $this->emptyToNull($this->form_treatment_type),
            duration: $this->emptyToNull($this->form_duration),
            clinic: $this->emptyToNull($this->form_clinic),
            notes: $this->emptyToNull($this->form_rehab_notes),
        );

        try {
            app(CreateRehabilitationAction::class)->execute($data);
        } catch (ClinicalHistoryRequiredFieldException $exception) {
            $this->notifyError($exception->getMessage());

            return;
        }

        $this->completeInlineAddForm();
        $this->reloadRehabSection();
        $this->notifySuccess('Rehabilitation record added.');
        $this->dispatch('medical-history-updated', section: 'rehab');
    }

    public function editRehab(int $id): void
    {
        $this->authorize('update', $this->patient);

        $record = $this->findOwnedRehabRecord($id);
        if (! $record instanceof PreviousRehabilation) {
            $this->notifyError('Record not found.');

            return;
        }

        $this->clearSiblingClinicalUiState();
        $this->rehabEditingId = $id;
        $this->rehabDeletingId = null;
        $this->editForm_condition = $record->condition;
        $this->editForm_treatment_type = $record->treatment_type;
        $this->editForm_duration = $record->duration;
        $this->editForm_clinic = $record->clinic;
        $this->editForm_rehab_notes = $record->notes;
    }

    public function cancelEditRehab(): void
    {
        $this->rehabEditingId = null;
    }

    public function updateRehab(): void
    {
        $this->authorize('update', $this->patient);

        $this->validateRehabilitation(RehabilitationRecordRules::updateRules());

        $record = $this->findOwnedRehabRecord((int) $this->rehabEditingId);
        if (! $record instanceof PreviousRehabilation) {
            $this->notifyError('Record not found.');

            return;
        }

        $data = new UpdateRehabilitationData(
            condition: trim((string) $this->editForm_condition),
            treatmentType: $this->emptyToNull($this->editForm_treatment_type),
            duration: $this->emptyToNull($this->editForm_duration),
            clinic: $this->emptyToNull($this->editForm_clinic),
            notes: $this->emptyToNull($this->editForm_rehab_notes),
        );

        try {
            app(UpdateRehabilitationAction::class)->execute($record, $data);
        } catch (ClinicalHistoryRequiredFieldException $exception) {
            $this->notifyError($exception->getMessage());

            return;
        }

        $this->rehabEditingId = null;
        $this->reloadRehabSection();
        $this->notifySuccess('Rehabilitation record updated.');
        $this->dispatch('medical-history-updated', section: 'rehab');
    }

    public function confirmDeleteRehab(int $id): void
    {
        $this->authorize('update', $this->patient);
        $this->clearSiblingClinicalUiState();
        $this->rehabDeletingId = $id;
        $this->rehabEditingId = null;
    }

    public function cancelDeleteRehab(): void
    {
        $this->rehabDeletingId = null;
    }

    public function deleteRehab(): void
    {
        $this->authorize('update', $this->patient);

        $record = $this->findOwnedRehabRecord((int) $this->rehabDeletingId);
        if (! $record instanceof PreviousRehabilation) {
            $this->notifyError('Record not found.');

            return;
        }

        app(DeleteRehabilitationAction::class)->execute($record);

        $this->rehabDeletingId = null;
        $this->reloadRehabSection();
        $this->notifySuccess('Rehabilitation record deleted.');
        $this->dispatch('medical-history-updated', section: 'rehab');
    }

    public function getRehabLastPageProperty(): int
    {
        return SectionPaginationHelper::lastPage($this->rehabTotal, $this->rehabPerPage);
    }

    public function getEffectiveRehabPageProperty(): int
    {
        return SectionPaginationHelper::effectivePage($this->rehabPage, $this->rehabLastPage);
    }

    public function getRehabRowOffsetProperty(): int
    {
        return SectionPaginationHelper::rowOffset($this->effectiveRehabPage, $this->rehabPerPage);
    }

    public function gotoRehabPage(int $page): void
    {
        $this->rehabPage = SectionPaginationHelper::clampPage($page, $this->rehabTotal, $this->rehabPerPage);
        $this->loadRehabPage();
    }

    private function loadRehabPage(): void
    {
        $this->rehabRecords = app(RehabilitationService::class)
            ->paginateForPatient(
                $this->patient->user_id,
                $this->effectiveRehabPage,
                $this->rehabPerPage,
            );
    }

    private function reloadRehabSection(): void
    {
        $this->rehabTotal = app(RehabilitationService::class)
            ->countForPatient($this->patient->user_id);

        if (($this->loadedSections['rehab'] ?? false) === true) {
            $this->loadRehabPage();
        }
    }

    /**
     * @param  array<string, array<int, mixed>>  $rules
     */
    private function validateRehabilitation(array $rules): void
    {
        try {
            $this->validate($rules, RehabilitationRecordRules::messages());
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        }
    }

    private function findOwnedRehabRecord(int $id): ?PreviousRehabilation
    {
        $record = app(RehabilitationService::class)->findById($id);
        if (! $record instanceof PreviousRehabilation || $record->user_id !== $this->patient->user_id) {
            return null;
        }

        return $record;
    }

}
