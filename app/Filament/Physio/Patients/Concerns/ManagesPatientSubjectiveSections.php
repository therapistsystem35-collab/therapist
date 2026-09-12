<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use App\Domains\Patients\Actions\Patient\SavePatientPortalIdentityWithHandoffAction;
use App\Domains\Patients\Actions\Patient\UpdatePatientProfileDetailsAction;
use App\Domains\Patients\DTO\Patient\SavePatientPortalIdentityWithHandoffData;
use App\Domains\Patients\DTO\Patient\UpdateSharedPatientIdentityData;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Enums\PortalIdentitySaveMode;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Interface\Services\IPatientIdentityService;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Requests\UpdatePhysioPatientProfileRules;
use App\Domains\Patients\Services\PatientIdentityService;
use App\Domains\Patients\Support\NationalityHelper;
use App\Domains\Patients\Support\PatientProfileSectionAttributes;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Users\Support\PhoneNumberRules;
use App\Domains\PatientPortal\Interface\Services\IPatientPortalService;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Presenters\UserNamePresenter;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\UserCredentialGuard;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

trait ManagesPatientSubjectiveSections
{
    private function resolvePatientId(): int
    {
        if ($this->patientId <= 0) {
            $this->patientId = $this->decryptPatientId();
        }

        return $this->patientId;
    }

    /**
     * Nested mirror of flat profileForm_* props, rebuilt before validation rules
     * that key on profileForm.* (not used for section persistence).
     *
     * @var array<string, mixed>
     */
    public array $profileForm = [];

    public bool $editingPatientInfo = false;

    public bool $showGuardianHandoffConfirmModal = false;

    public string $profileForm_first_name = '';

    public string $profileForm_middle_name = '';

    public string $profileForm_last_name = '';

    public ?string $profileForm_nationality = null;

    public string $profileForm_nationality_other = '';

    public ?string $profileForm_date_of_birth = null;

    public ?string $profileForm_gender = null;

    public ?string $profileForm_phone = null;

    public ?string $profileForm_family_tel = null;

    public ?string $profileForm_address = null;

    public ?string $profileForm_profession = null;

    public ?string $profileForm_educational_level = null;

    public ?string $profileForm_marital_status = null;

    public ?int $profileForm_nb_children = null;

    public ?string $profileForm_mother_name = null;

    public ?string $profileForm_father_name = null;

    public ?string $profileForm_emergency_contact_name = null;

    public ?string $profileForm_emergency_contact_relation = null;

    public ?string $profileForm_workplace = null;

    public ?string $profileForm_work_phone = null;

    public ?string $profileForm_insurance_provider = null;

    public ?string $profileForm_insurance_holder_name = null;

    public ?string $profileForm_insurance_phone = null;

    public ?string $profileForm_pmh = null;

    public ?string $profileForm_family_history = null;

    public ?string $profileForm_general_health_status = null;

    public ?string $profileForm_activities_personal = null;

    public ?string $profileForm_activities_work = null;

    public ?string $profileForm_activities_devices = null;

    public ?string $profileForm_first_visit_date = null;

    public ?string $profileForm_reffered_by = null;

    public ?string $profileForm_referred_date = null;

    public ?string $profileForm_diagnosis = null;

    public ?string $profileForm_note = null;

    public ?string $profileForm_clinical_note = null;

    public ?string $form_blood_type = null;

    /**
     * Bound to the Patient Info edit-mode email input (display only).
     */
    public string $profileForm_email = '';

    public bool $editingReferral = false;

    public bool $editingNote = false;

    private function fillProfileFormFromPatient(Patient $patient): void
    {
        $this->profileForm = [];
        $this->fillReferralAndNoteFromPatient($patient);
        $this->fillPatientInfoPropertiesFromPatient($patient);
    }

    private function fillReferralAndNoteFromPatient(Patient $patient): void
    {
        $this->profileForm_reffered_by = $patient->reffered_by;
        $this->profileForm_referred_date = $patient->referred_date?->format('Y-m-d');
        $this->profileForm_diagnosis = $patient->diagnosis;
        $this->profileForm_note = $patient->note;
        $this->profileForm_clinical_note = $patient->clinical_note;
        $this->profileForm_pmh = $patient->pmh;
        $this->profileForm_family_history = $patient->family_history;
        $this->profileForm_general_health_status = $patient->general_health_status;
    }

