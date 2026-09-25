<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Actions\Admin\AdminCreatePatientAction;
use App\Domains\Patients\DTO\AdminCreatePatientData;
use App\Domains\Patients\Exceptions\PatientPracticeSettingRequiredException;
use App\Domains\Patients\Support\PatientPracticeSettingGuard;
use App\Domains\Patients\DTO\Patient\AdminPatientFilterData;
use App\Domains\Patients\Exceptions\PatientContactRequiredException;
use App\Domains\Patients\Exceptions\PatientHasClaimedAccountException;
use App\Domains\Patients\Exceptions\PatientHasClinicalDataException;
use App\Domains\Patients\Exceptions\PatientLimitExceededException;
use App\Domains\Patients\Interface\Repositories\IAdminPatientRepository;
use App\Domains\Patients\Interface\Services\IAdminPatientService;
use App\Domains\Patients\Services\AdminPatientService;
use App\Domains\Patients\Interface\Services\IPatientSearchService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PatientRepository;
use App\Domains\Patients\Support\AdminPatientSearchRateLimiter;
use App\Domains\Patients\Support\PhoneE164Normalizer;
use App\Domains\Patients\Support\PhoneNumberRules;
use App\Domains\Therapists\Interface\Repositories\ITherapistUserSelectRepository;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Support\PersonNameRules;
use App\Domains\Users\Support\UserCredentialGuard;
use App\Filament\Concerns\DeduplicatesDeferredFilterApply;
use App\Filament\Concerns\LogsFilterApplyDebug;
use BackedEnum;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;
use UnitEnum;

class Patients extends Page
{
    use DeduplicatesDeferredFilterApply;
    use LogsFilterApplyDebug;
    use WithPagination;
    /** @var list<string> */
    private const GUARDIAN_RELATIONSHIPS = [
        'mother',
        'father',
        'legal guardian',
        'grandparent',
        'sibling',
        'other',
    ];

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-heart';

    protected static string|UnitEnum|null $navigationGroup = 'People';

    protected string $view = 'filament.admin.pages.patients';

    protected static ?string $title = 'Patients';

    protected static ?int $navigationSort = 11;

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    /** Applied filters — used in the list query (set only on Apply / Clear). */
    public string $search = '';

    public string $therapistSearch = '';

    public string $caseStatusFilter = 'all';

    public string $accountStatusFilter = 'all';

    /** Draft filters — bound to the toolbar; copied into applied on Apply. */
    public string $draftSearch = '';

    public string $draftTherapistSearch = '';

    public string $draftCaseStatusFilter = 'all';

    public string $draftAccountStatusFilter = 'all';

    private const int PER_PAGE = 25;

    /** @var list<array{encrypted_id: string, name: string, type: ?string}> */
    public array $therapistSuggestions = [];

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

    protected IAdminPatientService $service;

    protected IAdminPatientRepository $repository;

    protected ITherapistUserSelectRepository $therapistUserSelectRepository;

    public function boot(
        IAdminPatientService $service,
        IAdminPatientRepository $repository,
        ITherapistUserSelectRepository $therapistUserSelectRepository,
    ): void {
        $this->service = $service;
        $this->repository = $repository;
        $this->therapistUserSelectRepository = $therapistUserSelectRepository;
    }

    public function applyFilters(
        ?string $draftSearchOverride = null,
        ?string $draftTherapistSearchOverride = null,
        ?string $draftCaseStatusOverride = null,
        ?string $draftAccountStatusOverride = null,
    ): void {
        if (! $this->guardPatientSearchRateLimit()) {
            return;
        }

        // Optional overrides flush toolbar inputs immediately so Enter/Apply cannot
        // race past wire:model.live (debounced text) or in-flight select sync.
        if ($draftSearchOverride !== null) {
            $this->draftSearch = $draftSearchOverride;
        }

        if ($draftTherapistSearchOverride !== null) {
            $this->draftTherapistSearch = $draftTherapistSearchOverride;
        }

        if ($draftCaseStatusOverride !== null) {
            $this->draftCaseStatusFilter = $draftCaseStatusOverride;
        }

        if ($draftAccountStatusOverride !== null) {
            $this->draftAccountStatusFilter = $draftAccountStatusOverride;
        }

        $nextCaseStatus = $this->draftCaseStatusFilter;
        if ($nextCaseStatus === '' || $nextCaseStatus === '*') {
            $nextCaseStatus = 'all';
        }

        $nextAccountStatus = $this->draftAccountStatusFilter;
        if ($nextAccountStatus === '' || $nextAccountStatus === '*') {
            $nextAccountStatus = 'all';
        }

        if ($this->shouldSkipDuplicateFilterApply('apply', [
            'search' => $this->wildcardText($this->draftSearch) ?? '',
            'therapistSearch' => $this->wildcardText($this->draftTherapistSearch) ?? '',
            'caseStatusFilter' => $nextCaseStatus,
            'accountStatusFilter' => $nextAccountStatus,
        ])) {
            return;
        }

        $this->search = $this->draftSearch;
        $this->therapistSearch = $this->draftTherapistSearch;
        $this->caseStatusFilter = $this->draftCaseStatusFilter;
        $this->accountStatusFilter = $this->draftAccountStatusFilter;

        $this->normalizeFilterDefaults();
        $this->syncDraftsFromApplied();
        $this->refreshTherapistSuggestions();
        $this->beginFilterApplyDebug();
        $this->refreshFilteredList();
    }

