<?php

declare(strict_types=1);

namespace App\Filament\Admin\Concerns;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Actions\Admin\AdminCreatePatientAction;
use App\Domains\Patients\Actions\Patient\CheckPatientPhoneDuplicateAction;
use App\Domains\Patients\DTO\AdminCreatePatientData;
use App\Domains\Patients\DTO\Patient\CheckPatientPhoneDuplicateData;
use App\Domains\Patients\Enums\PatientPhoneDuplicateAudience;
use App\Domains\Patients\Exceptions\PatientContactRequiredException;
use App\Domains\Patients\Exceptions\PatientHasClaimedAccountException;
use App\Domains\Patients\Exceptions\PatientHasClinicalDataException;
use App\Domains\Patients\Exceptions\PatientLimitExceededException;
use App\Domains\Patients\Exceptions\PatientPracticeSettingRequiredException;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PatientRepository;
use App\Domains\Patients\Requests\StorePhysioPatientRules;
use App\Domains\Patients\Services\AdminPatientService;
use App\Domains\Patients\Support\AdminPatientSearchRateLimiter;
use App\Domains\Patients\Support\PatientPracticeSettingGuard;
use App\Domains\Therapists\Repositories\TherapistUserSelectRepository;
use App\Domains\Users\Support\PhoneE164Normalizer;
use DomainException;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Locked;

/**
 * Admin Patients create / unlink / hard-delete modal state and mutations.
 *
 * Shared by {@see \App\Filament\Admin\Livewire\AdminPatientModal}
 * (production) and {@see \App\Filament\Admin\Pages\Patients}
 * (Pest test bridge / dual-host, Phase 13 pattern).
 *
 * Host must expose `$service` ({@see AdminPatientService}) and
 * `$therapistUserSelectRepository` ({@see TherapistUserSelectRepository}).
 */
trait ManagesAdminPatientModal
{
    public bool $showDeleteModal = false;

    public bool $showBlockedModal = false;

    #[Locked]
    public string $deletingEncryptedPatientId = '';

    public string $deleteConfirmText = '';

    public string $deletingPatientName = '';

    public string $deletingTherapistName = '';

    public int $deletingRelationshipCount = 1;

    public string $unlinkBlockedMessage = '';

    /** @var list<string> */
    public array $unlinkBlockedReasons = [];

    public bool $showHardDeleteModal = false;

    #[Locked]
    public string $hardDeletingEncryptedPatientId = '';

    public string $hardDeleteConfirmText = '';

    public string $hardDeletingPatientName = '';

    public string $hardDeletingTherapistName = '';

    /** @var array<string, int> */
    public array $hardDeleteSummary = [];

    public bool $hardDeleteRequiresGuardianAck = false;

    public bool $hardDeleteGuardianAcknowledged = false;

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

    #[Locked]
    public int $addTherapistProfileId = 0;

    #[Locked]
    public int $addExistingUserId = 0;

    /** @var list<array<string, mixed>> */
    public array $searchResults = [];

    public string $searchState = 'idle';

    public bool $addExistingSelected = false;

    public function openDeleteModal(string $encryptedPatientId, string $patientName, string $therapistName = '', int $relationshipCount = 1): void
    {
        $this->deletingEncryptedPatientId = $encryptedPatientId;
        $this->deletingPatientName = $patientName;
        $this->deletingTherapistName = $therapistName;
        $this->deletingRelationshipCount = max(1, $relationshipCount);
        $this->deleteConfirmText = '';
        $this->unlinkBlockedMessage = '';
        $this->unlinkBlockedReasons = [];
        $this->showDeleteModal = true;
    }

