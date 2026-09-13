<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Requests\UpdatePhysioPatientProfileRules;
use App\Domains\Users\Support\PhoneE164Normalizer;

/**
 * Clinical / Dymographic tab: social & background + clinical note saves.
 *
 * Requires {@see PersistsSubjectiveProfileSection} on the host component.
 */
trait ManagesSubjectiveClinicalIntake
{
    public bool $editingPatientInfo = false;

    public bool $editingReferral = false;

    public bool $editingNote = false;

    public ?string $profileForm_profession = null;

    public ?string $profileForm_educational_level = null;

    public ?string $profileForm_marital_status = null;

    public ?int $profileForm_nb_children = null;

    public ?string $profileForm_mother_name = null;

    public ?string $profileForm_father_name = null;

    public ?string $profileForm_workplace = null;

    public ?string $profileForm_work_phone = null;

    public ?string $profileForm_first_visit_date = null;

    public ?string $profileForm_pmh = null;

    public ?string $profileForm_family_history = null;

    public ?string $profileForm_general_health_status = null;

    public ?string $profileForm_activities_personal = null;

    public ?string $profileForm_activities_work = null;

    public ?string $profileForm_activities_devices = null;

    public ?string $profileForm_reffered_by = null;

    public ?string $profileForm_referred_date = null;

    public ?string $profileForm_diagnosis = null;

    public ?string $profileForm_note = null;

    public ?string $profileForm_clinical_note = null;

    private function fillClinicalFormFromPatient(Patient $patient): void
    {
        $this->profileForm_reffered_by = $patient->reffered_by;
        $this->profileForm_referred_date = $patient->referred_date?->format('Y-m-d');
        $this->profileForm_diagnosis = $patient->diagnosis;
        $this->profileForm_note = $patient->note;
        $this->profileForm_clinical_note = $patient->clinical_note;
        $this->profileForm_pmh = $patient->pmh;
        $this->profileForm_family_history = $patient->family_history;
        $this->profileForm_general_health_status = $patient->general_health_status;
        $this->profileForm_profession = $patient->profession;
        $this->profileForm_educational_level = $patient->educational_level;
        $this->profileForm_marital_status = $patient->marital_status;
        $this->profileForm_nb_children = $patient->nb_children;
        $this->profileForm_mother_name = $patient->mother_name;
        $this->profileForm_father_name = $patient->father_name;
        $this->profileForm_first_visit_date = $patient->first_visit_date?->format('Y-m-d');
        $this->profileForm_workplace = $patient->workplace;
        $this->profileForm_work_phone = $this->normalizedPhoneForDisplay($patient->work_phone);
        $this->profileForm_activities_personal = $patient->activities_personal;
        $this->profileForm_activities_work = $patient->activities_work;
        $this->profileForm_activities_devices = $patient->activities_devices;
    }

    private function syncClinicalArrayProfileFormFromProperties(): void
    {
        $nbChildren = $this->profileForm_nb_children !== null ? (string) $this->profileForm_nb_children : '';

        $this->profileForm = array_merge($this->profileForm, [
            'reffered_by' => $this->profileForm_reffered_by ?? '',
            'referred_date' => $this->profileForm_referred_date ?? '',
            'diagnosis' => $this->profileForm_diagnosis ?? '',
            'note' => $this->profileForm_note ?? '',
            'profession' => $this->profileForm_profession ?? '',
            'educational_level' => $this->profileForm_educational_level ?? '',
            'marital_status' => $this->profileForm_marital_status ?? '',
            'nb_children' => $nbChildren,
            'mother_name' => $this->profileForm_mother_name ?? '',
            'father_name' => $this->profileForm_father_name ?? '',
            'first_visit_date' => $this->profileForm_first_visit_date ?? '',
            'workplace' => $this->profileForm_workplace,
            'work_phone' => $this->profileForm_work_phone,
            'pmh' => $this->profileForm_pmh,
            'family_history' => $this->profileForm_family_history,
            'general_health_status' => $this->profileForm_general_health_status,
            'activities_personal' => $this->profileForm_activities_personal,
            'activities_work' => $this->profileForm_activities_work,
            'activities_devices' => $this->profileForm_activities_devices,
            'clinical_note' => $this->profileForm_clinical_note ?? '',
        ]);
    }

    public function savePatientInfo(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            abort(404);
        }

        $this->authorize('update', $patient);

        // Legacy patientInfoRules still validate identity keys — sync overview props when present.
        if (method_exists($this, 'syncOverviewArrayProfileFormFromProperties')) {
            $this->syncOverviewArrayProfileFormFromProperties($patient);
        }
        if (method_exists($this, 'normalizeOverviewPhoneFields')) {
            $this->normalizeOverviewPhoneFields();
        }
        if (method_exists($this, 'normalizeNationalityPresetForForm')) {
            $this->normalizeNationalityPresetForForm();
        }

        $this->syncClinicalArrayProfileFormFromProperties();
        $this->normalizeNbChildrenForForm();
        $this->normalizeClinicalPhoneFields();

        $phoneRequired = true;
        if (method_exists($this, 'patientHasLinkedGuardian')) {
            $phoneRequired = ! $this->patientHasLinkedGuardian();
        } elseif (method_exists($this, 'getGuardianLinksProperty')) {
            $phoneRequired = $this->guardianLinks->isEmpty();
        }

        $this->validate(
            UpdatePhysioPatientProfileRules::patientInfoRules(
                $patient->id,
                phoneRequired: $phoneRequired,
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

        if (property_exists($this, 'profileForm_email')) {
            $this->profileForm_email = '';
        }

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

        $this->syncClinicalArrayProfileFormFromProperties();
        $this->normalizeNbChildrenForForm();
        $this->normalizeClinicalPhoneFields();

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

        $this->syncClinicalArrayProfileFormFromProperties();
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

        $this->syncClinicalArrayProfileFormFromProperties();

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

    public function saveActivities(): void
    {
        $patient = $this->patient;
        if ($patient === null) {
            abort(404);
        }

        $this->authorize('update', $patient);

        $this->syncClinicalArrayProfileFormFromProperties();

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

        $this->syncClinicalArrayProfileFormFromProperties();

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

    private function normalizeClinicalPhoneFields(): void
    {
        $raw = $this->profileForm['work_phone'] ?? null;
        $trimmed = trim((string) $raw);

        if ($trimmed === '') {
            $this->profileForm['work_phone'] = null;
            $this->profileForm_work_phone = null;

            return;
        }

        $formatted = app(PhoneE164Normalizer::class)->format($trimmed) ?? $trimmed;
        $this->profileForm['work_phone'] = $formatted;
        $this->profileForm_work_phone = $formatted;
    }
}
