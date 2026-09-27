<?php

declare(strict_types=1);

namespace App\Filament\Admin\Concerns;

use App\Domains\Patients\Actions\Admin\AdminCreatePatientAction;
use App\Domains\Patients\DTO\AdminCreatePatientData;
use App\Domains\Patients\Enums\PatientPhoneDuplicateAudience;
use App\Domains\Patients\Exceptions\PatientContactRequiredException;
use App\Domains\Patients\Exceptions\PatientLimitExceededException;
use App\Domains\Patients\Exceptions\PatientPracticeSettingRequiredException;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Requests\StorePhysioPatientRules;
use App\Filament\Concerns\AppliesPatientPhoneDuplicateResult;
use Filament\Notifications\Notification;

/**
 * Admin Add Patient create / link mutations.
 */
trait ManagesAdminPatientCreate
{
    use AppliesPatientPhoneDuplicateResult;

    public function createNewPatient(): void
    {
        if ($this->searchState === 'idle') {
            return;
        }

        if ($this->searchState === 'results' && $this->addExistingUserId === 0) {
            $this->addError('addForm_firstName', 'Select an existing patient or choose to create a new one.');

            return;
        }

        $isExisting = $this->addExistingUserId > 0;

        $this->authorize($isExisting ? 'link' : 'create', Patient::class);

        if (! $isExisting) {
            $this->syncGuardianFieldsWithCheckbox();
            $this->normalizeAddFormPhonesForValidation();

            if ($this->checkPhoneDuplicate(forDirectCreate: false)) {
                return;
            }

            $this->validate(
                $this->adminPatientCreationValidationRules(linkingExistingUser: false),
                $this->adminPatientCreationValidationMessages(),
            );
        }

        if (! $this->assertAddFormPracticeSettingSelected()) {
            return;
        }

        $this->validateTherapistSelectedIfContactPresent();

        try {
            app(AdminCreatePatientAction::class)->execute(
                $this->buildAdminCreatePatientData(existingUserId: $isExisting ? $this->addExistingUserId : null),
            );
        } catch (PatientPracticeSettingRequiredException $exception) {
            $this->addError('addForm_isClinicPatient', $exception->getMessage());

            return;
        } catch (PatientContactRequiredException) {
            $this->addError(
                'addForm_phone',
                'Add the patient\'s phone number, or check Guardian and fill in their contact details.',
            );

            Notification::make()
                ->title('Contact details required')
                ->body('Add the patient\'s phone number, or check Guardian and fill in their contact details.')
                ->danger()
                ->send();

            return;
        } catch (PatientLimitExceededException $exception) {
            Notification::make()
                ->title('Patient limit reached')
                ->body($exception->getMessage())
                ->danger()
                ->send();

            return;
        }

        $this->closeAddModal();
        $this->refreshAdminPatientDirectory();

        Notification::make()
            ->title('Patient created')
            ->success()
            ->duration(3000)
            ->send();
    }

    public function createPatientDirectly(): void
    {
        $this->authorize('create', Patient::class);

        $this->syncGuardianFieldsWithCheckbox();
        $this->normalizeAddFormPhonesForValidation();

        $this->validate(
            $this->adminPatientCreationValidationRules(linkingExistingUser: false),
            $this->adminPatientCreationValidationMessages(),
        );

        if ($this->checkPhoneDuplicate(forDirectCreate: true)) {
            return;
        }

        $this->validateTherapistSelectedIfContactPresent();

        try {
            app(AdminCreatePatientAction::class)->execute(
                $this->buildAdminCreatePatientData(existingUserId: null),
            );
        } catch (PatientPracticeSettingRequiredException $exception) {
            $this->addError('addForm_isClinicPatient', $exception->getMessage());

            return;
        } catch (PatientContactRequiredException) {
            $this->addError(
                'addForm_phone',
                'Add the patient\'s phone number, or check Guardian and fill in their contact details.',
            );

            Notification::make()
                ->title('Contact details required')
                ->body('Add the patient\'s phone number, or check Guardian and fill in their contact details.')
                ->danger()
                ->send();

            return;
        } catch (PatientLimitExceededException $exception) {
            Notification::make()
                ->title('Patient limit reached')
                ->body($exception->getMessage())
                ->danger()
                ->send();

            return;
        }

        $this->closeAddModal();
        $this->refreshAdminPatientDirectory();

        Notification::make()
            ->title('Patient created')
            ->success()
            ->duration(3000)
            ->send();
    }

