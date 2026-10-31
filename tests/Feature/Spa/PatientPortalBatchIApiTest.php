<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function portalPatientFixture(string $access = 'approved'): array
{
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    $patientUser = User::factory()->patient()->create(['is_active' => true]);
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
        'reports_access_status' => match ($access) {
            'pending' => PatientReportsAccessStatus::Pending->value,
            'declined' => PatientReportsAccessStatus::Declined->value,
            default => PatientReportsAccessStatus::Approved->value,
        },
        'pending_since' => $access === 'pending' ? now()->subDay() : null,
    ]);

    $case = Injury::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
        'status' => 'active',
        'title' => 'Portal knee case',
    ]);

    return compact('therapist', 'patientUser', 'patient', 'case');
}

it('requires authentication for patient portal endpoints', function (): void {
    $this->getJson('/api/patient/home')->assertUnauthorized();
    $this->getJson('/api/patient/relationships/x')->assertUnauthorized();
    $this->getJson('/api/patient/cases/x')->assertUnauthorized();
});

it('lists portal home relationships and approves pending reports access', function (): void {
    ['patientUser' => $patientUser, 'patient' => $patient] = portalPatientFixture('pending');
    $patientEnc = EncryptedId::encode((int) $patient->id);

    $this->actingAs($patientUser)
        ->getJson('/api/patient/home')
        ->assertOk()
        ->assertJsonPath('data.stats.therapists', 1)
        ->assertJsonCount(1, 'data.pending_access');

    $this->actingAs($patientUser)
        ->postJson("/api/patient/relationships/{$patientEnc}/approve-access")
        ->assertOk()
        ->assertJsonPath('ok', true);

    expect($patient->fresh()->reports_access_status)->toBe(PatientReportsAccessStatus::Approved);

    $home = $this->actingAs($patientUser)
        ->getJson('/api/patient/home')
        ->assertOk()
        ->assertJsonCount(0, 'data.pending_access')
        ->json('data');

    expect($home['relationships'])->toHaveCount(1)
        ->and(EncryptedId::decode($home['relationships'][0]['id']))->toBe((int) $patient->id);
});

it('shows therapist cases only when reports access is approved', function (): void {
    ['patientUser' => $patientUser, 'patient' => $patient, 'case' => $case] = portalPatientFixture('approved');
    $patientEnc = EncryptedId::encode((int) $patient->id);
    $caseEnc = EncryptedId::encode((int) $case->id);

    $this->actingAs($patientUser)
        ->getJson("/api/patient/relationships/{$patientEnc}")
        ->assertOk()
        ->assertJsonFragment(['title' => 'Portal knee case'])
        ->assertJsonPath('data.has_active_case', true);

    $casePayload = $this->actingAs($patientUser)
        ->getJson("/api/patient/cases/{$caseEnc}")
        ->assertOk()
        ->assertJsonPath('data.title', 'Portal knee case')
        ->json('data');

    expect(EncryptedId::decode($casePayload['patient_id']))->toBe((int) $patient->id);
});

it('blocks case detail when reports access is not approved', function (): void {
    ['patientUser' => $patientUser, 'case' => $case] = portalPatientFixture('pending');
    $caseEnc = EncryptedId::encode((int) $case->id);

    $this->actingAs($patientUser)
        ->getJson("/api/patient/cases/{$caseEnc}")
        ->assertForbidden();
});

it('hides foreign portal relationships from other patients', function (): void {
    ['patient' => $patient] = portalPatientFixture('approved');
    $intruder = User::factory()->patient()->create(['is_active' => true]);
    $patientEnc = EncryptedId::encode((int) $patient->id);

    $this->actingAs($intruder)
        ->getJson("/api/patient/relationships/{$patientEnc}")
        ->assertForbidden();
});

it('loads session exercises for an owned approved case', function (): void {
    ['patientUser' => $patientUser, 'case' => $case, 'therapist' => $therapist] = portalPatientFixture('approved');
    $caseEnc = EncryptedId::encode((int) $case->id);

    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapist->id,
        'session_date' => now()->toDateString(),
    ]);
    $sessionEnc = EncryptedId::encode((int) $session->id);

    $payload = $this->actingAs($patientUser)
        ->getJson("/api/patient/cases/{$caseEnc}/sessions/{$sessionEnc}/exercises")
        ->assertOk()
        ->assertJsonPath('data.exercises', [])
        ->json('data');

    expect(EncryptedId::decode($payload['session_id']))->toBe((int) $session->id);
});
