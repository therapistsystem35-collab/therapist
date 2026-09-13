<?php

declare(strict_types=1);

namespace App\Filament\Physio\Concerns;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Actions\Patient\CheckPatientPhoneDuplicateAction;
use App\Domains\Patients\Actions\Patient\CreatePatientAction;
use App\Domains\Patients\DTO\Patient\CheckPatientPhoneDuplicateData;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Enums\PatientPhoneDuplicateAudience;
use App\Domains\Patients\Exceptions\PatientContactRequiredException;
use App\Domains\Patients\Exceptions\PatientLimitExceededException;
use App\Domains\Patients\Exceptions\PatientPracticeSettingRequiredException;
use App\Domains\Patients\Repositories\PatientRepository;
use App\Domains\Patients\Requests\StorePhysioPatientRules;
use App\Domains\Patients\Services\PatientSearchService;
use App\Domains\Patients\Support\PatientPracticeSettingGuard;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Users\Support\PhoneNumberRules;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Add Patient modal state, search state machine, guardian capture,
 * and create/link mutations for the Physio patients list.
 *
 * Shared by {@see \App\Filament\Physio\Livewire\PhysioPatientModal}
 * (production) and {@see \App\Filament\Physio\Pages\PatientsList}
 * (Pest test bridge / dual-host, Phase 10 pattern).
 */
trait ManagesAddPatientModal
{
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

    /**
     * Terminal state of the modal's search attempt.
     *
     *  - 'idle'     → form open, search not yet executed (or reset)
     *  - 'results'  → 1–20 candidate matches; therapist picks the
     *                 correct row from the scrollable list (each card
     *                 carries its own 'already_mine' flag, so the old
     *                 single-result 'found'/'mine' split is gone)
     *  - 'toomany'  → > 20 candidate matches; UI asks the therapist
     *                 to narrow the search rather than truncate
     *                 silently and risk hiding the correct row
     *  - 'notfound' → 0 matches; "Create new patient" branch enabled
     */
    public string $searchState = 'idle';

    /**
     * Display payload for the result list — array of plain arrays so
     * Livewire can safely serialize it into the JS snapshot. NEVER
     * store Eloquent collections or model instances here; they leak
     * relations and casts into the wire payload.
     *
     * Capped at 20 entries by searchPatient(); anything over that
     * trips the 'toomany' branch and resets this to an empty array.
     *
     * @var list<array{
     *     encrypted_user_id: string,
     *     full_name: string,
     *     initials: string,
     *     phone: ?string,
     *     email: ?string,
     *     dob: ?string,
     *     already_mine: bool,
     *     profile_url: ?string,
     * }>
     */
    public array $searchResults = [];

    /**
     * Flips true when the candidate set exceeded 20 rows. Drives the
     * 'toomany' warning card in the modal. Reset by every search and
     * by resetAddModal().
     */
    public bool $tooManyResults = false;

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

    /**
     * Escape hatch from the 'results' branch into the 'notfound'
     * branch — i.e. the therapist scanned the result list, did not
     * recognise any of the matched users as their patient, and wants
     * to create a brand-new record using the same form values they
     * already typed.
     *
     * Without this, a legitimate near-miss (same first name as some
     * unrelated existing user) would force the therapist to clear
     * the form, re-enter the same data, and pray the second search
     * returns zero rows. The form values stay untouched on purpose;
     * createNewPatient() reads them straight off the component.
     */
    public function forceCreateState(): void
    {
        $this->searchState = 'notfound';
        $this->searchResults = [];
    }