    public function confirmDelete(): void
    {
        if ($this->deleteConfirmText !== 'DELETE' || $this->deletingEncryptedPatientId === '') {
            return;
        }

        try {
            $patientId = EncryptedId::decode($this->deletingEncryptedPatientId);
            $patient = Patient::query()->findOrFail($patientId);
            $this->authorize('unlink', $patient);

            $adminUserId = (int) auth()->id();

            $this->service->unlinkPatientRelationship($patientId, $adminUserId);

            $this->showDeleteModal = false;
            $this->deletingEncryptedPatientId = '';
            $this->deleteConfirmText = '';
            $this->deletingPatientName = '';
            $this->deletingTherapistName = '';
            $this->deletingRelationshipCount = 1;

            $this->refreshAdminPatientDirectory();

            Notification::make()
                ->title('Patient unlinked')
                ->body('The patient was removed from this therapist relationship.')
                ->success()
                ->duration(3000)
                ->send();
        } catch (PatientHasClinicalDataException $exception) {
            $this->showDeleteModal = false;
            $this->deleteConfirmText = '';
            $this->unlinkBlockedMessage = $exception->getMessage();
            $this->unlinkBlockedReasons = $exception->counts?->toReasonItems() ?? [];
            $this->deletingEncryptedPatientId = '';
            $this->deletingPatientName = '';
            $this->deletingTherapistName = '';
            $this->deletingRelationshipCount = 1;
            $this->showBlockedModal = true;
        } catch (PatientHasClaimedAccountException $exception) {
            $this->showDeleteModal = false;
            $this->deleteConfirmText = '';
            $this->unlinkBlockedMessage = $exception->getMessage();
            $this->unlinkBlockedReasons = ['They have an active portal account'];
            $this->deletingEncryptedPatientId = '';
            $this->deletingPatientName = '';
            $this->deletingTherapistName = '';
            $this->deletingRelationshipCount = 1;
            $this->showBlockedModal = true;
        }
    }

    public function closeDeleteModal(): void
    {
        $this->showDeleteModal = false;
        $this->deletingEncryptedPatientId = '';
        $this->deleteConfirmText = '';
        $this->deletingPatientName = '';
        $this->deletingTherapistName = '';
        $this->deletingRelationshipCount = 1;
    }

    public function openHardDeleteModal(string $encryptedPatientId, string $patientName, string $therapistName = ''): void
    {
        $patientId = EncryptedId::decode($encryptedPatientId);
        $summary = $this->service->describeHardDeleteImpact($patientId);

        $this->hardDeletingEncryptedPatientId = $encryptedPatientId;
        $this->hardDeletingPatientName = $patientName;
        $this->hardDeletingTherapistName = $therapistName;
        $this->hardDeleteConfirmText = '';
        $this->hardDeleteSummary = $summary->toArray();
        $this->hardDeleteRequiresGuardianAck = $summary->isGuardianOfOthers();
        $this->hardDeleteGuardianAcknowledged = false;
        $this->showHardDeleteModal = true;
    }

    public function closeHardDeleteModal(): void
    {
        $this->showHardDeleteModal = false;
        $this->hardDeletingEncryptedPatientId = '';
        $this->hardDeleteConfirmText = '';
        $this->hardDeletingPatientName = '';
        $this->hardDeletingTherapistName = '';
        $this->hardDeleteSummary = [];
        $this->hardDeleteRequiresGuardianAck = false;
        $this->hardDeleteGuardianAcknowledged = false;
    }

