<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function physioPatientFixture(): array
{
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);
    $patient = Patient::factory()->create(['therapist_id' => $therapist->id]);

    return compact('therapist', 'patient');
}

it('requires authentication for patient cases endpoints', function (): void {
    $this->getJson('/api/physio/patients/x/cases')->assertUnauthorized();
});

it('lists and creates cases for an owned patient', function (): void {
    ['therapist' => $therapist, 'patient' => $patient] = physioPatientFixture();
    $patientEnc = EncryptedId::encode((int) $patient->id);

    Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->id,
        'title' => 'Existing knee case',
        'status' => 'active',
    ]);

    $this->actingAs($therapist)
        ->getJson("/api/physio/patients/{$patientEnc}")
        ->assertOk()
        ->assertJsonPath('data.name', $patient->fullName());

    $this->actingAs($therapist)
        ->getJson("/api/physio/patients/{$patientEnc}/cases")
        ->assertOk()
        ->assertJsonFragment(['title' => 'Existing knee case']);

    $created = $this->actingAs($therapist)
        ->postJson("/api/physio/patients/{$patientEnc}/cases", [
            'title' => 'New shoulder case',
            'body_area' => 'Shoulder',
            'injury_date' => now()->toDateString(),
            'severity' => 'moderate',
        ])
        ->assertCreated()
        ->json('data');

    expect($created['title'])->toBe('New shoulder case')
        ->and(EncryptedId::decode($created['id']))->toBeGreaterThan(0);

    $caseEnc = $created['id'];

    $this->actingAs($therapist)
        ->getJson("/api/physio/patients/{$patientEnc}/cases/{$caseEnc}")
        ->assertOk()
        ->assertJsonPath('data.title', 'New shoulder case')
        ->assertJsonPath('data.body_area', 'Shoulder');
});

it('hides foreign patient cases from other therapists', function (): void {
    ['therapist' => $owner, 'patient' => $patient] = physioPatientFixture();
    ['therapist' => $intruder] = physioPatientFixture();
    $patientEnc = EncryptedId::encode((int) $patient->id);

    $this->actingAs($intruder)
        ->getJson("/api/physio/patients/{$patientEnc}/cases")
        ->assertNotFound();
});
