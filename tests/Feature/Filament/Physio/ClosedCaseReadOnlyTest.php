<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use App\Filament\Physio\Patients\Pages\PatientSessionDetail;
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
            ->call('saveCaseInfo')
            ->assertNotified()
            ->call('openSessionModal')
            ->assertSet('showSessionModal', false)
            ->assertNotified()
            ->call('openDocumentUpload')
            ->assertSet('showDocumentUpload', false)
            ->assertNotified();
    });

    it('still allows export form reset on a closed case', function (): void {
        ['user' => $user, 'patient' => $patient, 'case' => $case] = closedCaseFixture();

        $this->actingAs($user);

        Livewire::withQueryParams([
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
        ])
            ->test(PatientCaseDetail::class)
            ->call('resetExportForm')
            ->assertSet('exportSections.cases', true);
    });

    it('applies export scope flags in a single Livewire call', function (): void {
        ['user' => $user, 'patient' => $patient, 'case' => $case] = closedCaseFixture();

        $this->actingAs($user);

        Livewire::withQueryParams([
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
        ])
            ->test(PatientCaseDetail::class)
            ->call('applyExportScope', 'case')
            ->assertSet('exportSections.medications', false)
            ->assertSet('exportSections.medical_history', false)
            ->assertSet('exportSections.cases', true)
            ->call('applyExportScope', 'full')
            ->assertSet('exportSections.medications', true)
            ->assertSet('exportSections.rehabilitation', true);
    });

    it('still allows reopening a closed case', function (): void {
        ['user' => $user, 'patient' => $patient, 'case' => $case] = closedCaseFixture();

        $this->actingAs($user);

        Livewire::withQueryParams([
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
        ])
            ->test(PatientCaseDetail::class)
            ->call('reopenCase')
            ->assertNotified();

        expect($case->fresh()->status)->toBe('active');
    });
});

describe('Closed case read-only — session detail', function (): void {
    it('blocks session and exercise mutations while loading read-only', function (): void {
        ['user' => $user, 'patient' => $patient, 'case' => $case, 'session' => $session] = closedCaseFixture();

        $this->actingAs($user);

        Livewire::withQueryParams([
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
            'session_id' => EncryptedId::encode((int) $session->id),
        ])
            ->test(PatientSessionDetail::class)
            ->assertSuccessful()
            ->assertSee('This case is closed. Data is read-only.')
            ->call('editSession')
            ->assertSet('editingSession', false)
            ->assertNotified()
            ->call('saveSession')
            ->assertNotified()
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
