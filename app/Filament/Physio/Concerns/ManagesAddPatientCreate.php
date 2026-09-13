<?php

declare(strict_types=1);

namespace App\Filament\Physio\Concerns;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Actions\Patient\CreatePatientAction;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Enums\PatientPhoneDuplicateAudience;
use App\Domains\Patients\Exceptions\PatientContactRequiredException;
use App\Domains\Patients\Exceptions\PatientLimitExceededException;
use App\Domains\Patients\Exceptions\PatientPracticeSettingRequiredException;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PhysioPatientListRepository;
use App\Domains\Patients\Requests\StorePhysioPatientRules;
use App\Domains\Patients\Services\PatientSearchService;
use App\Filament\Concerns\AppliesPatientPhoneDuplicateResult;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Add Patient create / link mutations for the Physio patients list.
 */
trait ManagesAddPatientCreate
{
    use AppliesPatientPhoneDuplicateResult;

    /**
     * Result card → link an already-in-system user to this therapist.
     *
     * Called from the blade as `wire:click="addExistingPatient('…')"`
     * with the per-card encrypted user id. The id is the only state
     * exchanged across the wire, which means a stale click after
     * "Search again" cannot fire against the wrong row — the click
     * carries its own target.
     *
     * Tamper safety comes from EncryptedId: the encoded value is
     * signed with APP_KEY, so the therapist can replay an id they
     * legitimately saw in their own search results, but cannot
     * fabricate one for an unrelated user without forging a valid
     * ciphertext. Decoding a tampered value aborts at the helper
     * level. Defence-in-depth via the create policy is still
     * applied below.
     */
    public function addExistingPatient(string $encryptedUserId): void
    {
        $this->authorize('link', Patient::class);

        $userId = EncryptedId::decode($encryptedUserId);
        $therapistUserId = (int) (auth()->id() ?? 0);

        // Identity fields are ignored by the service on the linking
        // path (PatientService::createForTherapist looks them up from
        // the existing users row) — they are filled here only to
        // satisfy the DTO's non-null string types.
        $existingUser = app(PatientSearchService::class)->findUserById($userId);

        if ($existingUser === null) {
            throw (new ModelNotFoundException)->setModel(\App\Domains\Users\Models\User::class, [$userId]);
        }

        if (! $this->assertAddFormPracticeSettingSelected()) {
            return;
        }

        $data = new CreatePatientData(
            therapistUserId: (int) auth()->id(),
            firstName: (string) ($existingUser->first_name ?? 'Existing'),
            middleName: $existingUser->middle_name !== null ? (string) $existingUser->middle_name : null,
            lastName: (string) ($existingUser->last_name ?? 'User'),
            dateOfBirth: $existingUser->date_of_birth?->format('Y-m-d') ?? '1990-01-01',
            gender: (string) ($existingUser->gender ?? 'male'),
            phone: (string) ($existingUser->phone ?? $this->addForm_phone),
            email: $existingUser->email !== null ? (string) $existingUser->email : null,
            isClinicPatient: $this->addForm_isClinicPatient,
            isPrivatePatient: $this->addForm_isPrivatePatient,
        );

        try {
            $patient = app(CreatePatientAction::class)->execute(
                $data,
                $therapistUserId > 0 ? $therapistUserId : null,
                $userId,
            );
        } catch (PatientPracticeSettingRequiredException $exception) {
            $this->addError('addForm_isClinicPatient', $exception->getMessage());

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

        Notification::make()
            ->title('Patient added to your list')
            ->success()
            ->send();

        $this->redirect(
            PatientProfile::getUrl(
                ['patient_id' => EncryptedId::encode((int) $patient->id)],
                panel: 'physio',
            ),
        );
    }

    /**
     * "Create new patient" branch — runs only after a search returned
     * 'notfound' (or after the therapist explicitly forced that state
     * from the results list via forceCreateState()). The form values
     * entered for the search are reused directly as the new patient's
     * identity. Uniqueness checks are intentionally NOT re-run: the
     * preceding searchPatient() already confirmed no user exists with
     * this phone, and the (user_id, therapist_id) unique constraint
     * in the service layer is the authoritative duplicate-link guard.
     *
     * Required fields: first/last name, phone (unless a complete guardian set).
     * Date of birth, gender, email, middle name, and practice setting are optional;
     * practice setting defaults to clinic when neither checkbox is selected.
     */
    public function createNewPatient(?array $formPayload = null): void
    {
        if ($this->searchState !== 'notfound') {
            return;
        }

        $this->authorize('create', Patient::class);

        $this->hydrateAddPatientFormFromPayload($formPayload);
        $this->syncGuardianFieldsWithCheckbox();
        $this->normalizeAddFormPhonesForValidation();

        if (! blank($this->addForm_phone)) {
            if ($this->checkPhoneDuplicate(forDirectCreate: false)) {
                return;
            }
        }

        $this->validateAddPatientCreation();

        $therapistUserId = (int) (auth()->id() ?? 0);

        try {
            $patient = app(CreatePatientAction::class)->execute(
                $this->buildCreatePatientData((int) auth()->id()),
                $therapistUserId > 0 ? $therapistUserId : null,
                null,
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
        } catch (\RuntimeException $exception) {
            if ($this->mapCreatePatientRuntimeException($exception)) {
                return;
            }

            throw $exception;
        }

        // Belt-and-braces invalidation of the system-wide patient-user
        // list cache. The authoritative invalidation lives at the
        // service layer (PatientService::createForTherapist forgets the
        // same key after the transaction commits), but explicitly
        // forgetting it here too costs one Redis DEL and guarantees
        // that even if a future refactor inadvertently removes the
        // service-level forget, the very next Add Patient search by
        // ANY therapist on this page still observes the new row
        // instead of waiting out the 2 min TTL.
        Cache::forget(PhysioPatientListRepository::PATIENT_USER_LIST_KEY);

        $this->closeAddModal();

        Notification::make()
            ->title('Patient created')
            ->success()
            ->send();

        $this->redirect(
            PatientProfile::getUrl(
                ['patient_id' => EncryptedId::encode((int) $patient->id)],
                panel: 'physio',
            ),
        );
    }

    public function createPatientDirectly(?array $formPayload = null): void
    {
        $this->authorize('create', Patient::class);

        $this->hydrateAddPatientFormFromPayload($formPayload);
        $this->syncGuardianFieldsWithCheckbox();
        $this->normalizeAddFormPhonesForValidation();

        if (! blank($this->addForm_phone)) {
            if ($this->checkPhoneDuplicate(forDirectCreate: true)) {
                return;
            }
        }

        $this->validateAddPatientCreation();

        $therapistUserId = (int) (auth()->id() ?? 0);

        try {
            $patient = app(CreatePatientAction::class)->execute(
                $this->buildCreatePatientData((int) auth()->id()),
                $therapistUserId > 0 ? $therapistUserId : null,
                null,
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
        } catch (\RuntimeException $exception) {
            if ($this->mapCreatePatientRuntimeException($exception)) {
                return;
            }

            throw $exception;
        }

        Cache::forget(PhysioPatientListRepository::PATIENT_USER_LIST_KEY);

        $this->closeAddModal();

        Notification::make()
            ->title('Patient created')
            ->success()
            ->send();

        $this->redirect(
            PatientProfile::getUrl(
                ['patient_id' => EncryptedId::encode((int) $patient->id)],
                panel: 'physio',
            ),
        );
    }

    private function checkPhoneDuplicate(bool $forDirectCreate): bool
    {
        return $this->checkPhoneDuplicateAgainstAudience(
            forDirectCreate: $forDirectCreate,
            audience: PatientPhoneDuplicateAudience::Physio,
            therapistUserId: (int) (auth()->id() ?? 0),
        );
    }

    private function validateAddPatientCreation(): void
    {
        try {
            $this->validate(
                $this->addPatientCreationValidationRules(),
                $this->addPatientCreationValidationMessages(),
            );
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first();

            if (is_string($message) && $message !== '') {
                Notification::make()
                    ->title('Could not create patient')
                    ->body($message)
                    ->danger()
                    ->send();
            }

            throw $exception;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function addPatientCreationValidationRules(): array
    {
        return StorePhysioPatientRules::rules(
            linkingExistingUser: false,
            requireDobGender: false,
            phoneRequired: ! $this->addForm_hasGuardian,
            withGuardian: $this->addForm_hasGuardian,
            withPracticeFlags: true,
            requirePracticeSelection: false,
        );
    }

    /**
     * @return array<string, string>
     */
    private function addPatientCreationValidationMessages(): array
    {
        return StorePhysioPatientRules::messages();
    }

    private function buildCreatePatientData(int $therapistUserId): CreatePatientData
    {
        $email = trim($this->addForm_email);
        $middleName = trim($this->addForm_middleName);
        $phone = trim($this->addForm_phone);
        $dob = trim($this->addForm_dob);
        $gender = trim($this->addForm_gender);

        $isClinicPatient = $this->addForm_isClinicPatient;
        $isPrivatePatient = $this->addForm_isPrivatePatient;

        if (! $isClinicPatient && ! $isPrivatePatient) {
            $isClinicPatient = true;
        }

        $guardianFirstName = null;
        $guardianLastName = null;
        $guardianPhone = null;
        $guardianRelationship = null;

        if ($this->addForm_hasGuardian) {
            $guardianFirstName = trim($this->addForm_guardianFirstName);
            $guardianLastName = trim($this->addForm_guardianLastName);
            $guardianPhone = trim($this->addForm_guardianPhone);
            $guardianRelationship = trim($this->addForm_guardianRelationship);
        }

        return new CreatePatientData(
            therapistUserId: $therapistUserId,
            firstName: trim($this->addForm_firstName),
            middleName: $middleName !== '' ? $middleName : null,
            lastName: trim($this->addForm_lastName),
            dateOfBirth: $dob,
            gender: $gender,
            phone: $phone !== '' ? $phone : null,
            email: $email !== '' ? $email : null,
            guardianFirstName: $guardianFirstName,
            guardianLastName: $guardianLastName,
            guardianPhone: $guardianPhone,
            guardianRelationship: $guardianRelationship,
            isClinicPatient: $isClinicPatient,
            isPrivatePatient: $isPrivatePatient,
        );
    }

    private function mapCreatePatientRuntimeException(\RuntimeException $exception): bool
    {
        $message = $exception->getMessage();

        if ($message === 'This email address is already registered.') {
            $this->addError('addForm_email', 'This email address is already registered.');

            Notification::make()
                ->title('Email already registered')
                ->body('This email address is already registered.')
                ->danger()
                ->send();

            return true;
        }

        if ($message === 'This phone number is already registered.') {
            $this->addError('addForm_phone', 'This phone number is already registered.');
            $this->searchState = 'idle';
            $this->searchResults = [];

            Notification::make()
                ->title('Phone already registered')
                ->body('A patient with this phone number already exists in the system. Please search again and select them from the results.')
                ->danger()
                ->send();

            return true;
        }

        return false;
    }
}
