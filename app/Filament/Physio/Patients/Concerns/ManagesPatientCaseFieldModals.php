<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use App\Domains\Injuries\Actions\UpdateCaseReferralBackgroundAction;
use App\Domains\Injuries\DTO\UpdateCaseReferralBackgroundData;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Requests\UpdateCaseRules;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Injuries\Support\CaseUpdateDataBuilder;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Requests\UpdatePhysioPatientProfileRules;

/**
 * Case detail field modals: edit case, notes, referral, activities,
 * discharge summary, close/reopen.
 *
 * Sole runtime owner: {@see \App\Filament\Physio\Patients\Livewire\PatientCaseFieldModals}.
 * Delete-case stays on {@see \App\Filament\Physio\Patients\Pages\PatientCaseDetail}.
 */
trait ManagesPatientCaseFieldModals
{
    public ?string $caseEdit_diagnose = null;

    public ?string $caseEdit_injury_type = null;

    public ?string $caseEdit_cause = null;

    public ?string $caseEdit_notes = null;

    public ?string $caseEdit_discharge_summary = null;

    public ?string $caseFieldEdit_notes = null;

    public ?string $caseFieldEdit_discharge_summary = null;

    public ?string $caseReferralEdit_reffered_by = null;

    public ?string $caseReferralEdit_referred_date = null;

    public ?string $caseReferralEdit_note = null;

    public ?string $caseReferralEdit_pmh = null;

    public ?string $caseReferralEdit_general_health_status = null;

    public ?string $caseReferralEdit_referral_medication = null;

    public ?string $caseReferralEdit_family_history = null;

    public ?string $caseReferralEdit_diagnosis = null;

    public ?string $caseActivitiesEdit_activities_personal = null;

    public ?string $caseActivitiesEdit_activities_work = null;

    public ?string $caseActivitiesEdit_activities_leisure = null;

    public ?string $caseActivitiesEdit_activities_devices = null;

    public ?string $caseEdit_status = null;

    public ?string $caseEdit_severity = null;

    public ?string $caseEdit_body_area = null;

    public string $closeCaseForm_end_date = '';

    public function initCaseEditFields(?Injury $case = null): void
    {
        $case ??= $this->case;
        if ($case === null) {
            return;
        }

        $this->caseEdit_diagnose = $case->diagnose;
        $this->caseEdit_injury_type = $case->injury_type;
        $this->caseEdit_cause = $case->cause;
        $this->caseEdit_notes = $case->notes;
        $this->caseEdit_discharge_summary = $case->discharge_summary;
        $this->caseEdit_status = in_array($case->status, ['active', 'on_hold'], true) ? $case->status : 'active';
        $this->caseEdit_severity = filled($case->severity)
            ? strtolower(trim((string) $case->severity))
            : null;
        $this->caseEdit_body_area = $case->body_area;
        $this->fillCaseReferralFields($case);
        $this->fillCaseActivitiesFields($case);
    }

    public function editCaseInfo(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            $this->dispatch('close-edit-case-modal');

            return;
        }

