<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('requires authentication for the physio appointments calendar api', function (): void {
    $this->getJson('/api/physio/appointments/calendar?start=2026-10-01&end=2026-10-08')
        ->assertUnauthorized();
});

it('forbids non-therapists from the appointments calendar api', function (): void {
    $admin = User::factory()->admin()->create(['is_active' => true]);

    $this->actingAs($admin)
        ->getJson('/api/physio/appointments/calendar?start=2026-10-01&end=2026-10-08')
        ->assertForbidden();
});

it('returns encrypted calendar events for the acting therapist only', function (): void {
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
        'timezone' => 'Asia/Beirut',
    ]);
    $patient = Patient::factory()->create(['therapist_id' => $therapist->id]);

    $mine = AppointmentSchedule::factory()->scheduled()->create([
        'therapist_id' => $therapist->id,
        'patient_id' => $patient->id,
        'date' => '2026-10-05',
        'time' => '10:00:00',
        'timezone' => 'Asia/Beirut',
        'duration' => 45,
    ]);

    $other = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $other->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);
    AppointmentSchedule::factory()->scheduled()->create([
        'therapist_id' => $other->id,
        'date' => '2026-10-05',
        'time' => '11:00:00',
    ]);

    $response = $this->actingAs($therapist)
        ->getJson('/api/physio/appointments/calendar?start=2026-10-01&end=2026-10-08')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $event = $response->json('data.0');
    expect(EncryptedId::decode($event['id']))->toBe((int) $mine->id)
        ->and(EncryptedId::decode($event['extendedProps']['appointment_id']))->toBe((int) $mine->id)
        ->and($event['extendedProps'])->not->toHaveKey('detail')
        ->and($event['editable'])->toBeFalse();
});