    public function confirmHardDelete(): void
    {
        if ($this->hardDeleteConfirmText !== 'DELETE' || $this->hardDeletingEncryptedPatientId === '') {
            return;
        }

        if ($this->hardDeleteRequiresGuardianAck && ! $this->hardDeleteGuardianAcknowledged) {
            return;
        }

        try {
            $patientId = EncryptedId::decode($this->hardDeletingEncryptedPatientId);
            $patient = Patient::withTrashed()->findOrFail($patientId);
            $this->authorize('forceDelete', $patient);

            $adminUserId = (int) auth()->id();

            $this->service->hardDeletePatient($patientId, $adminUserId);

            $this->closeHardDeleteModal();
            $this->refreshAdminPatientDirectory();

            Notification::make()
                ->title('Patient permanently deleted')
                ->body('The patient account and all linked records across every therapist relationship have been permanently removed.')
                ->success()
                ->duration(3000)
                ->send();
        } catch (DomainException|AuthorizationException $exception) {
            $this->closeHardDeleteModal();

            Notification::make()
                ->title('Cannot delete patient')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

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

    public function searchPatient(): void
    {
        if (! $this->guardPatientSearchRateLimit()) {
            return;
        }

        $this->normalizeAddFormPhonesForValidation();

        $this->validate([
            'addForm_phone' => ['nullable', 'string', 'min:4'],
            'addForm_firstName' => ['nullable', 'string', 'max:100'],
            'addForm_lastName' => ['nullable', 'string', 'max:100'],
            'addForm_isClinicPatient' => ['boolean'],
            'addForm_isPrivatePatient' => ['boolean'],
        ], [
            'addForm_phone.min' => 'Enter at least 4 digits of phone number to search.',
        ]);

        $criteria = [
            'phone' => $this->addForm_phone,
            'firstName' => $this->addForm_firstName,
            'lastName' => $this->addForm_lastName,
            'dob' => $this->addForm_dob,
            'email' => $this->addForm_email,
        ];

        if (! $this->service->hasSufficientSearchCriteria($criteria)) {
            $this->addError(
                'addForm_phone',
                $this->service->insufficientSearchCriteriaMessage(),
            );

            return;
        }

        if (! $this->assertAddFormPracticeSettingSelected()) {
            return;
        }

        $result = $this->service->searchUsersForCreate($criteria);

        $this->searchState = $result['state'];
        $this->searchResults = $result['results'];
        $this->addExistingSelected = false;
        $this->addExistingUserId = 0;
    }

    public function selectExistingUser(int $userId): void
    {
        $match = collect($this->searchResults)->firstWhere('user_id', $userId);

        if ($match === null) {
            return;
        }

        $this->addExistingUserId = $userId;
        $this->addExistingSelected = true;
        $this->addForm_firstName = (string) ($match['first_name'] ?? '');
        $this->addForm_lastName = (string) ($match['last_name'] ?? '');
        $this->addForm_middleName = (string) ($match['middle_name'] ?? '');
        $this->addForm_phone = (string) ($match['phone'] ?? '');
        $this->addForm_dob = (string) ($match['dob_raw'] ?? '');
        $this->addForm_gender = (string) ($match['gender'] ?? '');
        $this->addForm_email = (string) ($match['email'] ?? '');
    }

    public function forceCreateState(): void
    {
        $this->searchState = 'notfound';
        $this->searchResults = [];
        $this->addExistingSelected = false;
        $this->addExistingUserId = 0;
    }

    public function resetSearchState(): void
    {
        $this->searchState = 'idle';
        $this->searchResults = [];
        $this->addExistingUserId = 0;
        $this->addExistingSelected = false;
    }

    public function selectAddTherapist(int $profileId, string $name): void
    {
        $this->addTherapistProfileId = $profileId;
        $this->addTherapistSearch = $name;
    }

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
     * Notify the parent directory to re-query. Dual-host (Pest): also
     * resetPage when this trait is hosted by the Patients page itself.
     */
    private function refreshAdminPatientDirectory(): void
    {
        $this->dispatch('admin-patient-directory-changed');

        if (method_exists($this, 'resetPage')) {
            $this->resetPage();
        }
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

    private function checkPhoneDuplicate(bool $forDirectCreate): bool
    {
        $therapistUserId = 0;

        if ($forDirectCreate && $this->addTherapistProfileId > 0) {
            $therapistUserId = (int) ($this->therapistUserSelectRepository
                ->userIdForProfileId($this->addTherapistProfileId) ?? 0);
        }

        $result = app(CheckPatientPhoneDuplicateAction::class)->execute(
            new CheckPatientPhoneDuplicateData(
                phone: (string) $this->addForm_phone,
                forDirectCreate: $forDirectCreate,
                audience: PatientPhoneDuplicateAudience::Admin,
                therapistUserId: $therapistUserId,
            ),
        );

        if (! $result->blocked) {
            return false;
        }

        if ($result->shouldForgetPatientUserListCache) {
            Cache::forget(PatientRepository::PATIENT_USER_LIST_KEY);
        }

        $this->addError($result->errorField, $result->message);

        if ($result->shouldResetSearchState) {
            $this->searchState = 'idle';
            $this->searchResults = [];
        }

        return true;
    }

    private function guardPatientSearchRateLimit(): bool
    {
        if (AdminPatientSearchRateLimiter::attempt()) {
            return true;
        }

        Notification::make()
            ->title('Too many searches')
            ->body('Please wait a moment before searching again.')
            ->warning()
            ->duration(5000)
            ->send();

        return false;
    }

    private function syncGuardianFieldsWithCheckbox(): void
    {
        if ($this->addForm_hasGuardian) {
            return;
        }

        $this->addForm_guardianFirstName = '';
        $this->addForm_guardianLastName = '';
        $this->addForm_guardianPhone = '';
        $this->addForm_guardianRelationship = '';
    }

    private function normalizeAddFormPhonesForValidation(): void
    {
        $normalizer = app(PhoneE164Normalizer::class);

        $this->addForm_phone = $normalizer->formatOrBlank($this->addForm_phone) ?? '';

        if ($this->addForm_hasGuardian) {
            $this->addForm_guardianPhone = $normalizer->format($this->addForm_guardianPhone) ?? '';
        }
    }
}
