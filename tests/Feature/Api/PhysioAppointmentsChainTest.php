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

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function chainBooking(array $overrides = []): array
{
    return [
        'bookingDate' => '2026-12-01',
        'bookingTimeHour' => '9',
        'bookingTimeMinute' => '30',
        'bookingTimePeriod' => 'AM',
        'bookingDuration' => 45,
        'bookingType' => 'followup',
        'bookingLocationType' => 'private',
        'bookingTherapistLocationId' => '',
        'bookingNotes' => 'Morning',
        ...$overrides,
    ];
}

function chainTherapist(): User
{
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    return $therapist;
}

it('rejects a guest and another therapist on the appointment chain', function (): void {
    $owner = chainTherapist();
    $patient = makePatient((int) $owner->id);
    $appointment = AppointmentSchedule::factory()->create([
        'therapist_id' => $owner->id,
        'patient_id' => $patient->id,
        'guest_patient_name' => null,
        'injury_id' => null,
    ]);
    $url = appointmentsChainUrl((int) $patient->id);

    $this->getJson($url)->assertUnauthorized();

    $this->actingAs(chainTherapist());
    $this->getJson($url)->assertForbidden();
    $this->postJson($url, chainBooking())->assertForbidden();
    $this->deleteJson($url.'/'.rawurlencode(EncryptedId::encode((int) $appointment->id)))->assertForbidden();

    expect($appointment->fresh())->not->toBeNull()
        ->and(AppointmentSchedule::query()->where('patient_id', $patient->id)->count())->toBe(1);
});

it('answers the chain in its documented shape', function (): void {
    $owner = chainTherapist();
    $patient = makePatient((int) $owner->id);
    AppointmentSchedule::factory()->create([
        'therapist_id' => $owner->id,
        'patient_id' => $patient->id,
        'guest_patient_name' => null,
        'injury_id' => null,
        'date' => '2026-11-04',
        'location_type' => 'private',
        'therapist_location_id' => null,
    ]);

    $patientId = $this->actingAs($owner)->getJson(appointmentsChainUrl((int) $patient->id))
        ->assertOk()
        ->assertJsonStructure(['data' => [
            'patient_id', 'name', 'file_no', 'initials', 'reminders_enabled', 'today',
            'seed' => ['year', 'month'],
            'counts',
            'appointments' => [[
                'id', 'date', 'date_label', 'time_label', 'status_value', 'status_label', 'type_label', 'type_class',
                'duration', 'location_label', 'is_private', 'injury_title', 'notes', 'is_today', 'is_upcoming', 'is_past',
                'detail' => ['patient_name', 'date_label', 'time_label', 'duration_minutes', 'timezone_name', 'timezone_note', 'type_label', 'type_class', 'location_label', 'is_private', 'status_label', 'status_value', 'is_online', 'phone', 'phone_display', 'notes', 'reminders_enabled', 'can_revert_to_scheduled'],
            ]],
            'locations', 'default_location_id', 'requires_clinic_location', 'durations', 'types',
        ]])
        ->json('data.patient_id');

    expect(EncryptedId::decode((string) $patientId))->toBe((int) $patient->id);
});

it('lists books and deletes a patient appointment', function (): void {
    $owner = chainTherapist();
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
        ->assertJsonPath('data.appointments.0.notes', 'Bring the scan')
        ->assertJsonPath('data.appointments.0.date', '2026-11-04')
        ->assertJsonPath('data.counts.2026-11-04', 1);

    $this->postJson($url, chainBooking(['bookingDate' => null, 'bookingTimePeriod' => 'XX']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['bookingDate', 'bookingTimePeriod']);

    $id = $this->postJson($url, chainBooking())
        ->assertCreated()
        ->json('data.id');

    $created = AppointmentSchedule::query()
        ->where('patient_id', $patient->id)
        ->whereDate('date', '2026-12-01')
        ->first();
    expect($created)->not->toBeNull()
        ->and(EncryptedId::decode((string) $id))->toBe((int) $created->id)
        ->and($created->notes)->toBe('Morning')
        ->and(substr((string) $created->time, 0, 5))->toBe('09:30');

    $this->getJson($url)->assertOk()->assertJsonPath('data.appointments.0.date', '2026-12-01');

    $this->deleteJson($url.'/'.rawurlencode(EncryptedId::encode((int) $created->id)))
        ->assertOk()
        ->assertJsonPath('data.deleted', true);

    expect(AppointmentSchedule::query()->whereKey($created->id)->exists())->toBeFalse();
});

it('refuses to delete another patient\'s appointment through this patient\'s chain', function (): void {
    $owner = chainTherapist();
    $patient = makePatient((int) $owner->id);
    $otherPatient = makePatient((int) $owner->id);
    $appointment = AppointmentSchedule::factory()->create([
        'therapist_id' => $owner->id,
        'patient_id' => $otherPatient->id,
        'guest_patient_name' => null,
        'injury_id' => null,
    ]);

    $this->actingAs($owner)
        ->deleteJson(appointmentsChainUrl((int) $patient->id).'/'.rawurlencode(EncryptedId::encode((int) $appointment->id)))
        ->assertForbidden();

    expect($appointment->fresh())->not->toBeNull();
});