    public function clearFilters(): void
    {
        if ($this->shouldSkipDuplicateFilterApply('clear', [
            'search' => '',
            'therapistSearch' => '',
            'caseStatusFilter' => 'all',
            'accountStatusFilter' => 'all',
        ])) {
            return;
        }

        $this->search = '';
        $this->therapistSearch = '';
        $this->caseStatusFilter = 'all';
        $this->accountStatusFilter = 'all';
        $this->therapistSuggestions = [];
        $this->syncDraftsFromApplied();
        $this->beginFilterApplyDebug();
        $this->refreshFilteredList();
    }

    private function syncDraftsFromApplied(): void
    {
        $this->draftSearch = $this->search;
        $this->draftTherapistSearch = $this->therapistSearch;
        $this->draftCaseStatusFilter = $this->caseStatusFilter;
        $this->draftAccountStatusFilter = $this->accountStatusFilter;
    }

    /**
     * Empty text / "all" / "*" mean unrestricted (*) for that dimension.
     * Active filters are always AND-combined in {@see AdminPatientFilterData}.
     */
    private function normalizeFilterDefaults(): void
    {
        $this->search = $this->wildcardText($this->search) ?? '';
        $this->therapistSearch = $this->wildcardText($this->therapistSearch) ?? '';

        if ($this->caseStatusFilter === '' || $this->caseStatusFilter === '*') {
            $this->caseStatusFilter = 'all';
        }

        if ($this->accountStatusFilter === '' || $this->accountStatusFilter === '*') {
            $this->accountStatusFilter = 'all';
        }
    }

    /**
     * @return non-empty-string|null  Null = match all (*) for this text field.
     */
    private function wildcardText(string $value): ?string
    {
        $trimmed = trim($value);

        if ($trimmed === '' || $trimmed === '*') {
            return null;
        }

        return $trimmed;
    }

    /**
     * Apply / clear rewinds pagination so the next render re-queries
     * with the submitted AND combination of filters.
     */
    private function refreshFilteredList(): void
    {
        $this->resetPage();
    }

    public function updatedPaginators(mixed $page, string $pageName): void
    {
        if ($pageName === 'page') {
            $this->dispatch('page-changed');
        }
    }

    public function disableAccountComingSoon(string $encryptedId): void
    {
        $this->setAccountActive($encryptedId, false);
    }

    public function enableAccountComingSoon(string $encryptedId): void
    {
        $this->setAccountActive($encryptedId, true);
    }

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
            $adminUserId = (int) auth()->id();

            $this->service->unlinkPatientRelationship($patientId, $adminUserId);

            $this->showDeleteModal = false;
            $this->deletingEncryptedPatientId = '';
            $this->deleteConfirmText = '';
            $this->deletingPatientName = '';
            $this->deletingTherapistName = '';
            $this->deletingRelationshipCount = 1;

            $this->resetPage();
            $this->dispatch('$refresh');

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
            $adminUserId = (int) auth()->id();

            $this->service->hardDeletePatient($patientId, $adminUserId);

            $this->closeHardDeleteModal();
            $this->resetPage();
            $this->dispatch('$refresh');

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
        $this->resetPage();

