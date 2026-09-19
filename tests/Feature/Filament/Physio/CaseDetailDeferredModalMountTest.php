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

it('does not mount case field modals until ensureCaseFieldModalsMounted', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create();

    $this->actingAs($user);

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])
        ->test(PatientCaseDetail::class)
        ->assertSet('caseFieldModalsMounted', false)
        ->call('ensureCaseFieldModalsMounted')
        ->assertSet('caseFieldModalsMounted', true);
});

it('does not mount session exercise or payment modals until first open', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create();
    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $user->id,
    ]);

    $this->actingAs($user);

    Livewire::test(CaseSessionPanel::class, [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
        'sessionId' => (int) $session->id,
    ])
        ->assertSet('exerciseLogModalMounted', false)
        ->assertSet('paymentModalMounted', false)
        ->call('ensureExerciseLogModalMounted')
        ->assertSet('exerciseLogModalMounted', true)
        ->call('ensurePaymentModalMounted')
        ->assertSet('paymentModalMounted', true);
});
