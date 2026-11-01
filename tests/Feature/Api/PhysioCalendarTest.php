<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('rejects a guest and hides another therapist from the calendar', function (): void {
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
        'notes' => 'Calendar visit',
    ]);

    $query = ['start' => '2026-11-04T00:00:00', 'end' => '2026-11-05T00:00:00'];

    $this->getJson('/api/physio/calendar?'.http_build_query($query))->assertUnauthorized();

    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $other->id]);
    $this->actingAs($other)->getJson('/api/physio/calendar?'.http_build_query($query))
        ->assertOk()
        ->assertJsonPath('events', []);
});

it('lists books moves and deletes a calendar appointment', function (): void {
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $patient = makePatient((int) $owner->id);

    $this->actingAs($owner)->postJson('/api/physio/calendar/appointments', [
        'newTimeHour' => '9',
        'newTimeMinute' => '00',
        'newTimePeriod' => 'AM',
        'newDuration' => 45,
        'newType' => 'followup',
        'newLocationType' => 'private',
        'newPatient' => 'Walk In',
    ])->assertUnprocessable()->assertJsonValidationErrors(['newDate']);

    $this->postJson('/api/physio/calendar/appointments', [
        'newDate' => '2026-11-04',
        'newTimeHour' => '9',
        'newTimeMinute' => '00',
        'newTimePeriod' => 'AM',
        'newDuration' => 45,
        'newType' => 'followup',
        'newLocationType' => 'private',
        'newPatient' => 'Walk In',
    ])->assertOk()->assertJsonPath('saved', true);

    $created = AppointmentSchedule::query()->where('therapist_id', $owner->id)->where('guest_patient_name', 'Walk In')->first();
    expect($created)->not->toBeNull();

    $listed = $this->getJson('/api/physio/calendar?'.http_build_query([
        'start' => '2026-11-04T00:00:00',
        'end' => '2026-11-05T00:00:00',
    ]))
        ->assertOk()
        ->assertJsonPath('events.0.title', 'Walk In')
        ->json('events.0.extendedProps.appointment_id');

    expect(EncryptedId::decode((string) $listed))->toBe((int) $created->id);

    $id = rawurlencode((string) $listed);
    $this->postJson('/api/physio/calendar/appointments/'.$id.'/move', [
        'date' => '2026-11-06',
        'time' => '11:30',
    ])->assertOk()->assertJsonPath('saved', true);

    expect($created->fresh()->date->toDateString())->toBe('2026-11-06');

    $this->deleteJson('/api/physio/calendar/appointments/'.$id)->assertOk();
    expect(AppointmentSchedule::query()->whereKey($created->id)->exists())->toBeFalse();

    $found = $this->getJson('/api/physio/calendar/patients?q='.rawurlencode((string) $patient->user->first_name))
        ->assertOk()
        ->json('results.0.id');

    expect(EncryptedId::decode((string) $found))->toBe((int) $patient->id);
});

it('hides booking requests when booking is off', function (): void {
    config(['booking.enabled' => false]);
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);

    $this->actingAs($owner)->getJson('/api/physio/booking-requests')->assertNotFound();
});
