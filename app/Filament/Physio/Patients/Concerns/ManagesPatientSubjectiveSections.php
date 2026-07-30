<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use App\Domains\Automation\Exceptions\ActivationRateLimitException;
use App\Domains\PatientPortal\Actions\SendPatientActivationAction;
use App\Domains\PatientPortal\DTO\SendPatientActivationData;
use App\Domains\Patients\Actions\Medication\CreateMedicationAction;
use App\Domains\Patients\Actions\Medication\DeleteMedicationAction;
use App\Domains\Patients\Actions\Medication\UpdateMedicationAction;
use App\Domains\Patients\Actions\Patient\UpdatePatientProfileDetailsAction;
use App\Domains\Patients\Actions\UpdateSharedPatientIdentityAction;
use App\Domains\Patients\DTO\Medication\CreateMedicationData;
use App\Domains\Patients\DTO\Medication\UpdateMedicationData;
use App\Domains\Patients\DTO\Patient\UpdateSharedPatientIdentityData;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Exceptions\MedicationEndDateBeforeStartDateException;
use App\Domains\Patients\Interface\Services\IMedicationService;
use App\Domains\Patients\Interface\Services\IPatientIdentityService;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\MedicationHistory;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Requests\UpdatePhysioPatientProfileRequest;
use App\Domains\Patients\Services\PatientIdentityService;
use App\Domains\Patients\Support\NationalityHelper;
use App\Domains\Patients\Support\PatientProfileSectionAttributes;
use App\Domains\Patients\Support\PhoneE164Normalizer;
use App\Domains\PatientPortal\Interface\Services\IPatientPortalService;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\UserCredentialGuard;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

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

    public bool $showAddMedication = false;

    public string $medForm_name = '';

    public ?string $medForm_dosage = null;

    public ?string $medForm_frequency = null;

    public ?string $medForm_start_date = null;

    public ?string $medForm_end_date = null;

    #[Locked]
    public ?int $editingMedicationId = null;

    public string $medEditForm_name = '';

    public ?string $medEditForm_dosage = null;

    public ?string $medEditForm_frequency = null;

    public ?string $medEditForm_start_date = null;

    public ?string $medEditForm_end_date = null;

    #[Locked]
    public ?int $deletingMedicationId = null;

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
        $this->profileForm_phone = $patient->phone;
        $this->profileForm_family_tel = $patient->family_tel;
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
        $this->profileForm_work_phone = $patient->work_phone;
        $this->profileForm_insurance_provider = $patient->insurance_provider;
        $this->profileForm_insurance_holder_name = $patient->insurance_holder_name;
        $this->profileForm_insurance_phone = $patient->insurance_phone;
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
            $patient->loadMissing([
                'medicationHistory' => static function ($query): void {
                    $query->orderByDesc('start_date')->orderByDesc('id');
                },
            ]);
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

        return GuardianPatient::query()
            ->where('patient_id', $patient->id)
            ->with('guardianUser')
            ->orderBy('created_at')
            ->get();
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

    public function getMedicationsProperty(): Collection
    {
        $patient = $this->patient;

        if ($patient === null) {
            return new Collection;
        }

        return app(IMedicationService::class)->listForPatient((int) $patient->user_id);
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
        $this->resetErrorBag(array_keys(UpdatePhysioPatientProfileRequest::patientInfoRules(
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
        return $this->resolveGuardianHandoffLink()?->guardianUser?->fullName() ?? 'Guardian';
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

        $name = trim($user->fullName());

        return $name !== '' ? $name : 'This patient';
    }

    private function resolveGuardianHandoffLink(): ?GuardianPatient
    {
        $patient = $this->patient;

        if ($patient === null) {
            return null;
        }

        return GuardianPatient::query()
            ->where('patient_id', $patient->id)
            ->with('guardianUser')
            ->orderBy('created_at')
            ->first();
    }

    public function confirmGuardianHandoffSave(): void
    {
        $this->executePortalIdentitySave(skipHandoffConfirm: true);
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
        $this->normalizeOptionalInternationalPhone('phone');
        $this->normalizeNationalityPresetForForm();

        $this->assertNoLockedPortalIdentitySubmission($user);

        $data = $this->buildPortalIdentitySaveData($user);

        if ($this->portalIdentityDataIsEmpty($data)) {
            $this->dispatch('portal-identity-edit-close');

            return;
        }

        $this->validate(
            $this->portalIdentityValidationRules($user, ! $this->patientHasLinkedGuardian()),
            UpdatePhysioPatientProfileRequest::messages(),
        );

        $submittedPhone = trim((string) ($this->profileForm_phone ?? ''));

        if (
            ! $skipHandoffConfirm
            && app(IPatientIdentityService::class)->requiresGuardianHandoffConfirmation($user, $submittedPhone)
        ) {
            $this->showGuardianHandoffConfirmModal = true;

            return;
        }

        try {
            $actorRole = auth()->user()?->isAdmin()
                ? UserRole::Admin->value
                : UserRole::Therapist->value;

            app(UpdateSharedPatientIdentityAction::class)->execute(
                (int) $user->id,
                $data,
                (int) auth()->id(),
                $actorRole,
            );
        } catch (ValidationException $exception) {
            $this->mapSharedIdentityValidationErrors($exception);

            return;
        }

        $this->maybeDispatchHandoffActivation($patient, $user->fresh() ?? $user, $data);

        $this->refreshPatientDisplayState();

        $this->notifySuccess('Portal identity saved successfully.');
        $this->dispatch('portal-identity-edit-close');
    }

    private function maybeDispatchHandoffActivation(
        Patient $patient,
        User $user,
        UpdateSharedPatientIdentityData $data,
    ): void {
        if ($data->phone === null || trim($data->phone) === '') {
            return;
        }

        if (! app(IPatientIdentityService::class)->shouldSendHandoffActivation($user)) {
            return;
        }

        try {
            app(SendPatientActivationAction::class)->execute(new SendPatientActivationData(
                patientId: (int) $patient->id,
                phone: trim($data->phone),
                actorUserId: (int) auth()->id(),
            ));
        } catch (ActivationRateLimitException $exception) {
            Notification::make()
                ->title('Phone saved')
                ->body($exception->getMessage())
                ->warning()
                ->duration(6000)
                ->send();
        }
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
        $this->normalizeOptionalInternationalPhone('family_tel');

        $this->validate(
            UpdatePhysioPatientProfileRequest::patientContactRules(),
            UpdatePhysioPatientProfileRequest::messages(),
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
        $this->normalizeOptionalInternationalPhone('phone');
        $this->normalizeOptionalInternationalPhone('family_tel');
        $this->normalizeOptionalInternationalPhone('work_phone');
        $this->normalizeNationalityPresetForForm();

        $this->validate(
            UpdatePhysioPatientProfileRequest::patientInfoRules(
                $patient->id,
                phoneRequired: ! $this->patientHasLinkedGuardian(),
            ),
            UpdatePhysioPatientProfileRequest::messages(),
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
        $this->resetErrorBag(array_keys(UpdatePhysioPatientProfileRequest::referralRules()));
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
            UpdatePhysioPatientProfileRequest::referralRules(),
            UpdatePhysioPatientProfileRequest::messages(),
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
        $this->normalizeOptionalInternationalPhone('insurance_phone');

        $this->validate(
            UpdatePhysioPatientProfileRequest::insuranceRules(),
            UpdatePhysioPatientProfileRequest::messages(),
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
            UpdatePhysioPatientProfileRequest::activitiesRules(),
            UpdatePhysioPatientProfileRequest::messages(),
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
        $this->resetErrorBag(array_keys(UpdatePhysioPatientProfileRequest::clinicalNoteRules()));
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
            UpdatePhysioPatientProfileRequest::clinicalNoteRules(),
            UpdatePhysioPatientProfileRequest::messages(),
        );

        $this->persistProfileSection($patient, [
            'clinical_note' => $this->emptyToNullString($this->profileForm_clinical_note),
        ]);
        $this->editingNote = false;

        $this->notifySuccess('Clinical note saved.');
    }

    public function refreshMedications(): void
    {
        // Medications are loaded via the computed medications property on each render.
    }

    public function showAddMedicationForm(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            return;
        }

        $this->authorize('update', $patient);

        $this->showAddMedication = true;
        $this->editingMedicationId = null;
        $this->deletingMedicationId = null;
        $this->medForm_name = '';
        $this->medForm_dosage = null;
        $this->medForm_frequency = null;
        $this->medForm_start_date = null;
        $this->medForm_end_date = null;
        $this->resetErrorBag([
            'medForm_name',
            'medForm_dosage',
            'medForm_frequency',
            'medForm_start_date',
            'medForm_end_date',
        ]);
    }

    public function cancelAddMedication(): void
    {
        $this->showAddMedication = false;
        $this->resetErrorBag([
            'medForm_name',
            'medForm_dosage',
            'medForm_frequency',
            'medForm_start_date',
            'medForm_end_date',
        ]);
    }

    public function saveMedication(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            abort(404);
        }

        $this->authorize('update', $patient);

        $this->validate([
            'medForm_name' => ['required', 'string', 'max:255'],
            'medForm_dosage' => ['nullable', 'string', 'max:255'],
            'medForm_frequency' => ['nullable', 'string', 'max:255'],
            'medForm_start_date' => ['nullable', 'date'],
            'medForm_end_date' => [
                'nullable',
                'date',
                Rule::when(
                    filled($this->medForm_start_date),
                    'after_or_equal:medForm_start_date',
                ),
            ],
        ], [
            'medForm_end_date.after_or_equal' => 'End date must be on or after the start date.',
        ]);

        $data = new CreateMedicationData(
            patientUserId: (int) $patient->user_id,
            medicationName: trim($this->medForm_name),
            dosage: $this->emptyToNullString($this->medForm_dosage),
            frequency: $this->emptyToNullString($this->medForm_frequency),
            startDate: $this->emptyToNullString($this->medForm_start_date),
            endDate: $this->emptyToNullString($this->medForm_end_date),
        );

        try {
            app(CreateMedicationAction::class)->execute($data);
        } catch (MedicationEndDateBeforeStartDateException $exception) {
            $this->addError('medForm_end_date', $exception->getMessage());

            return;
        }

        $this->showAddMedication = false;
        $this->refreshMedications();
        $this->notifySuccess('Medication added.');
    }

    public function editMedication(int $id): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            return;
        }

        $this->authorize('update', $patient);

        $medication = app(IMedicationService::class)->findById($id);
        if ($medication === null || ! $this->medicationBelongsToPatient($medication, $patient)) {
            return;
        }

        $this->editingMedicationId = $id;
        $this->showAddMedication = false;
        $this->deletingMedicationId = null;
        $this->medEditForm_name = (string) $medication->medicationm_name;
        $this->medEditForm_dosage = $medication->dosage;
        $this->medEditForm_frequency = $medication->frequency;
        $this->medEditForm_start_date = $medication->start_date?->format('Y-m-d');
        $this->medEditForm_end_date = $medication->end_date?->format('Y-m-d');
        $this->resetErrorBag([
            'medEditForm_name',
            'medEditForm_dosage',
            'medEditForm_frequency',
            'medEditForm_start_date',
            'medEditForm_end_date',
        ]);
    }

    public function cancelEditMedication(): void
    {
        $this->editingMedicationId = null;
        $this->resetErrorBag([
            'medEditForm_name',
            'medEditForm_dosage',
            'medEditForm_frequency',
            'medEditForm_start_date',
            'medEditForm_end_date',
        ]);
    }

    public function updateMedication(): void
    {
        $patient = $this->patient;
        if ($patient === null || $this->editingMedicationId === null) {
            return;
        }

        $this->authorize('update', $patient);

        $this->validate([
            'medEditForm_name' => ['required', 'string', 'max:255'],
            'medEditForm_dosage' => ['nullable', 'string', 'max:255'],
            'medEditForm_frequency' => ['nullable', 'string', 'max:255'],
            'medEditForm_start_date' => ['nullable', 'date'],
            'medEditForm_end_date' => [
                'nullable',
                'date',
                Rule::when(
                    filled($this->medEditForm_start_date),
                    'after_or_equal:medEditForm_start_date',
                ),
            ],
        ], [
            'medEditForm_end_date.after_or_equal' => 'End date must be on or after the start date.',
        ]);

        $medication = app(IMedicationService::class)->findById($this->editingMedicationId);
        if ($medication === null || ! $this->medicationBelongsToPatient($medication, $patient)) {
            return;
        }

        $data = new UpdateMedicationData(
            medicationName: trim($this->medEditForm_name),
            dosage: $this->emptyToNullString($this->medEditForm_dosage),
            frequency: $this->emptyToNullString($this->medEditForm_frequency),
            startDate: $this->emptyToNullString($this->medEditForm_start_date),
            endDate: $this->emptyToNullString($this->medEditForm_end_date),
        );

        try {
            app(UpdateMedicationAction::class)->execute($medication, $data);
        } catch (MedicationEndDateBeforeStartDateException $exception) {
            $this->addError('medEditForm_end_date', $exception->getMessage());

            return;
        }

        $this->editingMedicationId = null;
        $this->refreshMedications();
        $this->notifySuccess('Medication updated.');
    }

    public function confirmDeleteMedication(int $id): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            return;
        }

        $this->authorize('update', $patient);

        $medication = app(IMedicationService::class)->findById($id);
        if ($medication === null || ! $this->medicationBelongsToPatient($medication, $patient)) {
            return;
        }

        $this->deletingMedicationId = $id;
        $this->showAddMedication = false;
        $this->editingMedicationId = null;
    }

    public function cancelDeleteMedication(): void
    {
        $this->deletingMedicationId = null;
    }

    public function deleteMedication(): void
    {
        $patient = $this->patient;
        if ($patient === null || $this->deletingMedicationId === null) {
            return;
        }

        $this->authorize('update', $patient);

        $medication = app(IMedicationService::class)->findById($this->deletingMedicationId);
        if ($medication === null || ! $this->medicationBelongsToPatient($medication, $patient)) {
            $this->deletingMedicationId = null;

            return;
        }

        app(DeleteMedicationAction::class)->execute($medication);

        $this->deletingMedicationId = null;
        $this->refreshMedications();
        $this->notifySuccess('Medication deleted.');
    }

    private function medicationBelongsToPatient(MedicationHistory $medication, Patient $patient): bool
    {
        return (int) $medication->user_id === (int) $patient->user_id;
    }

    private function persistProfileSection(Patient $patient, array $attributes): void
    {
        $updated = app(UpdatePatientProfileDetailsAction::class)->executeAttributes(
            $patient,
            PatientProfileSectionAttributes::onlyAllowed($attributes),
        );
        $this->refreshPatientDisplayState($updated);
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

    private function portalIdentityValidationRules(User $user, bool $phoneRequired = true): array
    {
        $allRules = array_merge(
            UpdatePhysioPatientProfileRequest::userIdentityRules($phoneRequired),
            UpdatePhysioPatientProfileRequest::portalPatientIdentityRules(),
        );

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

            if ($field !== null && $this->canTherapistEditIdentityField($field)) {
                $rules[$key] = $rule;
            }
        }

        if ($this->canTherapistEditIdentityField('email')) {
            $rules['profileForm.email'] = [
                'nullable',
                'email:rfc',
                'max:255',
                UserCredentialGuard::uniqueEmailRule((int) $user->id),
            ];
        }

        return $rules;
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