        Notification::make()
            ->title('Patient created')
            ->success()
            ->duration(3000)
            ->send();
    }

    public function createPatientDirectly(): void
    {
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
        $this->resetPage();

        Notification::make()
            ->title('Patient created')
            ->success()
            ->duration(3000)
            ->send();
    }

    /**
     * @return array<string, list<\Illuminate\Contracts\Validation\ValidationRule|string>>
     */
    private function adminPatientCreationValidationRules(bool $linkingExistingUser = false): array
    {
        $emailRules = ['nullable', 'email', 'max:255'];

        if (! $linkingExistingUser) {
            $emailRules[] = UserCredentialGuard::uniqueEmailRule();
        }

        $rules = [
            'addForm_phone' => PhoneNumberRules::optional(),
            'addForm_firstName' => PersonNameRules::required(),
            'addForm_lastName' => PersonNameRules::required(),
            'addForm_middleName' => PersonNameRules::optional(),
            'addForm_dob' => ['required', 'date', 'before:today', 'after:1900-01-01'],
            'addForm_gender' => ['required', 'string', 'in:male,female'],
            'addForm_email' => $emailRules,
            'addForm_password' => ['nullable', 'string', 'min:8', 'confirmed'],
            'addForm_isClinicPatient' => ['boolean'],
            'addForm_isPrivatePatient' => [
                'boolean',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! PatientPracticeSettingGuard::hasAny(
                        $this->addForm_isClinicPatient,
                        $this->addForm_isPrivatePatient,
                    )) {
                        $fail(PatientPracticeSettingGuard::requiredMessage());
                    }
                },
            ],
        ];

        if ($this->addForm_hasGuardian) {
            $rules['addForm_guardianFirstName'] = PersonNameRules::required();
            $rules['addForm_guardianLastName'] = PersonNameRules::required();
            $rules['addForm_guardianPhone'] = PhoneNumberRules::required();
            $rules['addForm_guardianRelationship'] = ['required', 'string', Rule::in(self::GUARDIAN_RELATIONSHIPS)];
        }

        return $rules;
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
        return [
            'addForm_phone.regex' => PhoneNumberRules::invalidMessage(),
            'addForm_firstName.required' => 'First name is required.',
            'addForm_firstName.regex' => 'First name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            'addForm_lastName.required' => 'Last name is required.',
            'addForm_lastName.regex' => 'Last name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            'addForm_middleName.regex' => 'Middle name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            'addForm_dob.required' => 'Date of birth is required.',
            'addForm_dob.before' => 'Date of birth must be in the past.',
            'addForm_gender.required' => 'Gender is required.',
            'addForm_gender.in' => 'Gender must be either male or female.',
            'addForm_email.unique' => 'This email address is already registered.',
            'addForm_guardianFirstName.required' => 'Guardian first name is required.',
            'addForm_guardianFirstName.regex' => 'Guardian first name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            'addForm_guardianLastName.required' => 'Guardian last name is required.',
            'addForm_guardianLastName.regex' => 'Guardian last name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            'addForm_guardianPhone.required' => 'Guardian phone is required.',
            'addForm_guardianPhone.regex' => PhoneNumberRules::invalidMessage(),
            'addForm_guardianRelationship.required' => 'Guardian relationship is required.',
            'addForm_guardianRelationship.in' => 'Please select a valid guardian relationship.',
            'addForm_password.min' => 'Password must be at least 8 characters.',
            'addForm_password.confirmed' => 'Password confirmation does not match.',
            'addTherapistProfileId.required' => 'Select a therapist to assign this patient.',
            'addTherapistProfileId.min' => 'Select a therapist to assign this patient.',
            'addForm_isPrivatePatient' => PatientPracticeSettingGuard::requiredMessage(),
        ];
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
        if (blank($this->addForm_phone)) {
            return false;
        }

        $existingUser = app(IPatientSearchService::class)
            ->userByNormalizedPhone($this->addForm_phone);

        if ($existingUser === null) {
            return false;
        }

        if ($forDirectCreate) {
            if ($this->addTherapistProfileId <= 0) {
                return false;
            }

            $therapistUserId = (int) TherapistProfile::query()
                ->whereKey($this->addTherapistProfileId)
                ->value('user_id');

            if ($therapistUserId <= 0) {
                return false;
            }

            $alreadyLinked = Patient::withoutGlobalScopes()
                ->where('user_id', (int) $existingUser->id)
                ->where('therapist_id', $therapistUserId)
                ->exists();

            if (! $alreadyLinked) {
                return false;
            }

            $this->addError(
                'addForm_phone',
                'A patient with this phone number is already assigned to the selected therapist.',
            );

            return true;
        }

        Cache::forget(PatientRepository::PATIENT_USER_LIST_KEY);

        $this->addError(
            'addForm_phone',
            'A patient with this phone number already exists. Search again and select them from the results.',
        );
        $this->searchState = 'idle';
        $this->searchResults = [];

        return true;
    }

    protected function getViewData(): array
    {
        return $this->withFilterApplyDebugCompletion(
            'admin.patients',
            function (): array {
                // Defaults (empty / all / *) → null (= unrestricted). Non-null
                // dimensions are AND-combined in AdminPatientRepository.
                $filters = new AdminPatientFilterData(
                    search: $this->wildcardText($this->search),
                    therapistSearch: $this->wildcardText($this->therapistSearch),
                    caseStatusFilter: in_array($this->caseStatusFilter, ['open', 'closed'], true) ? $this->caseStatusFilter : null,
                    accountStatusFilter: in_array($this->accountStatusFilter, ['active', 'disabled'], true) ? $this->accountStatusFilter : null,
                );

                $patients = $this->service->list($filters, self::PER_PAGE, $this->getPage());

                // After clearing a tight filter, page can still be past the last page → blank table.
                if ($patients->isEmpty() && $patients->total() > 0 && $this->getPage() > 1) {
                    $this->resetPage();
                    $patients = $this->service->list($filters, self::PER_PAGE, $this->getPage());
                }

                return [
                    'filters' => $filters,
                    'patients' => $patients,
                    'viewData' => [
                        'patients' => $patients,
                        'totalCount' => $patients->total(),
                        'stats' => $this->service->stats(),
                        'therapistOptions' => $this->therapistUserSelectRepository->activeTherapistsForPatientAssignCombobox(),
                    ],
                ];
            },
            function (mixed $result): array {
                if (! is_array($result)) {
                    return [
                        'search' => $this->wildcardText($this->search) ?? '*',
                        'therapistSearch' => $this->wildcardText($this->therapistSearch) ?? '*',
                        'caseStatusFilter' => in_array($this->caseStatusFilter, ['open', 'closed'], true) ? $this->caseStatusFilter : '*',
                        'accountStatusFilter' => in_array($this->accountStatusFilter, ['active', 'disabled'], true) ? $this->accountStatusFilter : '*',
                        'logic' => 'AND between dimensions',
                        'page' => $this->getPage(),
                    ];
                }

                /** @var AdminPatientFilterData $filters */
                $filters = $result['filters'];

                return [
                    'search' => $filters->search ?? '*',
                    'therapistSearch' => $filters->therapistSearch ?? '*',
                    'caseStatusFilter' => $filters->caseStatusFilter ?? '*',
                    'accountStatusFilter' => $filters->accountStatusFilter ?? '*',
                    'logic' => 'AND between dimensions',
                    'page' => $this->getPage(),
                ];
            },
            function (mixed $result): array {
                /** @var array{patients: \Illuminate\Contracts\Pagination\LengthAwarePaginator} $result */
                $patients = $result['patients'];

                return [
                    'total' => $patients->total(),
                    'page' => $patients->currentPage(),
                    'per_page' => $patients->perPage(),
                    'ids' => $this->filterDebugIds($patients->items()),
                ];
            },
        )['viewData'];
    }

    private function setAccountActive(string $encryptedId, bool $active): void
    {
        $patientId = EncryptedId::decode($encryptedId);

        $this->service->setActiveStatus($patientId, $active);

        Notification::make()
            ->title($active ? 'Patient account enabled' : 'Patient account disabled')
            ->success()
            ->duration(3000)
            ->send();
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

    private function refreshTherapistSuggestions(): void
    {
        $this->therapistSuggestions = $this->buildTherapistSuggestions(trim($this->therapistSearch));
    }

    /**
     * @return list<array{encrypted_id: string, name: string, type: ?string, profile_id: int}>
     */
    private function buildTherapistSuggestions(string $term): array
    {
        if ($term === '') {
            return [];
        }

        $like = '%'.strtolower($term).'%';
        $phoneLike = '%'.$term.'%';

        $rows = TherapistProfile::withoutGlobalScopes()
            ->with('user')
            ->join('users', 'users.id', '=', 'therapist_profiles.user_id')
            ->where(function ($q) use ($like, $phoneLike): void {
                $q->whereRaw('LOWER(users.first_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(users.last_name) LIKE ?', [$like])
                    ->orWhereRaw("LOWER(CONCAT(users.first_name, ' ', users.last_name)) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(users.email, '')) LIKE ?", [$like])
                    ->orWhere('users.phone', 'like', $phoneLike);
            })
            ->orderBy('users.first_name')
            ->select('therapist_profiles.*')
            ->limit(8)
            ->get();

        return $rows
            ->map(static function (TherapistProfile $profile): array {
                $user = $profile->user;
                $name = trim(($user?->first_name ?? '').' '.($user?->last_name ?? ''));

                return [
                    'profile_id' => (int) $profile->id,
                    'encrypted_id' => encrypt((int) $profile->id),
                    'name' => $name !== '' ? $name : '—',
                    'type' => $profile->type?->value,
                ];
            })
            ->values()
            ->all();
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