    private function fillPatientInfoPropertiesFromPatient(Patient $patient): void
    {
        $user = $patient->user;

        $nat = $user?->nationality;
        if ($nat === null || $nat === '') {
            $this->profileForm_nationality = null;
            $this->profileForm_nationality_other = '';
        } else {
            $this->profileForm_nationality = NationalityHelper::normalizeForStorage($nat);
            $this->profileForm_nationality_other = '';
        }

        $this->profileForm_first_name = $user?->first_name ?? '';
        $this->profileForm_middle_name = $user?->middle_name ?? '';
        $this->profileForm_last_name = $user?->last_name ?? '';
        $this->profileForm_date_of_birth = $user?->date_of_birth?->format('Y-m-d');
        $gender = strtolower((string) ($user?->gender ?? ''));
        $this->profileForm_gender = in_array($gender, ['male', 'female'], true) ? $gender : null;
        $patientPhone = $user?->phone;
        $this->profileForm_phone = $this->canTherapistEditIdentityField('phone')
            ? $this->normalizedPhoneForDisplay($patientPhone)
            : $patientPhone;
        $this->profileForm_family_tel = $this->normalizedPhoneForDisplay($patient->family_tel);
        $this->profileForm_address = $user?->address;
        $this->profileForm_profession = $patient->profession;
        $this->profileForm_educational_level = $patient->educational_level;
        $this->profileForm_marital_status = $patient->marital_status;
        $this->profileForm_nb_children = $patient->nb_children;
        $this->profileForm_mother_name = $patient->mother_name;
        $this->profileForm_father_name = $patient->father_name;
        $this->profileForm_first_visit_date = $patient->first_visit_date?->format('Y-m-d');
        $this->form_blood_type = $user?->blood_type;
        $this->profileForm_emergency_contact_name = $patient->emergency_contact_name;
        $this->profileForm_emergency_contact_relation = $patient->emergency_contact_relation;
        $this->profileForm_workplace = $patient->workplace;
        $this->profileForm_work_phone = $this->normalizedPhoneForDisplay($patient->work_phone);
        $this->profileForm_insurance_provider = $patient->insurance_provider;
        $this->profileForm_insurance_holder_name = $patient->insurance_holder_name;
        $this->profileForm_insurance_phone = $this->normalizedPhoneForDisplay($patient->insurance_phone);
        $this->profileForm_activities_personal = $patient->activities_personal;
        $this->profileForm_activities_work = $patient->activities_work;
        $this->profileForm_activities_devices = $patient->activities_devices;

        $this->profileForm_email = $user?->email ?? '';
    }

    private function syncArrayProfileFormFromPatientInfoProperties(Patient $patient): void
    {
        $nationality = NationalityHelper::normalizeForStorage($this->profileForm_nationality ?? '') ?? '';

        $nbChildren = $this->profileForm_nb_children !== null ? (string) $this->profileForm_nb_children : '';

        $referralNote = [
            'reffered_by' => $this->profileForm_reffered_by ?? '',
            'referred_date' => $this->profileForm_referred_date ?? '',
            'diagnosis' => $this->profileForm_diagnosis ?? '',
            'note' => $this->profileForm_note ?? '',
        ];

        $this->profileForm = array_merge($referralNote, [
            'first_name' => $this->profileForm_first_name,
            'middle_name' => $this->profileForm_middle_name ?? '',
            'last_name' => $this->profileForm_last_name,
            'file_no' => $patient->file_no,
            'date_of_birth' => $this->profileForm_date_of_birth ?? '',
            'gender' => strtolower((string) ($this->profileForm_gender ?? '')),
            'phone' => $this->profileForm_phone ?? '',
            'family_tel' => $this->profileForm_family_tel,
            'mother_name' => $this->profileForm_mother_name ?? '',
            'father_name' => $this->profileForm_father_name ?? '',
            'nationality' => $nationality,
            'nationality_other' => '',
            'address' => $this->profileForm_address ?? '',
            'profession' => $this->profileForm_profession ?? '',
            'educational_level' => $this->profileForm_educational_level ?? '',
            'marital_status' => $this->profileForm_marital_status ?? '',
            'nb_children' => $nbChildren,
            'first_visit_date' => $this->profileForm_first_visit_date ?? '',
            'email' => $this->profileForm_email,
            'emergency_contact_name' => $this->profileForm_emergency_contact_name,
            'emergency_contact_relation' => $this->profileForm_emergency_contact_relation,
            'workplace' => $this->profileForm_workplace,
            'work_phone' => $this->profileForm_work_phone,
            'insurance_provider' => $this->profileForm_insurance_provider,
            'insurance_holder_name' => $this->profileForm_insurance_holder_name,
            'insurance_phone' => $this->profileForm_insurance_phone,
            'pmh' => $this->profileForm_pmh,
            'family_history' => $this->profileForm_family_history,
            'general_health_status' => $this->profileForm_general_health_status,
            'activities_personal' => $this->profileForm_activities_personal,
            'activities_work' => $this->profileForm_activities_work,
            'activities_devices' => $this->profileForm_activities_devices,
            'clinical_note' => $this->profileForm_clinical_note ?? '',
        ]);
    }

    public function getPatientProperty(): ?Patient
    {
        $patientId = $this->resolvePatientId();
        if ($patientId <= 0) {
            return null;
        }

        $patient = app(IPatientService::class)->findForTherapist($patientId, $this->therapistUserId());
        if ($patient !== null) {
            $patient->loadMissing('user');
        }

        return $patient;
    }

    public function getReportsAccessStatusLabelProperty(): string
    {
        $patient = $this->patient;

        if ($patient === null) {
            return '—';
        }

        return match ($patient->reports_access_status) {
            PatientReportsAccessStatus::Approved => 'Accepted',
            PatientReportsAccessStatus::Pending => 'Pending',
            PatientReportsAccessStatus::Declined => 'Declined',
            PatientReportsAccessStatus::NotApplicable => 'Not requested',
        };
    }

    public function getCanResendReportsAccessProperty(): bool
    {
        $patient = $this->patient;

        return $patient !== null
            && $patient->reports_access_status === PatientReportsAccessStatus::Declined
            && $patient->user?->hasClaimedAccount() === true;
    }

