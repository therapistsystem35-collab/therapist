<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Livewire\CaseSessionPanel;
use App\Filament\Physio\Patients\Livewire\PatientCaseFieldModals;
use App\Filament\Physio\Patients\Livewire\SessionAssignedTemplates;
use App\Filament\Physio\Patients\Livewire\SessionExerciseLogModal;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use App\Filament\Physio\Patients\Pages\PatientCaseDocuments;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use Livewire\Livewire;

function closedCasePhysioTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

function closedCaseFixture(): array
{
    $user = closedCasePhysioTherapist();
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->closed()->create([
        'injury_date' => now()->subMonth(),
        'title' => 'Closed ACL Case',
    ]);
    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $user->id,
        'session_date' => now()->subWeek()->format('Y-m-d'),
    ]);

    return compact('user', 'patient', 'case', 'session');
}

describe('Closed case read-only — case detail', function (): void {
    it('shows the closed-case banner and blocks case mutations', function (): void {
        ['user' => $user, 'patient' => $patient, 'case' => $case] = closedCaseFixture();

        $this->actingAs($user);

        Livewire::withQueryParams([
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
        ])
            ->test(PatientCaseDetail::class)
            ->assertSuccessful()
            ->assertSee('This case is closed. Data is read-only.')
            ->assertSee('Templates')
            ->assertSee('Documents')
            ->assertDontSee('Upload doc')
            ->assertDontSee('Assign template')
            ->call('openSessionModal')
            ->assertSet('showSessionModal', false)
            ->assertNotified();

        Livewire::test(PatientCaseFieldModals::class, [
            'patientId' => (int) $patient->id,
            'caseId' => (int) $case->id,
            'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
        ])
            ->call('saveCaseInfo')
            ->call('saveCaseReferral')
            ->call('saveCaseActivities')
            ->assertNotified();
    });

    it('still shows export on a closed case (Alpine GET form — no Livewire export state)', function (): void {
        ['user' => $user, 'patient' => $patient, 'case' => $case] = closedCaseFixture();

        $this->actingAs($user);

        Livewire::withQueryParams([
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
        ])
            ->test(PatientCaseDetail::class)
            ->assertSuccessful()
            ->assertSee('Export case')
            ->assertSee('Exporting')
            ->assertSee('/physio-dashboard/exports/case-report', false)
            ->assertSee('caseExportSubmitting', false)
            ->assertDontSee('Export case report')
            ->assertDontSee('export-record-modal', false);
    });

    it('still allows reopening a closed case', function (): void {
        ['user' => $user, 'patient' => $patient, 'case' => $case] = closedCaseFixture();

        $this->actingAs($user);

        Livewire::test(PatientCaseFieldModals::class, [
            'patientId' => (int) $patient->id,
            'caseId' => (int) $case->id,
            'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
        ])
            ->call('reopenCase')
            ->assertNotified();

        expect($case->fresh()->status)->toBe('active');
    });
});

describe('Closed case read-only — case documents page', function (): void {
    it('blocks document upload on a closed case', function (): void {
        ['user' => $user, 'patient' => $patient, 'case' => $case] = closedCaseFixture();

        $this->actingAs($user);

        Livewire::withQueryParams([
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
        ])
            ->test(PatientCaseDocuments::class)
            ->assertSuccessful()
            ->call('openDocumentUpload')
            ->assertSet('showDocumentUpload', false)
            ->assertNotified();
    });
});

describe('Closed case read-only — case assessment templates', function (): void {
    it('blocks template assign on a closed case', function (): void {
        ['user' => $user, 'patient' => $patient, 'case' => $case] = closedCaseFixture();

        $this->actingAs($user);

        Livewire::withQueryParams([
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
        ])
            ->test(PatientCaseDetail::class)
            ->assertSuccessful()
            ->call('openAssignTemplateModal')
            ->set('assignPickerTemplateId', 1)
            ->call('assignSelectedTemplate')
            ->assertNotified();
    });

    it('hides assigned template fill and edit actions on a closed case', function (): void {
        ['user' => $user, 'patient' => $patient, 'case' => $case] = closedCaseFixture();

        $template = Template::query()->create([
            'user_id' => $user->id,
            'name' => 'Closed case follow-up',
            'desc' => null,
            'type' => 'custom',
            'applies_to_case' => true,
            'applies_to_session' => false,
            'is_default' => false,
            'is_active' => true,
        ]);

        FormEntry::query()->create([
            'template_id' => $template->id,
            'patient_user_id' => $patient->user_id,
            'injury_id' => $case->id,
            'session_id' => null,
            'therapist_id' => $user->id,
            'assigned_at' => now()->subDay(),
            'filled_at' => now(),
            'is_active' => true,
        ]);

        $this->actingAs($user);

        Livewire::withQueryParams([
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
        ])
            ->test(PatientCaseDetail::class)
            ->assertSuccessful()
            ->assertSee('Closed case follow-up')
            ->assertSee('wire:click="openViewTemplateModal', false)
            ->assertDontSee('wire:click="openFillTemplateModal', false)
            ->assertDontSee('wire:click="confirmRemoveAssignedTemplate', false);
    });
});

describe('Closed case read-only — session panel', function (): void {
    it('blocks session and exercise mutations while loading read-only', function (): void {
        ['user' => $user, 'patient' => $patient, 'case' => $case, 'session' => $session] = closedCaseFixture();

        $this->actingAs($user);

        $params = [
            'patientId' => (int) $patient->id,
            'caseId' => (int) $case->id,
            'sessionId' => (int) $session->id,
        ];

        Livewire::test(CaseSessionPanel::class, $params)
            ->assertSuccessful()
            ->assertDontSee('Add Payment')
            ->call('editSession')
            ->assertNotified()
            ->call('saveSession')
            ->assertNotified();

        Livewire::test(SessionAssignedTemplates::class, $params)
            ->call('openAssignTemplateModal')
            ->set('assignPickerTemplateId', 1)
            ->call('assignSelectedTemplate')
            ->assertNotified()
            ->call('persistFillAnswer', 1, 'blocked');

        Livewire::test(SessionExerciseLogModal::class, $params)
            ->call('saveExercise')
            ->assertNotified();
    });
});

describe('Closed case read-only — cases list', function (): void {
    it('blocks editing a closed case from the patient profile list', function (): void {
        ['user' => $user, 'patient' => $patient, 'case' => $case] = closedCaseFixture();

        $this->actingAs($user);

        Livewire::withQueryParams([
            'patient_id' => EncryptedId::encode((int) $patient->id),
        ])
            ->test(PatientProfile::class)
            ->call('openEditCase', (int) $case->id)
            ->assertSet('editingCaseId', null)
            ->assertNotified();
    });
});