    /**
     * Modal search action.
     *
     * Inputs are individually optional, but the form must yield at
     * least TWO eligible identifying values before the search fires.
     * Eligible: phone (≥ 4 digits), first name, last name, DOB,
     * email. Middle name and gender are NOT eligible — neither is
     * unique enough on its own. The guard blocks single-field
     * submissions so the therapist never fans out a per-user PHP
     * loop on a one-token query.
     *
     * Multi-match flow (returns up to 20 cards):
     *
     *  Candidate set: every users row that has at least one patients
     *  row anywhere in the system, regardless of therapist. The User
     *  model exposes `patient` (HasOne) — singular, because the legacy
     *  HasOne predates the per-therapist split. whereHas only needs
     *  to know "at least one patients row exists for this user_id",
     *  so a HasOne or a HasMany on the same FK produces the same
     *  EXISTS subquery. If that relationship ever returns zero (e.g.
     *  a future schema tweak unhooks the FK), the fallback below
     *  loads the candidate user_ids directly from the patients table
     *  so the search keeps working while a developer investigates.
     *
     *  Filter: each candidate is scored against the supplied fields
     *  with case-insensitive substring matching (phone normalised to
     *  digits-only, both directions, to absorb formatting variants).
     *  A candidate appears in the result list when it matches at
     *  least one criterion. Each card carries a precomputed
     *  `already_mine` flag so the blade does not have to re-query.
     *
     *  Outcomes:
     *  - 0 matches  → searchState = 'notfound' (create-new branch)
     *  - 1–20 cards → searchState = 'results' (scored, best first)
     *  - 21+ cards  → searchState = 'toomany' (asks for narrower
     *                 input; results array is cleared because no
     *                 truncated subset would be honest here — the
     *                 correct row might be the one we cut off)
     */
    public function searchPatient(?array $formPayload = null): void
    {
        $this->hydrateAddPatientFormFromPayload($formPayload);
        $this->normalizeAddFormPhonesForValidation();

        // Phone is optional — the therapist may register a patient
        // with only name (+ optional DOB) at the first encounter. The
        // validate() call only fences format/length on whatever WAS
        // supplied; the "did the user enter ANYTHING usable" rule is
        // enforced by the explicit guard below.
        $this->validate([
            'addForm_phone' => ['nullable', 'string', 'min:4'],
            'addForm_firstName' => ['nullable', 'string', 'max:100'],
            'addForm_lastName' => ['nullable', 'string', 'max:100'],
            'addForm_isClinicPatient' => ['boolean'],
            'addForm_isPrivatePatient' => ['boolean'],
        ], [
            'addForm_phone.min' => 'Enter at least 4 digits of phone number to search.',
            'addForm_firstName.max' => 'First name must not exceed 100 characters.',
            'addForm_lastName.max' => 'Last name must not exceed 100 characters.',
        ]);

        // Field-count guard. Phone alone is sufficient (it is unique
        // system-wide), so a ≥ 4-digit phone bypasses the two-field
        // minimum. All other single-field searches are still rejected —
        // a name, DOB, or email alone fans out too broadly and could
        // hide the correct row behind the 20-card cap. Middle name and
        // gender are intentionally excluded from the eligible set.
        $phoneDigits = strlen((string) preg_replace('/\D+/', '', $this->addForm_phone));
        $phoneAlone  = ! blank($this->addForm_phone) && $phoneDigits >= 4;

        if (! $phoneAlone) {
            $filledFields = collect([
                'firstName' => ! blank($this->addForm_firstName),
                'lastName'  => ! blank($this->addForm_lastName),
                'dob'       => ! blank($this->addForm_dob),
                'email'     => ! blank($this->addForm_email),
            ])->filter()->count();

            // Allow phone + one other field, or two non-phone fields.
            $totalFields = ($phoneDigits >= 4 ? 1 : 0) + $filledFields;

            if ($totalFields < 2) {
                $this->addError(
                    'addForm_phone',
                    'Enter a phone number, or fill in at least 2 other fields (name, date of birth, or email) to search.',
                );

                return;
            }
        }

        if (! $this->assertAddFormPracticeSettingSelected()) {
            return;
        }

        // All search rules (candidate set, score, 20-row cap,
        // result-payload construction) live in PatientSearchService.
        // This page stays a thin coordinator — read the docblock on
        // the service for the full business contract.
        $result = app(PatientSearchService::class)->search(
            criteria: [
                'phone' => $this->addForm_phone,
                'firstName' => $this->addForm_firstName,
                'lastName' => $this->addForm_lastName,
                'dob' => $this->addForm_dob,
                'email' => $this->addForm_email,
            ],
            therapistUserId: (int) (auth()->id() ?? 0),
        );

        $this->searchState = $result['state'];
        $this->searchResults = $result['results'];
        $this->tooManyResults = $result['too_many'];
    }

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
        Cache::forget(PatientRepository::PATIENT_USER_LIST_KEY);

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

        Cache::forget(PatientRepository::PATIENT_USER_LIST_KEY);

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
        $result = app(CheckPatientPhoneDuplicateAction::class)->execute(
            new CheckPatientPhoneDuplicateData(
                phone: (string) $this->addForm_phone,
                forDirectCreate: $forDirectCreate,
                audience: PatientPhoneDuplicateAudience::Physio,
                therapistUserId: (int) (auth()->id() ?? 0),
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

        // Prefer a usable payload phone. When the payload phone is empty
        // (common after Livewire morph wipes the hidden E.164 input) but
        // Alpine already synced a complete number into Livewire via
        // wire.set, keep the existing Livewire value instead of wiping it.
        $payloadPhone = trim((string) ($formPayload['phone'] ?? ''));

        if ($payloadPhone !== '') {
            $this->addForm_phone = $payloadPhone;
        } elseif (trim($this->addForm_phone) === '') {
            $this->addForm_phone = '';
        }

        $this->addForm_firstName = (string) ($formPayload['firstName'] ?? '');
        $this->addForm_lastName = (string) ($formPayload['lastName'] ?? '');
        $this->addForm_middleName = (string) ($formPayload['middleName'] ?? '');
        $this->addForm_dob = (string) ($formPayload['dob'] ?? '');
        $this->addForm_gender = (string) ($formPayload['gender'] ?? '');
        $this->addForm_email = (string) ($formPayload['email'] ?? '');
        $this->addForm_hasGuardian = (bool) ($formPayload['hasGuardian'] ?? false);

        if (array_key_exists('isClinicPatient', $formPayload)) {
            $this->addForm_isClinicPatient = (bool) $formPayload['isClinicPatient'];
        }

        if (array_key_exists('isPrivatePatient', $formPayload)) {
            $this->addForm_isPrivatePatient = (bool) $formPayload['isPrivatePatient'];
        }

        $payloadGuardianPhone = trim((string) ($formPayload['guardianPhone'] ?? ''));

        if ($payloadGuardianPhone !== '') {
            $this->addForm_guardianPhone = $payloadGuardianPhone;
        } elseif (trim($this->addForm_guardianPhone) === '') {
            $this->addForm_guardianPhone = '';
        }

        $this->addForm_guardianFirstName = (string) ($formPayload['guardianFirstName'] ?? '');
        $this->addForm_guardianLastName = (string) ($formPayload['guardianLastName'] ?? '');
        $this->addForm_guardianRelationship = (string) ($formPayload['guardianRelationship'] ?? '');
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