    public function resendReportsAccessRequest(): void
    {
        $patient = $this->patient;

        if ($patient === null) {
            return;
        }

        $this->authorize('update', $patient);

        $sent = app(IPatientPortalService::class)->resendReportsAccessRequest(
            (int) $patient->id,
            $this->therapistUserId(),
        );

        if (! $sent) {
            Notification::make()
                ->title('Unable to resend request')
                ->body('Reports access can only be resent after the patient has declined and logged into the portal.')
                ->warning()
                ->duration(5000)
                ->send();

            return;
        }

        Notification::make()
            ->title('Access request sent')
            ->body('The patient will see Approve and Decline on their My Files page.')
            ->success()
            ->duration(4000)
            ->send();

        unset($this->patient);
    }

    public function getGuardianLinksProperty(): \Illuminate\Support\Collection
    {
        $patient = $this->patient;

        if ($patient === null) {
            return collect();
        }

        return app(IPatientRepository::class)
            ->listActiveGuardianLinksForPatient((int) $patient->id);
    }

    public function canTherapistEditIdentityField(string $field): bool
    {
        if (auth()->user()?->isAdmin()) {
            return in_array($field, PatientIdentityService::SHARED_IDENTITY_FIELDS, true);
        }

        $user = $this->patient?->user;

        if ($user === null) {
            return false;
        }

        return app(IPatientIdentityService::class)->canTherapistEditIdentityField($user, $field);
    }

    public function therapistIdentityFieldLockNotice(string $field): ?string
    {
        $user = $this->patient?->user;

        if ($user === null) {
            return null;
        }

        return app(IPatientIdentityService::class)->therapistIdentityFieldLockNotice($user, $field);
    }

    public function getHasEditablePortalIdentityFieldsProperty(): bool
    {
        foreach (PatientIdentityService::SHARED_IDENTITY_FIELDS as $field) {
            if ($this->canTherapistEditIdentityField($field)) {
                return true;
            }
        }

        return false;
    }

    public function getPortalIdentitySectionLockNoticeProperty(): ?string
    {
        $user = $this->patient?->user;

        if ($user === null) {
            return null;
        }

        $hasLockedField = false;

        foreach (PatientIdentityService::SHARED_IDENTITY_FIELDS as $field) {
            if ($this->therapistIdentityFieldLockNotice($field) !== null) {
                $hasLockedField = true;

                break;
            }
        }

        if (! $hasLockedField) {
            return null;
        }

        if (! $this->hasEditablePortalIdentityFields) {
            return 'Already set — only the patient or an admin can change this.';
        }

        return 'Filled fields are locked. Blank fields below can still be edited.';
    }

    public function openPatientInfoSection(): void
    {
        $this->editingPatientInfo = true;
        $this->js('(() => { const root = document.querySelector(".pp-page"); const data = root && window.Alpine ? Alpine.$data(root) : null; if (data?.goToTab) { data.goToTab("overview", "section-patient-info"); } else { document.getElementById("section-patient-info")?.scrollIntoView({behavior:"smooth", block:"start"}); } })()');
    }

    public function editPatientInfo(): void
    {
        $this->editingPatientInfo = true;
    }

    public function cancelPatientInfo(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            return;
        }

