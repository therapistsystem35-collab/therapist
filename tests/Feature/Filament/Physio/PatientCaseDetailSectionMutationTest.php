<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Livewire\CaseSessionPanel;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use Livewire\Livewire;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function caseDetailMutationTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

function caseDetailMutationFixture(User $user, bool $closed = false): array
{
    $patient = makePatient((int) $user->id);
    $caseFactory = Injury::factory()->forPatient($patient);
    $case = ($closed ? $caseFactory->closed() : $caseFactory)->create([
        'injury_date' => now()->subMonths(2)->format('Y-m-d'),
        'title' => 'Rotator Cuff Tear',
        'diagnose' => 'Supraspinatus Tendinitis',
        'notes' => 'Initial notes',
    ]);

    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $user->id,
        'session_date' => now()->subWeek()->format('Y-m-d'),
        'duration_minutes' => 45,
        'pain_level_before' => 7,
        'pain_level_after' => 4,
    ]);

    return compact('patient', 'case', 'session');
}

it('updates case notes preserving other case properties', function (): void {
    $user = caseDetailMutationTherapist();
    ['patient' => $patient, 'case' => $case] = caseDetailMutationFixture($user);

    $this->actingAs($user);

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])
        ->test(PatientCaseDetail::class)
        ->assertSuccessful()
        ->set('caseFieldEdit_notes', 'Patient shows significant mobility improvements.')
        ->call('saveCaseNotes')
        ->assertDispatched('close-edit-case-notes-modal')
        ->assertNotified('Notes updated.');

    $case->refresh();
    expect($case->notes)->toBe('Patient shows significant mobility improvements.')
        ->and($case->title)->toBe('Rotator Cuff Tear')
        ->and($case->diagnose)->toBe('Supraspinatus Tendinitis')
        ->and($case->status)->toBe('active');
});

it('updates case discharge summary preserving other case properties', function (): void {
    $user = caseDetailMutationTherapist();
    ['patient' => $patient, 'case' => $case] = caseDetailMutationFixture($user);

    $this->actingAs($user);

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])
        ->test(PatientCaseDetail::class)
        ->assertSuccessful()
        ->set('caseFieldEdit_discharge_summary', 'Full range of motion restored. Discharged with home exercises.')
        ->call('saveCaseDischargeSummary')
        ->assertDispatched('close-edit-case-discharge-modal')
        ->assertNotified('Discharge summary updated.');

    $case->refresh();
    expect($case->discharge_summary)->toBe('Full range of motion restored. Discharged with home exercises.')
        ->and($case->title)->toBe('Rotator Cuff Tear')
        ->and($case->diagnose)->toBe('Supraspinatus Tendinitis');
});

it('closes and reopens a case with policy authorization and updates status', function (): void {
    $user = caseDetailMutationTherapist();
    ['patient' => $patient, 'case' => $case] = caseDetailMutationFixture($user);

    $this->actingAs($user);

    $closeDate = now()->format('Y-m-d');

    // Close case
    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])
        ->test(PatientCaseDetail::class)
        ->assertSuccessful()
        ->set('closeCaseForm_end_date', $closeDate)
        ->call('closeCase')
        ->assertDispatched('close-close-case-modal')
        ->assertNotified('Case closed.');

    $case->refresh();
    expect($case->status)->toBe('closed')
        ->and($case->end_date?->format('Y-m-d'))->toBe($closeDate);

    // Reopen case
    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])
        ->test(PatientCaseDetail::class)
        ->assertSuccessful()
        ->call('reopenCase')
        ->assertNotified('Case reopened.');

    $case->refresh();
    expect($case->status)->toBe('active')
        ->and($case->end_date)->toBeNull();
});

it('executes open case -> edit session -> delete session smoke flow', function (): void {
    $user = caseDetailMutationTherapist();
    ['patient' => $patient, 'case' => $case, 'session' => $session] = caseDetailMutationFixture($user);

    $this->actingAs($user);

    // Mount session panel for the session
    $panel = Livewire::test(CaseSessionPanel::class, [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
        'sessionId' => (int) $session->id,
    ])->assertSuccessful();

    // Edit session
    $panel->set('sessionEdit_date', now()->subDays(2)->format('Y-m-d'))
        ->set('sessionEdit_duration', 60)
        ->set('sessionEdit_pain_before', 5)
        ->set('sessionEdit_pain_after', 2)
        ->set('sessionEdit_progression', 'improved')
        ->set('sessionEdit_notes', 'Good progress on shoulder abduction')
        ->call('saveSession')
        ->assertDispatched('session-updated')
        ->assertDispatched('close-edit-session-modal')
        ->assertNotified('Session updated successfully.');

    $session->refresh();
    expect($session->duration_minutes)->toBe(60)
        ->and($session->pain_level_before)->toBe(5)
        ->and($session->pain_level_after)->toBe(2)
        ->and($session->progression_evaluation)->toBe('improved');

    // Delete session smoke
    $panel->set('deleteSessionConfirmText', 'DELETE')
        ->call('deleteSession')
        ->assertDispatched('session-deleted', sessionId: $session->id)
        ->assertNotified('Session deleted successfully.');

    expect(WorkoutSession::query()->find($session->id))->toBeNull();
});
