<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Domains\Patients\Actions\Patient\SavePatientPortalIdentityWithHandoffAction;
use App\Domains\Patients\DTO\Patient\SavePatientPortalIdentityWithHandoffData;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Enums\PortalIdentitySaveMode;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PatientRepository;
use App\Domains\Patients\Requests\UpdatePhysioPatientProfileRules;
use App\Domains\Patients\Support\NationalityHelper;
use App\Domains\Patients\Support\PatientProfileSectionAttributes;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Support\PhoneE164Normalizer;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Overview tab: identity / contact / insurance saves + guardian handoff modal.
 *
 * Requires {@see PersistsSubjectiveProfileSection} on the host component.
 */
trait ManagesSubjectiveOverview
{
    use SupportsSubjectivePortalIdentity;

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

    public ?string $profileForm_emergency_contact_name = null;

    public ?string $profileForm_emergency_contact_relation = null;

    public ?string $profileForm_insurance_provider = null;

    public ?string $profileForm_insurance_holder_name = null;

    public ?string $profileForm_insurance_phone = null;

    public ?string $form_blood_type = null;

    /**
     * Bound to the Patient Info edit-mode email input (display only).
     */
    public string $profileForm_email = '';

    private function fillOverviewFormFromPatient(Patient $patient): void
    {
        $this->forgetPortalIdentityAccess();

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
        $this->form_blood_type = $user?->blood_type;
        $this->profileForm_emergency_contact_name = $patient->emergency_contact_name;
        $this->profileForm_emergency_contact_relation = $patient->emergency_contact_relation;
        $this->profileForm_insurance_provider = $patient->insurance_provider;
        $this->profileForm_insurance_holder_name = $patient->insurance_holder_name;
        $this->profileForm_insurance_phone = $this->normalizedPhoneForDisplay($patient->insurance_phone);
        $this->profileForm_email = $user?->email ?? '';
    }

    private function syncOverviewArrayProfileFormFromProperties(Patient $patient): void
    {
        $nationality = NationalityHelper::normalizeForStorage($this->profileForm_nationality ?? '') ?? '';

        $this->profileForm = array_merge($this->profileForm, [
            'first_name' => $this->profileForm_first_name,
            'middle_name' => $this->profileForm_middle_name ?? '',
            'last_name' => $this->profileForm_last_name,
            'file_no' => $patient->file_no,
            'date_of_birth' => $this->profileForm_date_of_birth ?? '',
            'gender' => strtolower((string) ($this->profileForm_gender ?? '')),
            'phone' => $this->profileForm_phone ?? '',
            'family_tel' => $this->profileForm_family_tel,
            'nationality' => $nationality,
            'nationality_other' => '',
            'address' => $this->profileForm_address ?? '',
            'email' => $this->profileForm_email,
            'emergency_contact_name' => $this->profileForm_emergency_contact_name,
            'emergency_contact_relation' => $this->profileForm_emergency_contact_relation,
            'insurance_provider' => $this->profileForm_insurance_provider,
            'insurance_holder_name' => $this->profileForm_insurance_holder_name,
            'insurance_phone' => $this->profileForm_insurance_phone,
        ]);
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

        $sent = app(PatientPortalService::class)->resendReportsAccessRequest(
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

        // Bust memoized patient + badge/resend computeds so the next render shows Pending.
        unset($this->patient, $this->reportsAccessStatusLabel, $this->canResendReportsAccess);
    }

    public function getGuardianLinksProperty(): \Illuminate\Support\Collection
    {
        $patient = $this->patient;

        if ($patient === null) {
            return collect();
        }

        return app(PatientRepository::class)
            ->listActiveGuardianLinksForPatient((int) $patient->id);
    }

    public function openPatientInfoSection(): void
    {
        if (property_exists($this, 'editingPatientInfo')) {
            $this->editingPatientInfo = true;
        }

        $this->js('(() => { const root = document.querySelector(".pp-page"); const data = root && window.Alpine ? Alpine.$data(root) : null; if (data?.goToTab) { data.goToTab("overview", "section-patient-info"); } else { document.getElementById("section-patient-info")?.scrollIntoView({behavior:"smooth", block:"start"}); } })()');
    }

    public function editPatientInfo(): void
    {
        if (property_exists($this, 'editingPatientInfo')) {
            $this->editingPatientInfo = true;
        }
    }

    public function getGuardianHandoffConfirmMessageProperty(): string
    {
        return 'Saving a patient phone number transfers portal sign-in from the guardian to the patient.';
    }

    public function getGuardianHandoffGuardianNameProperty(): string
    {
        $name = $this->resolveGuardianHandoffLink()?->guardianUser?->fullName() ?? '';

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

        $name = trim($user?->fullName() ?? '');

        return $name !== '' ? $name : 'This patient';
    }

    private function resolveGuardianHandoffLink(): ?GuardianPatient
    {
        $patient = $this->patient;

        if ($patient === null) {
            return null;
        }

        return app(PatientRepository::class)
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

        $this->syncOverviewArrayProfileFormFromProperties($patient);
        $this->normalizeOverviewPhoneFields();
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

        // Runs even when nothing is editable: a changed locked field rejects the whole save.
        if ($user !== null) {
            $this->assertNoLockedPortalIdentitySubmission($user);
        }

        if ($user !== null && $this->hasEditablePortalIdentityFields) {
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

        $this->syncOverviewArrayProfileFormFromProperties($patient);
        $this->normalizeOverviewPhoneFields();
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

        $this->syncOverviewArrayProfileFormFromProperties($patient);
        $this->normalizeOverviewPhoneFields();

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

    public function saveInsurance(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            abort(404);
        }

        $this->authorize('update', $patient);

        $this->syncOverviewArrayProfileFormFromProperties($patient);
        $this->normalizeOverviewPhoneFields();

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

    private function normalizeOverviewPhoneFields(): void
    {
        foreach (['phone', 'family_tel', 'insurance_phone'] as $key) {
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
            $this->syncOverviewPhonePropertyFromArrayKey($key, null);

            return;
        }

        $formatted = app(PhoneE164Normalizer::class)->format($trimmed) ?? $trimmed;
        $this->profileForm[$key] = $formatted;
        $this->syncOverviewPhonePropertyFromArrayKey($key, $formatted);
    }

    private function syncOverviewPhonePropertyFromArrayKey(string $key, ?string $value): void
    {
        $property = match ($key) {
            'phone' => 'profileForm_phone',
            'family_tel' => 'profileForm_family_tel',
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
}