        $this->initCaseEditFields();
        $this->resetErrorBag([
            'caseEdit_diagnose',
            'caseEdit_injury_type',
            'caseEdit_cause',
            'caseEdit_notes',
            'caseEdit_discharge_summary',
            'caseEdit_status',
            'caseEdit_severity',
            'caseEdit_body_area',
        ]);
    }

    public function cancelCaseInfo(): void
    {
        $this->initCaseEditFields();
        $this->resetErrorBag([
            'caseEdit_diagnose',
            'caseEdit_injury_type',
            'caseEdit_cause',
            'caseEdit_notes',
            'caseEdit_discharge_summary',
            'caseEdit_status',
            'caseEdit_severity',
            'caseEdit_body_area',
        ]);
    }

    public function saveCaseInfo(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            $this->dispatch('close-edit-case-modal');

            return;
        }

        $case = $this->ensureCase();
        $this->authorize('update', $case);

        $this->validate(UpdateCaseRules::detailEditRules('caseEdit'));

        $data = CaseUpdateDataBuilder::fromInjury($case, [
            'diagnose' => $this->caseEdit_diagnose,
            'injuryType' => $this->caseEdit_injury_type,
            'bodyArea' => $this->caseEdit_body_area,
            'severity' => filled($this->caseEdit_severity) ? $this->caseEdit_severity : null,
            'cause' => $this->caseEdit_cause,
            'notes' => $this->caseEdit_notes,
            'status' => $this->caseEdit_status,
            'dischargeSummary' => $this->caseEdit_discharge_summary,
        ]);

        app(InjuryService::class)->updateCase($case, $data);

        unset($this->case);
        $this->dispatch('close-edit-case-modal');
        $this->dispatch('case-updated');
        $this->notifySuccess('Case info updated.');
    }

    public function openEditCaseNotes(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            $this->dispatch('close-edit-case-notes-modal');

            return;
        }

        $case = $this->ensureCase();
        $this->caseFieldEdit_notes = $case->notes;
        $this->resetErrorBag(['caseFieldEdit_notes']);
    }

    public function resetEditCaseNotes(): void
    {
        $this->caseFieldEdit_notes = null;
        $this->resetErrorBag(['caseFieldEdit_notes']);
    }

    public function saveCaseNotes(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            $this->dispatch('close-edit-case-notes-modal');

            return;
        }

        $case = $this->ensureCase();
        $this->authorize('update', $case);

        $this->validate([
            'caseFieldEdit_notes' => UpdateCaseRules::notesRule(),
        ], [
            'caseFieldEdit_notes.max' => 'Notes cannot exceed 5,000 characters.',
        ]);

        $data = CaseUpdateDataBuilder::fromInjury($case, [
            'notes' => $this->blankToNull($this->caseFieldEdit_notes),
        ]);

        app(InjuryService::class)->updateCase($case, $data);

        $this->resetEditCaseNotes();
        unset($this->case);
        $this->dispatch('close-edit-case-notes-modal');
        $this->dispatch('case-updated');
        $this->notifySuccess('Notes updated.');
    }

    public function openEditCaseReferral(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            $this->dispatch('close-edit-case-referral-modal');

            return;
        }

        $this->fillCaseReferralFields($this->ensureCase());
        $this->resetErrorBag(array_keys(UpdateCaseRules::detailReferralRules()));
    }

    public function resetEditCaseReferral(): void
    {
        $this->caseReferralEdit_reffered_by = null;
        $this->caseReferralEdit_referred_date = null;
        $this->caseReferralEdit_note = null;
        $this->caseReferralEdit_pmh = null;
        $this->caseReferralEdit_family_history = null;
        $this->caseReferralEdit_general_health_status = null;
        $this->caseReferralEdit_referral_medication = null;
        $this->caseReferralEdit_diagnosis = null;
        $this->resetErrorBag(array_keys(UpdateCaseRules::detailReferralRules()));
    }

    public function saveCaseReferral(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            $this->dispatch('close-edit-case-referral-modal');

            return;
        }

        $case = $this->ensureCase();
        $this->authorize('update', $case);

        $this->validate(UpdateCaseRules::detailReferralRules());

        // Activities are edited in their own modal: carry the case's current
        // values through so this save cannot null them.
        app(UpdateCaseReferralBackgroundAction::class)->execute(
            $case,
            new UpdateCaseReferralBackgroundData(
                referredByDr: $this->blankToNull($this->caseReferralEdit_reffered_by),
                dateOfReferral: $this->blankToNull($this->caseReferralEdit_referred_date),
                chiefComplaint: $this->blankToNull($this->caseReferralEdit_note),
                pastMedicalHistory: $this->blankToNull($this->caseReferralEdit_pmh),
                generalHealthStatus: $this->blankToNull($this->caseReferralEdit_general_health_status),
                activitiesPersonal: $case->activities_personal,
                activitiesWork: $case->activities_work,
                activitiesLeisure: $case->activities_leisure,
                activitiesDevices: $case->activities_devices,
                referralDiagnosis: $this->blankToNull($this->caseReferralEdit_diagnosis),
                familyHistory: $this->blankToNull($this->caseReferralEdit_family_history),
                referralMedication: $this->blankToNull($this->caseReferralEdit_referral_medication),
            ),
            auth()->id() !== null ? (int) auth()->id() : null,
        );

        unset($this->case);
        $this->resetErrorBag(array_keys(UpdateCaseRules::detailReferralRules()));
        $this->dispatch('close-edit-case-referral-modal');
        $this->dispatch('case-updated');
        $this->notifySuccess('Referral updated.');
    }

    public function openEditCaseActivities(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            $this->dispatch('close-edit-case-activities-modal');

            return;
        }

        $this->fillCaseActivitiesFields($this->ensureCase());
        $this->resetErrorBag(array_keys(UpdatePhysioPatientProfileRules::caseDetailActivitiesRules()));
    }

    public function resetEditCaseActivities(): void
    {
        $this->caseActivitiesEdit_activities_personal = null;
        $this->caseActivitiesEdit_activities_work = null;
        $this->caseActivitiesEdit_activities_leisure = null;
        $this->caseActivitiesEdit_activities_devices = null;
        $this->resetErrorBag(array_keys(UpdatePhysioPatientProfileRules::caseDetailActivitiesRules()));
    }

    public function saveCaseActivities(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            $this->dispatch('close-edit-case-activities-modal');

            return;
        }

        $case = $this->ensureCase();
        $this->authorize('update', $case);

        $this->validate(
            UpdatePhysioPatientProfileRules::caseDetailActivitiesRules(),
            UpdatePhysioPatientProfileRules::messages(),
        );

        app(UpdateCaseReferralBackgroundAction::class)->execute(
            $case,
            new UpdateCaseReferralBackgroundData(
                referredByDr: $case->referred_by_dr,
                dateOfReferral: $case->date_of_referral?->format('Y-m-d'),
                chiefComplaint: $case->chief_complaint,
                pastMedicalHistory: $case->past_medical_history,
                generalHealthStatus: $case->general_health_status,
                activitiesPersonal: $this->caseActivitiesEdit_activities_personal,
                activitiesWork: $this->caseActivitiesEdit_activities_work,
                activitiesLeisure: $this->caseActivitiesEdit_activities_leisure,
                activitiesDevices: $this->caseActivitiesEdit_activities_devices,
                referralDiagnosis: $case->referral_diagnosis,
                familyHistory: $case->family_history,
                referralMedication: $case->referral_medication,
            ),
            auth()->id() !== null ? (int) auth()->id() : null,
        );

        unset($this->case);
        $this->resetErrorBag(array_keys(UpdatePhysioPatientProfileRules::caseDetailActivitiesRules()));
        $this->dispatch('close-edit-case-activities-modal');
        $this->dispatch('case-updated');
        $this->notifySuccess('Activities updated.');
    }

    public function openEditCaseDischargeSummary(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            $this->dispatch('close-edit-case-discharge-modal');

            return;
        }

        $case = $this->ensureCase();
        $this->caseFieldEdit_discharge_summary = $case->discharge_summary;
        $this->resetErrorBag(['caseFieldEdit_discharge_summary']);
    }

    public function resetEditCaseDischargeSummary(): void
    {
        $this->caseFieldEdit_discharge_summary = null;
        $this->resetErrorBag(['caseFieldEdit_discharge_summary']);
    }

    public function saveCaseDischargeSummary(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            $this->dispatch('close-edit-case-discharge-modal');

            return;
        }

        $case = $this->ensureCase();
        $this->authorize('update', $case);

        $this->validate([
            'caseFieldEdit_discharge_summary' => UpdateCaseRules::dischargeSummaryRule(),
        ], [
            'caseFieldEdit_discharge_summary.max' => 'Discharge summary cannot exceed 5,000 characters.',
        ]);

        $data = CaseUpdateDataBuilder::fromInjury($case, [
            'dischargeSummary' => $this->blankToNull($this->caseFieldEdit_discharge_summary),
        ]);

        app(InjuryService::class)->updateCase($case, $data);

        $this->resetEditCaseDischargeSummary();
        unset($this->case);
        $this->dispatch('close-edit-case-discharge-modal');
        $this->dispatch('case-updated');
        $this->notifySuccess('Discharge summary updated.');
    }

    protected function blankToNull(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    protected function fillCaseReferralFields(Injury $case): void
    {
        $this->caseReferralEdit_reffered_by = $case->referred_by_dr;
        $this->caseReferralEdit_referred_date = $case->date_of_referral?->format('Y-m-d');
        $this->caseReferralEdit_note = $case->chief_complaint;
        $this->caseReferralEdit_pmh = $case->past_medical_history;
        $this->caseReferralEdit_family_history = $case->family_history;
        $this->caseReferralEdit_general_health_status = $case->general_health_status;
        $this->caseReferralEdit_referral_medication = $case->referral_medication;
        $this->caseReferralEdit_diagnosis = $case->referral_diagnosis;
    }

    protected function fillCaseActivitiesFields(Injury $case): void
    {
        $this->caseActivitiesEdit_activities_personal = $case->activities_personal;
        $this->caseActivitiesEdit_activities_work = $case->activities_work;
        $this->caseActivitiesEdit_activities_leisure = $case->activities_leisure;
        $this->caseActivitiesEdit_activities_devices = $case->activities_devices;
    }

    public function openCloseCaseModal(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $this->closeCaseForm_end_date = now()->format('Y-m-d');
        $this->resetErrorBag(['closeCaseForm_end_date']);
    }

    public function resetCloseCaseForm(): void
    {
        $this->closeCaseForm_end_date = '';
        $this->resetErrorBag(['closeCaseForm_end_date']);
    }

    public function closeCase(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $case = $this->ensureCase();
        $this->authorize('close', $case);

        $endDateRules = ['required', 'date'];
        if ($case->injury_date !== null) {
            $endDateRules[] = 'after_or_equal:'.$case->injury_date->format('Y-m-d');
        }

        $this->validate([
            'closeCaseForm_end_date' => $endDateRules,
        ], [
            'closeCaseForm_end_date.required' => 'End date is required when closing a case.',
            'closeCaseForm_end_date.after_or_equal' => 'End date cannot be before the case start date.',
        ]);

        $data = CaseUpdateDataBuilder::fromInjury($case, [
            'status' => 'closed',
            'endDate' => $this->closeCaseForm_end_date,
        ]);

        app(InjuryService::class)->updateCase($case, $data);

        $this->resetCloseCaseForm();
        $this->dispatch('close-close-case-modal');
        $this->dispatch('case-updated');
        $this->notifySuccess('Case closed.');
    }

    public function reopenCase(): void
    {
        $case = $this->ensureCase();
        $this->authorize('reopen', $case);

        $data = CaseUpdateDataBuilder::fromInjury($case, [
            'status' => 'active',
            'endDate' => null,
        ]);

        app(InjuryService::class)->updateCase($case, $data);

        unset($this->case);
        $this->dispatch('case-updated');
        $this->notifySuccess('Case reopened.');
    }

    protected function ensurePatient(): Patient
    {
        $patient = $this->patient;
        if ($patient === null) {
            abort(404);
        }

        return $patient;
    }

    protected function ensureCase(): Injury
    {
        $case = $this->case;
        if ($case === null) {
            abort(404);
        }

        return $case;
    }
}
