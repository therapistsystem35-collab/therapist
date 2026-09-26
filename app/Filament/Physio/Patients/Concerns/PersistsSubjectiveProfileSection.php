<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use App\Domains\Patients\Actions\Patient\UpdatePatientProfileDetailsAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Patients\Support\PatientProfileSectionAttributes;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Users\Support\PhoneNumberRules;

/**
 * Shared patient resolve / persist / display refresh for subjective section islands.
 */
trait PersistsSubjectiveProfileSection
{
    /**
     * Nested mirror of flat profileForm_* props, rebuilt before validation rules
     * that key on profileForm.* (not used for section persistence).
     *
     * @var array<string, mixed>
     */
    public array $profileForm = [];

    private function resolvePatientId(): int
    {
        if ($this->patientId <= 0 && method_exists($this, 'decryptPatientId')) {
            $this->patientId = $this->decryptPatientId();
        }

        return $this->patientId;
    }

    public function getPatientProperty(): ?Patient
    {
        $patientId = $this->resolvePatientId();
        if ($patientId <= 0) {
            return null;
        }

        $patient = app(PatientService::class)->findForTherapist($patientId, $this->therapistUserId());
        if ($patient !== null) {
            $patient->loadMissing('user');
        }

        return $patient;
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

    protected function fillProfileFormFromPatient(Patient $patient): void
    {
        $this->profileForm = [];

        if (method_exists($this, 'fillOverviewFormFromPatient')) {
            $this->fillOverviewFormFromPatient($patient);
        }

        if (method_exists($this, 'fillClinicalFormFromPatient')) {
            $this->fillClinicalFormFromPatient($patient);
        }
    }

    public function cancelPatientInfo(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            return;
        }

        $this->fillProfileFormFromPatient($patient);

        if (property_exists($this, 'editingPatientInfo')) {
            $this->editingPatientInfo = false;
        }

        $this->resetErrorBag();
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

        if ($property === 'profileForm_phone'
            && method_exists($this, 'canTherapistEditIdentityField')
            && ! $this->canTherapistEditIdentityField('phone')
        ) {
            return;
        }

        if (! property_exists($this, $property)) {
            return;
        }

        // Prefer format() so international Lebanon E.164 demotes to padded local
        // (e.g. +9611844622 → 01844622) for country-picker display — same as load path.
        $normalized = app(PhoneE164Normalizer::class)->format($this->{$property}) ?? '';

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

    private function emptyToNullString(?string $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