        $this->fillProfileFormFromPatient($patient);
        $this->editingPatientInfo = false;
        $this->resetErrorBag(array_keys(UpdatePhysioPatientProfileRules::patientInfoRules(
            $patient->id,
            phoneRequired: ! $this->patientHasLinkedGuardian(),
        )));
    }

    public function getGuardianHandoffConfirmMessageProperty(): string
    {
        return 'Saving a patient phone number transfers portal sign-in from the guardian to the patient.';
    }

    public function getGuardianHandoffGuardianNameProperty(): string
    {
        $name = UserNamePresenter::format($this->resolveGuardianHandoffLink()?->guardianUser);

        return $name !== '' ? $name : 'Guardian';
    }

    public function getGuardianHandoffRelationshipProperty(): string
    {
        $relationship = $this->resolveGuardianHandoffLink()?->relationship;

        return $relationship !== null && $relationship !== ''
            ? ucfirst($relationship)
            : 'Guardian';
    }

    public function getGuardianHandoffPatientNameProperty(): string
    {
        $user = $this->patient?->user;

        if ($user === null) {
            return 'This patient';
        }

        $name = trim(UserNamePresenter::format($user));

        return $name !== '' ? $name : 'This patient';
    }

    private function resolveGuardianHandoffLink(): ?GuardianPatient
    {
        $patient = $this->patient;

        if ($patient === null) {
            return null;
        }

        return app(IPatientRepository::class)
            ->firstActiveGuardianLinkForPatient((int) $patient->id);
    }

    public function confirmGuardianHandoffSave(): void
    {
        $this->executeOverviewSave(skipHandoffConfirm: true);
        $this->showGuardianHandoffConfirmModal = false;
    }

    public function cancelGuardianHandoffSave(): void
    {
        $this->showGuardianHandoffConfirmModal = false;
    }

    public function savePhone(): void
    {
        $this->savePortalIdentity();
    }

    public function savePortalIdentity(): void
    {
        $this->executePortalIdentitySave(skipHandoffConfirm: false);
    }

    /**
     * Persist portal identity + emergency contact as one overview save.
     */
    public function saveOverviewDetails(): void
    {
        $this->executeOverviewSave(skipHandoffConfirm: false);
    }

    private function executeOverviewSave(bool $skipHandoffConfirm): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            abort(404);
        }

        $this->authorize('update', $patient);

        $this->syncArrayProfileFormFromPatientInfoProperties($patient);
        $this->normalizeProfilePhoneFields();
        $this->normalizeNationalityPresetForForm();

        $this->validate(
            array_merge(
                UpdatePhysioPatientProfileRules::patientContactRules(),
                UpdatePhysioPatientProfileRules::insuranceRules(),
            ),
            UpdatePhysioPatientProfileRules::messages(),
        );

        $user = $patient->user;
        $identityData = null;

        if ($user !== null && $this->hasEditablePortalIdentityFields) {
            $this->assertNoLockedPortalIdentitySubmission($user);
            $identityData = $this->buildPortalIdentitySaveData($user);

            if (! $this->portalIdentityDataIsEmpty($identityData)) {
                $this->validate(
                    $this->portalIdentityValidationRules(
                        $user,
                        ! $this->patientHasLinkedGuardian(),
                        $identityData,
                    ),
                    UpdatePhysioPatientProfileRules::messages(),
                );
            } else {
                $identityData = null;
            }
        }

        if ($user === null) {
            $this->persistProfileSection($patient, [
                'emergency_contact_name' => $this->emptyToNullString($this->profileForm_emergency_contact_name),
                'emergency_contact_relation' => $this->emptyToNullString($this->profileForm_emergency_contact_relation),
                'family_tel' => $this->emptyToNullString($this->profileForm_family_tel),
                'insurance_provider' => $this->emptyToNullString($this->profileForm_insurance_provider),
                'insurance_holder_name' => $this->emptyToNullString($this->profileForm_insurance_holder_name),
                'insurance_phone' => $this->emptyToNullString($this->profileForm_insurance_phone),
            ], refreshDisplay: false);

            $this->refreshPatientDisplayState();
            $this->notifySuccess('Identity, contact, and insurance saved successfully.');
            $this->dispatch('overview-form-saved');
            $this->dispatch('portal-identity-edit-close');
            $this->dispatch('contact-details-edit-close');

            return;
        }

        try {
            $result = app(SavePatientPortalIdentityWithHandoffAction::class)->execute(
                new SavePatientPortalIdentityWithHandoffData(
                    patientId: (int) $patient->id,
                    userId: (int) $user->id,
                    actorUserId: (int) auth()->id(),
                    actorRole: auth()->user()?->isAdmin()
                        ? UserRole::Admin->value
                        : UserRole::Therapist->value,
                    mode: PortalIdentitySaveMode::Overview,
                    skipHandoffConfirm: $skipHandoffConfirm,
                    identity: $identityData,
                    overviewProfileAttributes: PatientProfileSectionAttributes::onlyAllowed([
                        'emergency_contact_name' => $this->emptyToNullString($this->profileForm_emergency_contact_name),
                        'emergency_contact_relation' => $this->emptyToNullString($this->profileForm_emergency_contact_relation),
                        'family_tel' => $this->emptyToNullString($this->profileForm_family_tel),
                        'insurance_provider' => $this->emptyToNullString($this->profileForm_insurance_provider),
                        'insurance_holder_name' => $this->emptyToNullString($this->profileForm_insurance_holder_name),
                        'insurance_phone' => $this->emptyToNullString($this->profileForm_insurance_phone),
                    ]),
                ),
            );
        } catch (ValidationException $exception) {
            $this->mapSharedIdentityValidationErrors($exception);

            return;
        }

        if ($result->requiresHandoffConfirmation) {
            $this->showGuardianHandoffConfirmModal = true;

            return;
        }

        if ($result->activationRateLimitMessage !== null) {
            Notification::make()
                ->title('Phone saved')
                ->body($result->activationRateLimitMessage)
                ->warning()
                ->duration(6000)
                ->send();
        }

        $this->refreshPatientDisplayState();

        $this->notifySuccess('Identity, contact, and insurance saved successfully.');
        $this->dispatch('overview-form-saved');
        $this->dispatch('portal-identity-edit-close');
        $this->dispatch('contact-details-edit-close');
    }

    private function executePortalIdentitySave(bool $skipHandoffConfirm): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            abort(404);
        }

        $user = $patient->user;
        if ($user === null) {
            return;
        }

        $this->authorize('update', $patient);

        $this->syncArrayProfileFormFromPatientInfoProperties($patient);
        $this->normalizeProfilePhoneFields();
        $this->normalizeNationalityPresetForForm();

        $this->assertNoLockedPortalIdentitySubmission($user);

        $data = $this->buildPortalIdentitySaveData($user);

        if ($this->portalIdentityDataIsEmpty($data)) {
            $this->dispatch('portal-identity-edit-close');

            return;
        }

        $this->validate(
            $this->portalIdentityValidationRules(
                $user,
                ! $this->patientHasLinkedGuardian(),
                $data,
            ),
            UpdatePhysioPatientProfileRules::messages(),
        );

        try {
            $result = app(SavePatientPortalIdentityWithHandoffAction::class)->execute(
                new SavePatientPortalIdentityWithHandoffData(
                    patientId: (int) $patient->id,
                    userId: (int) $user->id,
                    actorUserId: (int) auth()->id(),
                    actorRole: auth()->user()?->isAdmin()
                        ? UserRole::Admin->value
                        : UserRole::Therapist->value,
                    mode: PortalIdentitySaveMode::IdentityOnly,
                    skipHandoffConfirm: $skipHandoffConfirm,
                    identity: $data,
                    overviewProfileAttributes: null,
                ),
            );
        } catch (ValidationException $exception) {
            $this->mapSharedIdentityValidationErrors($exception);

            return;
        }

        if ($result->requiresHandoffConfirmation) {
            $this->showGuardianHandoffConfirmModal = true;

            return;
        }

        if ($result->activationRateLimitMessage !== null) {
            Notification::make()
                ->title('Phone saved')
                ->body($result->activationRateLimitMessage)
                ->warning()
                ->duration(6000)
                ->send();
        }

        $this->refreshPatientDisplayState();

        $this->notifySuccess('Portal identity saved successfully.');
        $this->dispatch('portal-identity-edit-close');
        $this->dispatch('overview-form-saved');
    }

    public function savePatientContact(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            abort(404);
        }

        $this->authorize('update', $patient);

        // Sync nested profileForm only for validation rule keys (profileForm.*).
        $this->syncArrayProfileFormFromPatientInfoProperties($patient);
        $this->normalizeProfilePhoneFields();

        $this->validate(
            UpdatePhysioPatientProfileRules::patientContactRules(),
            UpdatePhysioPatientProfileRules::messages(),
        );

        $this->persistProfileSection($patient, [
            'emergency_contact_name' => $this->emptyToNullString($this->profileForm_emergency_contact_name),
            'emergency_contact_relation' => $this->emptyToNullString($this->profileForm_emergency_contact_relation),
            'family_tel' => $this->emptyToNullString($this->profileForm_family_tel),
        ]);

        $this->notifySuccess('Contact details saved successfully.');
        $this->dispatch('contact-details-edit-close');
    }

    public function savePatientInfo(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            abort(404);
        }

        $this->authorize('update', $patient);

        $this->syncArrayProfileFormFromPatientInfoProperties($patient);

        $this->normalizeNbChildrenForForm();
        $this->normalizeProfilePhoneFields();
        $this->normalizeNationalityPresetForForm();

        $this->validate(
            UpdatePhysioPatientProfileRules::patientInfoRules(
                $patient->id,
                phoneRequired: ! $this->patientHasLinkedGuardian(),
            ),
            UpdatePhysioPatientProfileRules::messages(),
        );

        $this->persistProfileSection($patient, [
            'profession' => $this->emptyToNullString($this->profileForm_profession),
            'educational_level' => $this->emptyToNullString($this->profileForm_educational_level),
            'marital_status' => $this->emptyToNullString($this->profileForm_marital_status),
            'nb_children' => $this->normalizedNbChildrenFromFlat(),
            'mother_name' => $this->emptyToNullString($this->profileForm_mother_name),
            'father_name' => $this->emptyToNullString($this->profileForm_father_name),
            'first_visit_date' => $this->emptyToNullString($this->profileForm_first_visit_date),
            'workplace' => $this->emptyToNullString($this->profileForm_workplace),
            'work_phone' => $this->emptyToNullString($this->profileForm_work_phone),
        ]);
        $this->editingPatientInfo = false;
        $this->profileForm_email = '';

        $this->notifySuccess('Patient info saved successfully.');
        $this->dispatch('patient-info-edit-close');
    }

    /**
     * Persist Social & Background + Clinical note as one clinical intake save.
     */
    public function saveClinicalIntakeDetails(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            abort(404);
        }

        $this->authorize('update', $patient);

        $this->syncArrayProfileFormFromPatientInfoProperties($patient);
        $this->normalizeNbChildrenForForm();
        $this->normalizeProfilePhoneFields();

        $this->validate(
            UpdatePhysioPatientProfileRules::clinicalIntakeRules(),
            UpdatePhysioPatientProfileRules::messages(),
        );

        $this->persistProfileSection($patient, [
            'profession' => $this->emptyToNullString($this->profileForm_profession),
            'educational_level' => $this->emptyToNullString($this->profileForm_educational_level),
            'marital_status' => $this->emptyToNullString($this->profileForm_marital_status),
            'nb_children' => $this->normalizedNbChildrenFromFlat(),
            'mother_name' => $this->emptyToNullString($this->profileForm_mother_name),
            'father_name' => $this->emptyToNullString($this->profileForm_father_name),
            'first_visit_date' => $this->emptyToNullString($this->profileForm_first_visit_date),
            'workplace' => $this->emptyToNullString($this->profileForm_workplace),
            'work_phone' => $this->emptyToNullString($this->profileForm_work_phone),
            'clinical_note' => $this->emptyToNullString($this->profileForm_clinical_note),
        ]);

        $this->editingPatientInfo = false;
        $this->editingNote = false;

        $this->notifySuccess('Clinical intake saved successfully.');
        $this->dispatch('clinical-intake-form-saved');
        $this->dispatch('patient-info-edit-close');
        $this->dispatch('activities-edit-close');
    }

    public function saveInsuranceReferralDetails(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            abort(404);
        }

        $this->authorize('update', $patient);

        $this->syncArrayProfileFormFromPatientInfoProperties($patient);
        $this->validate(
            UpdatePhysioPatientProfileRules::diagnosisFamilyHistoryRules(),
            UpdatePhysioPatientProfileRules::messages(),
        );

        $this->persistProfileSection($patient, [
            'diagnosis' => $this->emptyToNullString($this->profileForm_diagnosis),
            'family_history' => $this->emptyToNullString($this->profileForm_family_history),
        ]);

        $this->editingReferral = false;

        $this->notifySuccess('Referral diagnosis & family history saved successfully.');
        $this->dispatch('insurance-referral-form-saved');
        $this->dispatch('insurance-edit-close');
    }

    public function editReferral(): void
    {
        $this->editingReferral = true;
    }

    public function cancelReferral(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            return;
        }

        $this->editingReferral = false;
        $this->profileForm_reffered_by = $patient->reffered_by;
        $this->profileForm_referred_date = $patient->referred_date?->format('Y-m-d');
        $this->profileForm_diagnosis = $patient->diagnosis;
        $this->profileForm_note = $patient->note;
        $this->profileForm_pmh = $patient->pmh;
        $this->profileForm_family_history = $patient->family_history;
        $this->profileForm_general_health_status = $patient->general_health_status;
        $this->resetErrorBag(array_keys(UpdatePhysioPatientProfileRules::referralRules()));
    }

    public function saveReferral(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            abort(404);
        }

        $this->authorize('update', $patient);

        $this->syncArrayProfileFormFromPatientInfoProperties($patient);

        $this->validate(
            UpdatePhysioPatientProfileRules::referralRules(),
            UpdatePhysioPatientProfileRules::messages(),
        );

        $this->persistProfileSection($patient, [
            'reffered_by' => $this->emptyToNullString($this->profileForm_reffered_by),
            'referred_date' => $this->emptyToNullString($this->profileForm_referred_date),
            'diagnosis' => $this->emptyToNullString($this->profileForm_diagnosis),
            'note' => $this->emptyToNullString($this->profileForm_note),
            'pmh' => $this->emptyToNullString($this->profileForm_pmh),
            'family_history' => $this->emptyToNullString($this->profileForm_family_history),
            'general_health_status' => $this->emptyToNullString($this->profileForm_general_health_status),
        ]);
        $this->editingReferral = false;

        $this->notifySuccess('Referral & diagnosis saved.');
    }

    public function saveInsurance(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            abort(404);
        }

        $this->authorize('update', $patient);

        $this->syncArrayProfileFormFromPatientInfoProperties($patient);
        $this->normalizeProfilePhoneFields();

        $this->validate(
            UpdatePhysioPatientProfileRules::insuranceRules(),
            UpdatePhysioPatientProfileRules::messages(),
        );

        $this->persistProfileSection($patient, [
            'insurance_provider' => $this->emptyToNullString($this->profileForm_insurance_provider),
            'insurance_holder_name' => $this->emptyToNullString($this->profileForm_insurance_holder_name),
            'insurance_phone' => $this->emptyToNullString($this->profileForm_insurance_phone),
        ]);

        $this->notifySuccess('Insurance saved.');
        $this->dispatch('insurance-edit-close');
    }

    public function saveActivities(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            abort(404);
        }

        $this->authorize('update', $patient);

        $this->syncArrayProfileFormFromPatientInfoProperties($patient);

        $this->validate(
            UpdatePhysioPatientProfileRules::activitiesRules(),
            UpdatePhysioPatientProfileRules::messages(),
        );

        $this->persistProfileSection($patient, [
            'activities_personal' => $this->emptyToNullString($this->profileForm_activities_personal),
            'activities_work' => $this->emptyToNullString($this->profileForm_activities_work),
            'activities_devices' => $this->emptyToNullString($this->profileForm_activities_devices),
        ]);

        $this->notifySuccess('Activities saved.');
        $this->dispatch('activities-edit-close');
    }

    public function editNote(): void
    {
        $this->editingNote = true;
    }

    public function cancelNote(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            return;
        }

        $this->editingNote = false;
        $this->profileForm_clinical_note = $patient->clinical_note;
        $this->resetErrorBag(array_keys(UpdatePhysioPatientProfileRules::clinicalNoteRules()));
    }

    public function saveNote(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            abort(404);
        }

        $this->authorize('update', $patient);

        $this->syncArrayProfileFormFromPatientInfoProperties($patient);

        $this->validate(
            UpdatePhysioPatientProfileRules::clinicalNoteRules(),
            UpdatePhysioPatientProfileRules::messages(),
        );

        $this->persistProfileSection($patient, [
            'clinical_note' => $this->emptyToNullString($this->profileForm_clinical_note),
        ]);
        $this->editingNote = false;

        $this->notifySuccess('Clinical note saved.');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function persistProfileSection(Patient $patient, array $attributes, bool $refreshDisplay = true): void
    {
        $updated = app(UpdatePatientProfileDetailsAction::class)->executeAttributes(
            $patient,
            PatientProfileSectionAttributes::onlyAllowed($attributes),
        );

        if ($refreshDisplay) {
            $this->refreshPatientDisplayState($updated);
        }
    }

    /**
     * Livewire memoizes {@see getPatientProperty()} for the component lifecycle.
     * Bust that cache after any save so view-mode fields reflect the latest DB state.
     */
    private function refreshPatientDisplayState(?Patient $patient = null): void
    {
        unset($this->patient);

        $fresh = $patient ?? $this->patient;

        if ($fresh !== null) {
            $fresh->loadMissing('user');
            $this->fillProfileFormFromPatient($fresh);
        }
    }

    private function mapSharedIdentityValidationErrors(ValidationException $exception): void
    {
        foreach ($exception->errors() as $field => $messages) {
            $formKey = match ($field) {
                'phone' => 'profileForm.phone',
                'email' => 'profileForm.email',
                'first_name' => 'profileForm.first_name',
                'last_name' => 'profileForm.last_name',
                'middle_name' => 'profileForm.middle_name',
                'date_of_birth' => 'profileForm.date_of_birth',
                'gender' => 'profileForm.gender',
                default => 'profileForm.'.$field,
            };

            $this->addError($formKey, $messages[0] ?? 'Invalid value.');
        }
    }

    private function buildPortalIdentitySaveData(User $user): UpdateSharedPatientIdentityData
    {
        $nationality = $this->resolvedNationalityForSave();

        return new UpdateSharedPatientIdentityData(
            firstName: $this->portalFieldPayload($user, 'first_name', (string) ($this->profileForm_first_name ?? '')),
            lastName: $this->portalFieldPayload($user, 'last_name', (string) ($this->profileForm_last_name ?? '')),
            middleName: $this->portalFieldPayload($user, 'middle_name', (string) ($this->profileForm_middle_name ?? '')),
            dateOfBirth: $this->portalFieldPayload($user, 'date_of_birth', (string) ($this->profileForm_date_of_birth ?? '')),
            gender: $this->portalFieldPayload($user, 'gender', strtolower((string) ($this->profileForm_gender ?? ''))),
            phone: $this->portalFieldPayload($user, 'phone', (string) ($this->profileForm_phone ?? '')),
            email: $this->portalFieldPayload($user, 'email', (string) ($this->profileForm_email ?? '')),
            nationality: $this->portalFieldPayload($user, 'nationality', $nationality),
            bloodType: $this->portalFieldPayload($user, 'blood_type', (string) ($this->form_blood_type ?? '')),
            address: $this->portalFieldPayload($user, 'address', (string) ($this->profileForm_address ?? '')),
        );
    }

    private function portalFieldPayload(User $user, string $field, string $submitted): ?string
    {
        if (! $this->canTherapistEditIdentityField($field)) {
            return null;
        }

        return $this->portalFieldWouldChange($user, $field, $submitted)
            ? $submitted
            : null;
    }

    private function portalFieldWouldChange(User $user, string $field, string $submitted): bool
    {
        $original = match ($field) {
            'date_of_birth' => $user->date_of_birth?->format('Y-m-d') ?? '',
            'nationality' => (string) ($user->nationality ?? ''),
            default => (string) ($user->{$field} ?? ''),
        };

        if ($field === 'nationality') {
            $submitted = $this->resolvedNationalityForSave();
        }

        return $this->sharedFieldChanged($original !== '' ? $original : null, $submitted);
    }

    private function assertNoLockedPortalIdentitySubmission(User $user): void
    {
        $submittedByField = [
            'first_name' => (string) ($this->profileForm_first_name ?? ''),
            'last_name' => (string) ($this->profileForm_last_name ?? ''),
            'middle_name' => (string) ($this->profileForm_middle_name ?? ''),
            'date_of_birth' => (string) ($this->profileForm_date_of_birth ?? ''),
            'gender' => strtolower((string) ($this->profileForm_gender ?? '')),
            'phone' => (string) ($this->profileForm_phone ?? ''),
            'email' => (string) ($this->profileForm_email ?? ''),
            'nationality' => $this->resolvedNationalityForSave(),
            'blood_type' => (string) ($this->form_blood_type ?? ''),
            'address' => (string) ($this->profileForm_address ?? ''),
        ];

        foreach (PatientIdentityService::SHARED_IDENTITY_FIELDS as $field) {
            if (! $this->portalFieldWouldChange($user, $field, $submittedByField[$field])) {
                continue;
            }

            if (! $this->canTherapistEditIdentityField($field)) {
                abort(403);
            }
        }
    }

    private function resolvedNationalityForSave(): string
    {
        $nationality = $this->profileForm_nationality ?? '';

        if ($nationality === 'Other') {
            return trim($this->profileForm_nationality_other);
        }

        return trim((string) $nationality);
    }

    private function portalIdentityDataIsEmpty(UpdateSharedPatientIdentityData $data): bool
    {
        return $data->firstName === null
            && $data->lastName === null
            && $data->middleName === null
            && $data->dateOfBirth === null
            && $data->gender === null
            && $data->phone === null
            && $data->email === null
            && $data->nationality === null
            && $data->bloodType === null
            && $data->address === null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function patientHasLinkedGuardian(): bool
    {
        return $this->guardianLinks->isNotEmpty();
    }

    /**
     * Validate only identity fields included in this save payload.
     * Unchanged blank editable fields must not block a partial overview save.
     *
     * @return array<string, array<int, mixed>>
     */
    private function portalIdentityValidationRules(
        User $user,
        bool $phoneRequired = true,
        ?UpdateSharedPatientIdentityData $changing = null,
    ): array {
        $allRules = array_merge(
            UpdatePhysioPatientProfileRules::userIdentityRules($phoneRequired),
            UpdatePhysioPatientProfileRules::portalPatientIdentityRules(),
        );

        $changingFields = $changing !== null
            ? $this->portalIdentityChangingFields($changing)
            : null;

        $rules = [];

        foreach ($allRules as $key => $rule) {
            $field = match ($key) {
                'profileForm.first_name' => 'first_name',
                'profileForm.middle_name' => 'middle_name',
                'profileForm.last_name' => 'last_name',
                'profileForm.date_of_birth' => 'date_of_birth',
                'profileForm.gender' => 'gender',
                'profileForm.phone' => 'phone',
                'profileForm.email' => 'email',
                'profileForm.nationality' => 'nationality',
                'profileForm.nationality_other' => 'nationality',
                'profileForm.address' => 'address',
                'form_blood_type' => 'blood_type',
                default => null,
            };

            if ($field === null || ! $this->canTherapistEditIdentityField($field)) {
                continue;
            }

            if ($changingFields !== null && ! in_array($field, $changingFields, true)) {
                continue;
            }

            $rules[$key] = $rule;
        }

        if (
            $this->canTherapistEditIdentityField('email')
            && ($changingFields === null || in_array('email', $changingFields, true))
        ) {
            $rules['profileForm.email'] = [
                'nullable',
                'email:rfc',
                'max:255',
                UserCredentialGuard::uniqueEmailRule((int) $user->id),
            ];
        }

        return $rules;
    }

    /**
     * @return list<string>
     */
    private function portalIdentityChangingFields(UpdateSharedPatientIdentityData $data): array
    {
        $fields = [];

        if ($data->firstName !== null) {
            $fields[] = 'first_name';
        }
        if ($data->lastName !== null) {
            $fields[] = 'last_name';
        }
        if ($data->middleName !== null) {
            $fields[] = 'middle_name';
        }
        if ($data->dateOfBirth !== null) {
            $fields[] = 'date_of_birth';
        }
        if ($data->gender !== null) {
            $fields[] = 'gender';
        }
        if ($data->phone !== null) {
            $fields[] = 'phone';
        }
        if ($data->email !== null) {
            $fields[] = 'email';
        }
        if ($data->nationality !== null) {
            $fields[] = 'nationality';
        }
        if ($data->bloodType !== null) {
            $fields[] = 'blood_type';
        }
        if ($data->address !== null) {
            $fields[] = 'address';
        }

        return $fields;
    }

    private function sharedFieldChanged(?string $original, string $submitted): bool
    {
        return trim((string) ($original ?? '')) !== trim($submitted);
    }

    private function normalizedNbChildrenFromFlat(): ?int
    {
        if ($this->profileForm_nb_children === null) {
            return null;
        }

        return (int) $this->profileForm_nb_children;
    }

    private function normalizeNbChildrenForForm(): void
    {
        if (trim((string) ($this->profileForm['nb_children'] ?? '')) === '') {
            $this->profileForm['nb_children'] = '';
        } else {
            $this->profileForm['nb_children'] = (string) (int) $this->profileForm['nb_children'];
        }
    }

    /**
     * Same live path as Add Patient: once a composed/local number is valid,
     * write the shared normalizer result back so the country-picker local
     * field shows the leading 0 (1844622 → 01844622).
     */
    public function updated(string $property): void
    {
        if (! in_array($property, [
            'profileForm_phone',
            'profileForm_family_tel',
            'profileForm_work_phone',
            'profileForm_insurance_phone',
        ], true)) {
            return;
        }

        if ($property === 'profileForm_phone' && ! $this->canTherapistEditIdentityField('phone')) {
            return;
        }

        $normalized = app(PhoneE164Normalizer::class)->formatOrBlank($this->{$property}) ?? '';

        if ($normalized === '' || ! PhoneNumberRules::isValid($normalized)) {
            return;
        }

        $this->{$property} = $normalized;
    }

    private function normalizedPhoneForDisplay(?string $phone): ?string
    {
        $trimmed = trim((string) $phone);

        if ($trimmed === '') {
            return $phone;
        }

        $normalized = app(PhoneE164Normalizer::class)->format($trimmed) ?? $trimmed;

        return PhoneNumberRules::isValid($normalized) ? $normalized : $phone;
    }

    private function normalizeProfilePhoneFields(): void
    {
        foreach (['phone', 'family_tel', 'work_phone', 'insurance_phone'] as $key) {
            // Locked portal phone must stay untouched — rewriting it to the
            // padded local form looks like an identity edit and 403s the save.
            if ($key === 'phone' && ! $this->canTherapistEditIdentityField('phone')) {
                continue;
            }

            $this->normalizeOptionalInternationalPhone($key);
        }
    }

    private function normalizeOptionalInternationalPhone(string $key): void
    {
        $raw = $this->profileForm[$key] ?? null;
        $trimmed = trim((string) $raw);

        if ($trimmed === '') {
            $this->profileForm[$key] = null;
            $this->syncProfileFormPhonePropertyFromArrayKey($key, null);

            return;
        }

        $formatted = app(PhoneE164Normalizer::class)->format($trimmed) ?? $trimmed;
        $this->profileForm[$key] = $formatted;
        $this->syncProfileFormPhonePropertyFromArrayKey($key, $formatted);
    }

    private function syncProfileFormPhonePropertyFromArrayKey(string $key, ?string $value): void
    {
        $property = match ($key) {
            'phone' => 'profileForm_phone',
            'family_tel' => 'profileForm_family_tel',
            'work_phone' => 'profileForm_work_phone',
            'insurance_phone' => 'profileForm_insurance_phone',
            default => null,
        };

        if ($property !== null && property_exists($this, $property)) {
            $this->{$property} = $value;
        }
    }

    private function normalizeNationalityPresetForForm(): void
    {
        $v = $this->profileForm['nationality'] ?? null;
        if ($v === '') {
            $this->profileForm['nationality'] = null;
        } else {
            $this->profileForm['nationality'] = NationalityHelper::normalizeForStorage($v);
        }
    }

    private function emptyToNullString(?string $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
