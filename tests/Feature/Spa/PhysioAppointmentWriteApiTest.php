<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function physioWithProfile(): array
{
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    $profile = TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
        'timezone' => 'Asia/Beirut',
    ]);
    $location = TherapistLocation::query()->create([
        'therapist_profile_id' => $profile->id,
        'name' => 'Main clinic',
        'is_default' => true,
    ]);
    $patient = Patient::factory()->create(['therapist_id' => $therapist->id]);

    return compact('therapist', 'profile', 'location', 'patient');
}

it('creates an appointment for an owned patient', function (): void {
    ['therapist' => $therapist, 'patient' => $patient] = physioWithProfile();

    $response = $this->actingAs($therapist)
        ->postJson('/api/physio/appointments', [
            'date' => '2026-11-10',
            'time' => '10:30',
            'duration' => 45,
            'type' => AppointmentType::FollowUp->value,
            'location_type' => AppointmentLocationType::Private->value,
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'notes' => 'First follow-up',
        ])
        ->assertCreated();

    $id = EncryptedId::decode($response->json('data.id'));
    $row = AppointmentSchedule::query()->findOrFail($id);

    expect($row->patient_id)->toBe($patient->id)
        ->and($row->date->format('Y-m-d'))->toBe('2026-11-10')
        ->and(substr((string) $row->time, 0, 5))->toBe('10:30')
        ->and((int) $row->duration)->toBe(45);
});

it('reschedules via schedule endpoint and updates status', function (): void {
    ['therapist' => $therapist, 'patient' => $patient] = physioWithProfile();

    $appointment = AppointmentSchedule::factory()->scheduled()->create([
        'therapist_id' => $therapist->id,
        'patient_id' => $patient->id,
        'date' => '2026-11-12',
        'time' => '09:00:00',
        'duration' => 45,
        'location_type' => AppointmentLocationType::Private->value,
        'therapist_location_id' => null,
        'type' => AppointmentType::FollowUp->value,
    ]);

    $enc = EncryptedId::encode((int) $appointment->id);

    $this->actingAs($therapist)
        ->patchJson("/api/physio/appointments/{$enc}/schedule", [
            'date' => '2026-11-13',
            'time' => '11:15',
            'duration' => 60,
        ])
        ->assertOk()
        ->assertJsonPath('data.date', '2026-11-13')
        ->assertJsonPath('data.time', '11:15')
        ->assertJsonPath('data.duration_minutes', 60);

    $this->actingAs($therapist)
        ->postJson("/api/physio/appointments/{$enc}/complete")
        ->assertOk()
        ->assertJsonPath('data.status', AppointmentStatus::Completed->value);

    $this->actingAs($therapist)
        ->deleteJson("/api/physio/appointments/{$enc}")
        ->assertOk()
        ->assertJsonPath('ok', true);

    expect(AppointmentSchedule::query()->find($appointment->id))->toBeNull();
});

it('lists appointments for an owned patient only', function (): void {
    ['therapist' => $therapist, 'patient' => $patient] = physioWithProfile();
    $otherPatient = Patient::factory()->create(['therapist_id' => $therapist->id]);

    AppointmentSchedule::factory()->scheduled()->create([
        'therapist_id' => $therapist->id,
        'patient_id' => $patient->id,
        'date' => '2026-11-01',
        'time' => '09:00:00',
    ]);
    AppointmentSchedule::factory()->scheduled()->create([
        'therapist_id' => $therapist->id,
        'patient_id' => $otherPatient->id,
        'date' => '2026-11-02',
        'time' => '09:00:00',
    ]);

    $this->actingAs($therapist)
        ->getJson('/api/physio/patients/'.EncryptedId::encode((int) $patient->id).'/appointments')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('forbids foreign therapists from mutating appointments', function (): void {
    ['therapist' => $owner, 'patient' => $patient] = physioWithProfile();
    ['therapist' => $intruder] = physioWithProfile();

    $appointment = AppointmentSchedule::factory()->scheduled()->create([
        'therapist_id' => $owner->id,
        'patient_id' => $patient->id,
        'date' => '2026-11-20',
        'time' => '08:00:00',
    ]);

    $enc = EncryptedId::encode((int) $appointment->id);

    $this->actingAs($intruder)
        ->postJson("/api/physio/appointments/{$enc}/cancel")
        ->assertNotFound();
});
