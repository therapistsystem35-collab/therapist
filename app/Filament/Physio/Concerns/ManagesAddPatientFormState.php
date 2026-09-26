<?php

declare(strict_types=1);

namespace App\Filament\Physio\Concerns;

use App\Domains\Patients\Support\PatientPracticeSettingGuard;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Users\Support\PhoneNumberRules;
use App\Filament\Concerns\NormalizesAddPatientFormPhones;
use App\Filament\Support\AddPatientFormPayloadMapper;

/**
 * Add Patient modal form props, open/close/reset, and Alpine payload hydration.
 */
trait ManagesAddPatientFormState
{
    use NormalizesAddPatientFormPhones;

    // ---------------------------------------------------------------
    // Add Patient modal — completely independent from the table filter.
    // Visibility is owned ENTIRELY by Alpine (`createModalOpen`).
    // ---------------------------------------------------------------

    public string $addForm_phone = '';

    public string $addForm_firstName = '';

    public string $addForm_lastName = '';

    public string $addForm_middleName = '';

    public string $addForm_dob = '';

    public string $addForm_gender = '';

    public string $addForm_email = '';

    public bool $addForm_hasGuardian = false;

    public bool $addForm_isClinicPatient = false;

    public bool $addForm_isPrivatePatient = false;

    public string $addForm_guardianFirstName = '';

    public string $addForm_guardianLastName = '';

    public string $addForm_guardianPhone = '';

    public string $addForm_guardianRelationship = '';

    public function openAddModal(): void
    {
        $this->resetAddModal();
    }

    public function closeAddModal(): void
    {
        $this->resetAddModal();
        $this->dispatch('close-add-patient-modal');
    }

    /**
     * Public reset hook used by the shared form-modal component as
     * its `wire-reset-method`. Wipes every modal field, resets the
     * search state machine to 'idle', and drops any stale validation
     * errors so the next open shows a clean form.
     *
     * Public (not private) because the Alpine close handlers in
     * `<x-form-modal>` call it as `$wire.resetAddModal()`.
     */
    public function resetAddModal(): void
    {
        $this->addForm_phone = '';
        $this->addForm_firstName = '';
        $this->addForm_lastName = '';
        $this->addForm_middleName = '';
        $this->addForm_dob = '';
        $this->addForm_gender = '';
        $this->addForm_email = '';
        $this->addForm_hasGuardian = false;
        $this->addForm_isClinicPatient = false;
        $this->addForm_isPrivatePatient = false;
        $this->addForm_guardianFirstName = '';
        $this->addForm_guardianLastName = '';
        $this->addForm_guardianPhone = '';
        $this->addForm_guardianRelationship = '';
        $this->searchState = 'idle';
        $this->searchResults = [];
        $this->tooManyResults = false;
        $this->resetErrorBag();
        $this->resetValidation();
    }

    public function updatedAddFormHasGuardian(bool $value): void
    {
        if ($value) {
            return;
        }

        $this->addForm_guardianFirstName = '';
        $this->addForm_guardianLastName = '';
        $this->addForm_guardianPhone = '';
        $this->addForm_guardianRelationship = '';
    }

    public function updatedAddFormPhone(): void
    {
        $this->clearContactDetailsRequiredErrorWhenPhoneValid();
    }

    public function updatedAddFormIsClinicPatient(): void
    {
        $this->clearPracticeSettingErrorsWhenSelected();
    }

    public function updatedAddFormIsPrivatePatient(): void
    {
        $this->clearPracticeSettingErrorsWhenSelected();
    }

    private function clearPracticeSettingErrorsWhenSelected(): void
    {
        if (! PatientPracticeSettingGuard::hasAny(
            $this->addForm_isClinicPatient,
            $this->addForm_isPrivatePatient,
        )) {
            return;
        }

        $this->resetErrorBag(['addForm_isClinicPatient', 'addForm_isPrivatePatient']);
    }

    private function assertAddFormPracticeSettingSelected(): bool
    {
        if (PatientPracticeSettingGuard::hasAny(
            $this->addForm_isClinicPatient,
            $this->addForm_isPrivatePatient,
        )) {
            return true;
        }

        $this->addError(
            'addForm_isClinicPatient',
            PatientPracticeSettingGuard::requiredMessage(),
        );

        return false;
    }

    /**
     * @param  array<string, mixed>|null  $formPayload
     */
    private function hydrateAddPatientFormFromPayload(?array $formPayload): void
    {
        if ($formPayload === null) {
            return;
        }

        AddPatientFormPayloadMapper::hydrate($this, $formPayload);
    }

    private function clearContactDetailsRequiredErrorWhenPhoneValid(): void
    {
        $normalized = app(PhoneE164Normalizer::class)->formatOrBlank($this->addForm_phone) ?? '';

        if ($normalized === '' || ! PhoneNumberRules::isValid($normalized)) {
            return;
        }

        $this->addForm_phone = $normalized;
        $this->resetValidation('addForm_phone');
    }
}
