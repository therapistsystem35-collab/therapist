<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function appointmentsChainUrl(int $patientId): string
{
    return '/api/physio/patients/'.rawurlencode(EncryptedId::encode($patientId)).'/appointments';
}

it('rejects a guest and another therapist on the appointment chain', function (): void {
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $patient = makePatient((int) $owner->id);

    $this->getJson(appointmentsChainUrl((int) $patient->id))->assertUnauthorized();

    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $other->id]);
    $this->actingAs($other)->getJson(appointmentsChainUrl((int) $patient->id))->assertForbidden();
});

it('lists books and deletes a patient appointment', function (): void {
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $patient = makePatient((int) $owner->id);

    AppointmentSchedule::factory()->create([
        'therapist_id' => $owner->id,
        'patient_id' => $patient->id,
        'guest_patient_name' => null,
        'injury_id' => null,
        'date' => '2026-11-04',
        'time' => '10:00:00',
        'timezone' => 'Asia/Beirut',
        'duration' => 45,
        'type' => 'followup',
        'location_type' => 'private',
        'therapist_location_id' => null,
        'status' => 'scheduled',
        'notes' => 'Bring the scan',
    ]);

    $url = appointmentsChainUrl((int) $patient->id);

    $this->actingAs($owner)->getJson($url)
        ->assertOk()
        ->assertJsonPath('appointments.0.notes', 'Bring the scan')
        ->assertJsonPath('appointments.0.date', '2026-11-04')
        ->assertJsonPath('counts.2026-11-04', 1);

    $this->postJson($url, [
        'bookingTimeHour' => '9',
        'bookingTimeMinute' => '30',
        'bookingTimePeriod' => 'AM',
        'bookingDuration' => 45,
        'bookingType' => 'followup',
        'bookingLocationType' => 'private',
        'bookingNotes' => 'Morning',
    ])->assertUnprocessable()->assertJsonValidationErrors(['bookingDate']);

    $this->postJson($url, [
        'bookingDate' => '2026-12-01',
        'bookingTimeHour' => '9',
        'bookingTimeMinute' => '30',
        'bookingTimePeriod' => 'AM',
        'bookingDuration' => 45,
        'bookingType' => 'followup',
        'bookingLocationType' => 'private',
        'bookingTherapistLocationId' => '',
        'bookingNotes' => 'Morning',
    ])->assertOk()->assertJsonPath('appointments.0.date', '2026-12-01');

    $created = AppointmentSchedule::query()
        ->where('patient_id', $patient->id)
        ->whereDate('date', '2026-12-01')
        ->first();
    expect($created)->not->toBeNull()
        ->and($created->notes)->toBe('Morning');

    $this->deleteJson($url.'/'.rawurlencode(EncryptedId::encode((int) $created->id)))
        ->assertOk()
        ->assertJsonMissing(['date' => '2026-12-01']);

    expect(AppointmentSchedule::query()->whereKey($created->id)->exists())->toBeFalse();
});