    /**
     * @return array<string, mixed>
     */
    private function adminPatientCreationValidationRules(bool $linkingExistingUser = false): array
    {
        return StorePhysioPatientRules::rules(
            linkingExistingUser: $linkingExistingUser,
            requireDobGender: true,
            phoneRequired: false,
            withGuardian: $this->addForm_hasGuardian,
            withPassword: true,
            withPracticeFlags: true,
            requirePracticeSelection: true,
            isClinicPatient: $this->addForm_isClinicPatient,
            isPrivatePatient: $this->addForm_isPrivatePatient,
        );
    }

    private function validateTherapistSelected(): void
    {
        $this->validate(
            ['addTherapistProfileId' => ['required', 'integer', 'min:1']],
            $this->adminPatientCreationValidationMessages(),
        );
    }

    private function validateTherapistSelectedIfContactPresent(): void
    {
        if ($this->addExistingUserId > 0) {
            $this->validateTherapistSelected();

            return;
        }

        $hasPhone = trim($this->addForm_phone) !== '';
        $hasGuardianContact = $this->addForm_hasGuardian
            && trim($this->addForm_guardianFirstName) !== ''
            && trim($this->addForm_guardianLastName) !== ''
            && trim($this->addForm_guardianPhone) !== ''
            && trim($this->addForm_guardianRelationship) !== '';

        if (! $hasPhone && ! $hasGuardianContact) {
            return;
        }

        $this->validateTherapistSelected();
    }

    /**
     * @return array<string, string>
     */
    private function adminPatientCreationValidationMessages(): array
    {
        return array_merge(StorePhysioPatientRules::messages(), [
            'addTherapistProfileId.required' => 'Select a therapist to assign this patient.',
            'addTherapistProfileId.min' => 'Select a therapist to assign this patient.',
        ]);
    }

    private function buildAdminCreatePatientData(?int $existingUserId): AdminCreatePatientData
    {
        $email = trim($this->addForm_email);
        $middleName = trim($this->addForm_middleName);
        $phone = trim($this->addForm_phone);
        $dob = trim($this->addForm_dob);
        $gender = trim($this->addForm_gender);

        $guardianFirstName = null;
        $guardianLastName = null;
        $guardianPhone = null;
        $guardianRelationship = null;

        if ($this->addForm_hasGuardian && $existingUserId === null) {
            $guardianFirstName = trim($this->addForm_guardianFirstName);
            $guardianLastName = trim($this->addForm_guardianLastName);
            $guardianPhone = trim($this->addForm_guardianPhone);
            $guardianRelationship = trim($this->addForm_guardianRelationship);
        }

        return new AdminCreatePatientData(
            phone: $phone !== '' ? $phone : null,
            firstName: $this->addForm_firstName,
            lastName: $this->addForm_lastName,
            middleName: $middleName !== '' ? $middleName : null,
            dateOfBirth: $dob !== '' ? $dob : '1990-01-01',
            gender: $gender !== '' ? $gender : 'male',
            email: $email !== '' ? $email : null,
            therapistProfileId: $this->addTherapistProfileId > 0 ? $this->addTherapistProfileId : null,
            existingUserId: $existingUserId,
            guardianFirstName: $guardianFirstName,
            guardianLastName: $guardianLastName,
            guardianPhone: $guardianPhone,
            guardianRelationship: $guardianRelationship,
            password: trim($this->addForm_password) !== '' ? trim($this->addForm_password) : null,
            isClinicPatient: $this->addForm_isClinicPatient,
            isPrivatePatient: $this->addForm_isPrivatePatient,
        );
    }

    private function checkPhoneDuplicate(bool $forDirectCreate): bool
    {
        $therapistUserId = 0;

        if ($forDirectCreate && $this->addTherapistProfileId > 0) {
            $therapistUserId = (int) ($this->therapistUserSelectRepository
                ->userIdForProfileId($this->addTherapistProfileId) ?? 0);
        }

        return $this->checkPhoneDuplicateAgainstAudience(
            forDirectCreate: $forDirectCreate,
            audience: PatientPhoneDuplicateAudience::Admin,
            therapistUserId: $therapistUserId,
        );
    }
}
