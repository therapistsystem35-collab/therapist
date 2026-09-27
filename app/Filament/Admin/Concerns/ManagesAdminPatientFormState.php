<?php

declare(strict_types=1);

namespace App\Filament\Admin\Concerns;

use App\Domains\Patients\Support\PatientPracticeSettingGuard;
use App\Filament\Concerns\NormalizesAddPatientFormPhones;

/**
 * Admin Add Patient modal form props, open/close/reset, and practice flags.
 */
trait ManagesAdminPatientFormState
{
    use NormalizesAddPatientFormPhones;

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

    public string $addForm_password = '';

    public string $addForm_password_confirmation = '';

    public string $addTherapistSearch = '';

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
        $this->addForm_password = '';
        $this->addForm_password_confirmation = '';
        $this->addTherapistSearch = '';
        $this->addTherapistProfileId = 0;
        $this->addExistingUserId = 0;
        $this->searchResults = [];
        $this->searchState = 'idle';
        $this->addExistingSelected = false;
        $this->resetErrorBag();
        $this->resetValidation();
    }

    public function closeAddModal(): void
    {
        $this->resetAddModal();
        $this->dispatch('close-admin-add-patient-modal');
    }

    /**
     * Set password + confirmation together so generate-password is one morph.
     */
    public function setGeneratedPassword(string $password): void
    {
        $this->addForm_password = $password;
        $this->addForm_password_confirmation = $password;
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
        $this->addForm_password = '';
        $this->addForm_password_confirmation = '';
    }

    /**
     * Notify the parent directory to re-query after create / unlink / hard-delete.
     */
    private function refreshAdminPatientDirectory(): void
    {
        $this->dispatch('admin-patient-directory-changed');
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
}
