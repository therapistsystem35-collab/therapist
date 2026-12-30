<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Events\TherapistCalendarUpdated;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/../Domains/Booking/Support/AcceptTestHelpers.php';

// Online booking is a plan lever; these tests exercise the booking flows, so the plan includes it.
beforeEach(fn () => allowOnlineBookingOnEveryPlan());

function calendarTherapist(): User
{
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    return $therapist;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function calendarBooking(array $overrides = []): array
{
    return [
        'newDate' => '2026-11-04',
        'newTimeHour' => '9',
        'newTimeMinute' => '00',
        'newTimePeriod' => 'AM',
        'newDuration' => 45,
        'newType' => 'followup',
        'newLocationType' => 'private',
        'newPatient' => 'Walk In',
        ...$overrides,
    ];
}

it('rejects a guest and hides another therapist from the calendar', function (): void {
    $owner = calendarTherapist();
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

    $other = calendarTherapist();
    $this->actingAs($other)->getJson('/api/physio/calendar?'.http_build_query($query))
        ->assertOk()
        ->assertJsonPath('data.events', []);

    $this->getJson('/api/physio/calendar?'.http_build_query([...$query, 'patient' => EncryptedId::encode((int) $patient->id)]))
        ->assertForbidden();
});

it('answers the calendar feed in its documented shape', function (): void {
    $owner = calendarTherapist();

    AppointmentSchedule::factory()->create([
        'therapist_id' => $owner->id,
        'patient_id' => null,
        'guest_patient_name' => 'Walk In',
        'injury_id' => null,
        'date' => '2026-11-04',
        'time' => '10:00:00',
        'timezone' => 'Asia/Beirut',
        'duration' => 45,
        'location_type' => 'private',
        'therapist_location_id' => null,
        'status' => 'scheduled',
    ]);

    $this->actingAs($owner)->getJson('/api/physio/calendar?'.http_build_query(['start' => '2026-11-04T00:00:00', 'end' => '2026-11-05T00:00:00']))
        ->assertOk()
        ->assertJsonStructure(['data' => [
            'events' => [['title', 'start', 'end', 'extendedProps' => ['appointment_id', 'detail' => ['id', 'patientName', 'dateLabel', 'timeLabel', 'statusValue', 'canRevertToScheduled', 'patientKey']]]],
            'labels' => ['onlineBooked', 'requestStatus', 'requestOpen'],
            'now',
            'stats' => ['today', 'remaining_week', 'missed_week'],
            'booking_enabled',
            'locations',
            'default_location_id',
            'requires_clinic_location',
            'durations',
            'types',
        ]])
        ->assertJsonMissingPath('data.events.0.extendedProps.detail.patientUrl');
});

it('includes only read-only online booking date and patient type in appointment details', function (): void {
    $owner = calendarTherapist();
    $appointment = AppointmentSchedule::factory()->create([
        'therapist_id' => $owner->id,
        'patient_id' => null,
        'guest_patient_name' => 'Online patient',
        'injury_id' => null,
        'date' => '2026-11-04',
        'time' => '10:00:00',
        'timezone' => 'Asia/Beirut',
        'duration' => 45,
        'type' => 'followup',
        'location_type' => 'clinic',
        'status' => 'scheduled',
        'source' => 'online_booking',
    ]);
    BookingRequest::factory()->create([
        'therapist_id' => $owner->id,
        'appointment_schedule_id' => $appointment->id,
        'patient_type' => 'returning',
        'status' => 'accepted',
        'created_at' => '2026-11-03 08:15:00',
        'manage_token_hash' => hash('sha256', 'do-not-return-this-booking-code'),
    ]);

    $detail = $this->actingAs($owner)
        ->getJson('/api/physio/calendar?'.http_build_query(['start' => '2026-11-04T00:00:00', 'end' => '2026-11-05T00:00:00']))
        ->assertOk()
        ->json('data.events.0.extendedProps.detail');

    expect($detail['isOnlineBooked'])->toBeTrue()
        ->and($detail['onlineBookedAt'])->toContain('Nov 3, 2026')
        ->and($detail['onlinePatientType'])->toBe('returning')
        ->and($detail)->not->toHaveKey('manageTokenHash')
        ->and($detail)->not->toHaveKey('bookingCode')
        ->and(json_encode($detail))->not->toContain('do-not-return-this-booking-code');
});

it('validates the calendar feed range', function (): void {
    $this->actingAs(calendarTherapist())->getJson('/api/physio/calendar?status=closed')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['start', 'end', 'status']);
});

it('lists books moves and deletes a calendar appointment', function (): void {
    Event::fake([TherapistCalendarUpdated::class]);

    $owner = calendarTherapist();
    $patient = makePatient((int) $owner->id);

    $this->actingAs($owner)->postJson('/api/physio/calendar/appointments', calendarBooking(['newDate' => null]))
        ->assertUnprocessable()->assertJsonValidationErrors(['newDate']);

    $this->postJson('/api/physio/calendar/appointments', calendarBooking(['newPatient' => '']))
        ->assertUnprocessable()->assertJsonValidationErrors(['newPatient']);

    $this->postJson('/api/physio/calendar/appointments', calendarBooking())
        ->assertOk()->assertJsonPath('data.saved', true);

    Event::assertDispatched(TherapistCalendarUpdated::class, fn (TherapistCalendarUpdated $e): bool => $e->therapistId === (int) $owner->id);

    $created = AppointmentSchedule::query()->where('therapist_id', $owner->id)->where('guest_patient_name', 'Walk In')->first();
    expect($created)->not->toBeNull()
        ->and(substr((string) $created->time, 0, 5))->toBe('09:00');

    $listed = $this->getJson('/api/physio/calendar?'.http_build_query([
        'start' => '2026-11-04T00:00:00',
        'end' => '2026-11-05T00:00:00',
    ]))
        ->assertOk()
        ->assertJsonPath('data.events.0.title', 'Walk In')
        ->json('data.events.0.extendedProps.appointment_id');

    expect(EncryptedId::decode((string) $listed))->toBe((int) $created->id);

    $id = rawurlencode((string) $listed);
    $this->postJson('/api/physio/calendar/appointments/'.$id.'/move', ['date' => '06/11/2026', 'time' => '11:30'])
        ->assertUnprocessable()->assertJsonValidationErrors(['date']);

    $this->postJson('/api/physio/calendar/appointments/'.$id.'/move', [
        'date' => '2026-11-06',
        'time' => '11:30',
    ])->assertOk()->assertJsonPath('data.saved', true);

    expect($created->fresh()->date->toDateString())->toBe('2026-11-06');

    $this->deleteJson('/api/physio/calendar/appointments/'.$id)->assertOk()->assertJsonPath('data.deleted', true);
    expect(AppointmentSchedule::query()->whereKey($created->id)->exists())->toBeFalse();

    $found = $this->getJson('/api/physio/calendar/patients?q='.rawurlencode((string) $patient->user->first_name))
        ->assertOk()
        ->assertJsonStructure(['data' => ['results' => [['key', 'kind', 'id', 'name', 'phone']]]])
        ->json('data.results.0.id');

    expect(EncryptedId::decode((string) $found))->toBe((int) $patient->id);

    $this->getJson('/api/physio/calendar/patients?q=a')->assertOk()->assertJsonPath('data.results', []);
});

it('books a picked patient only from the therapist\'s own files', function (): void {
    $owner = calendarTherapist();
    $foreign = makePatient((int) calendarTherapist()->id);

    $this->actingAs($owner)->postJson('/api/physio/calendar/appointments', calendarBooking([
        'newPatient' => '',
        'selectedPatientId' => EncryptedId::encode((int) $foreign->id),
    ]))->assertForbidden();

    expect(AppointmentSchedule::query()->where('patient_id', $foreign->id)->exists())->toBeFalse();
});

it('hides another therapist\'s appointment from move, status and delete', function (): void {
    $owner = calendarTherapist();
    $appointment = AppointmentSchedule::factory()->create([
        'therapist_id' => $owner->id,
        'patient_id' => null,
        'guest_patient_name' => 'Walk In',
        'injury_id' => null,
        'date' => '2026-11-04',
        'location_type' => 'private',
        'therapist_location_id' => null,
    ]);
    $id = rawurlencode(EncryptedId::encode((int) $appointment->id));

    $this->actingAs(calendarTherapist());
    $this->postJson('/api/physio/calendar/appointments/'.$id.'/move', ['date' => '2026-11-06', 'time' => '11:30'])->assertNotFound();
    $this->deleteJson('/api/physio/calendar/appointments/'.$id)->assertNotFound();

    expect($appointment->fresh())->not->toBeNull()
        ->and($appointment->fresh()->date->toDateString())->toBe('2026-11-04');
});

it('asks before booking or moving over the clinic capacity', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [1]);
    /** @var TherapistLocation $location */
    AppointmentSchedule::factory()->create([
        'therapist_id' => $therapist->id,
        'patient_id' => null,
        'guest_patient_name' => 'First',
        'injury_id' => null,
        'date' => '2026-11-04',
        'time' => '10:00:00',
        'timezone' => 'Asia/Beirut',
        'duration' => 45,
        'location_type' => 'clinic',
        'therapist_location_id' => $location->id,
        'status' => 'scheduled',
    ]);
    $over = calendarBooking([
        'newTimeHour' => '10',
        'newLocationType' => 'clinic',
        'newTherapistLocationId' => (string) $location->id,
        'newPatient' => 'Second',
    ]);

    $this->postJson('/api/physio/calendar/appointments', $over)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['confirm_capacity']);
    expect(AppointmentSchedule::query()->where('guest_patient_name', 'Second')->exists())->toBeFalse();

    $this->postJson('/api/physio/calendar/appointments', [...$over, 'confirm_capacity' => true])
        ->assertOk()->assertJsonPath('data.saved', true);

    $second = AppointmentSchedule::query()->where('guest_patient_name', 'Second')->firstOrFail();
    $id = rawurlencode(EncryptedId::encode((int) $second->id));
    $this->postJson('/api/physio/calendar/appointments/'.$id.'/move', ['date' => '2026-11-04', 'time' => '10:15'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['confirm_capacity']);
    $this->postJson('/api/physio/calendar/appointments/'.$id.'/move', ['date' => '2026-11-04', 'time' => '10:15', 'confirm_capacity' => true])
        ->assertOk();

    expect(substr((string) $second->fresh()->time, 0, 5))->toBe('10:15');
});

it('remembers the calendar view and validates it', function (): void {
    $this->actingAs(calendarTherapist());

    $this->postJson('/api/physio/calendar/view', ['view' => 'year'])
        ->assertUnprocessable()->assertJsonValidationErrors(['view']);
    $this->postJson('/api/physio/calendar/view', ['view' => 'week'])
        ->assertOk()->assertJsonPath('data.saved', true);
});

it('lists booking requests in their documented shape and validates a reject', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    acceptPending($therapist, $location);

    $this->getJson('/api/physio/booking-requests')
        ->assertOk()
        ->assertJsonStructure(['data' => [
            'rows' => [['id', 'name', 'typeLabel', 'dateLabel', 'timeLabel', 'strikes', 'canAccept', 'needsChoice', 'accept' => ['lead', 'choices', 'name']]],
            'reasons' => [['value', 'label']],
        ]]);

    $this->postJson('/api/physio/booking-requests/reject', ['reason' => 'nope'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['ids', 'reason']);
});

it('rejects and accepts booking requests, and never another therapist\'s', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $first = acceptPending($therapist, $location);
    $id = EncryptedId::encode((int) $first->id);

    [$other] = acceptSetUp();
    $this->actingAs($other)->postJson('/api/physio/booking-requests/'.rawurlencode($id).'/accept', ['choice' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['request']);
    $this->postJson('/api/physio/booking-requests/reject', ['ids' => [$id], 'reason' => 'time_unavailable'])
        ->assertOk()
        ->assertJsonPath('data.rejected', 0);

    $this->actingAs($therapist)->postJson('/api/physio/booking-requests/reject', ['ids' => [$id], 'reason' => 'time_unavailable'])
        ->assertOk()
        ->assertJsonPath('data.rejected', 1);

    $this->postJson('/api/physio/booking-requests/'.rawurlencode($id).'/accept', ['choice' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['request']);

    $second = acceptPending($therapist, $location, '71 222 333', 'Sara Haddad');
    $this->postJson('/api/physio/booking-requests/'.rawurlencode(EncryptedId::encode((int) $second->id)).'/accept', ['choice' => '', 'full_name' => 'Sara Haddad'])
        ->assertOk()
        ->assertJsonPath('data.result', 'accepted');
});

it('hides booking requests when booking is off', function (): void {
    config(['booking.enabled' => false]);

    $this->actingAs(calendarTherapist())->getJson('/api/physio/booking-requests')->assertNotFound();
});

it('refuses a calendar range that is not made of dates', function (): void {
    $therapist = calendarTherapist();

    $this->actingAs($therapist)->getJson('/api/physio/calendar?'.http_build_query(['start' => 'abc', 'end' => '2026-11-05T00:00:00']))
        ->assertUnprocessable()->assertJsonValidationErrors('start');
    $this->actingAs($therapist)->getJson('/api/physio/calendar?'.http_build_query(['start' => '2026-11-05T00:00:00', 'end' => '2026-11-04T00:00:00']))
        ->assertUnprocessable()->assertJsonValidationErrors('end');
});

it('serves at most two months of appointments for one calendar request', function (): void {
    $therapist = calendarTherapist();
    $patient = makePatient((int) $therapist->id);

    foreach (['2026-01-10', '2026-03-03', '2026-03-05'] as $date) {
        AppointmentSchedule::factory()->create([
            'therapist_id' => $therapist->id,
            'patient_id' => $patient->id,
            'guest_patient_name' => null,
            'injury_id' => null,
            'date' => $date,
            'time' => '10:00:00',
            'timezone' => 'Asia/Beirut',
            'duration' => 45,
            'type' => 'followup',
            'location_type' => 'private',
            'therapist_location_id' => null,
            'status' => 'scheduled',
        ]);
    }

    // 2026-01-01 + 62 days ends on 2026-03-04: the 3 March visit is in, the 5 March one is not.
    $events = $this->actingAs($therapist)
        ->getJson('/api/physio/calendar?'.http_build_query(['start' => '2026-01-01T00:00:00', 'end' => '2030-01-01T00:00:00']))
        ->assertOk()
        ->json('data.events');

    expect(collect($events)->pluck('start')->map(fn (string $start): string => substr($start, 0, 10))->sort()->values()->all())
        ->toBe(['2026-01-10', '2026-03-03']);
});

/**
 * @param  array<string, mixed>  $overrides
 */
function calendarEditable(User $therapist, array $overrides = []): AppointmentSchedule
{
    return AppointmentSchedule::factory()->create([
        'therapist_id' => $therapist->id,
        'patient_id' => null,
        'guest_patient_name' => 'Walk In',
        'injury_id' => null,
        'date' => '2026-11-04',
        'time' => '10:00:00',
        'timezone' => 'Asia/Beirut',
        'duration' => 45,
        'type' => 'followup',
        'location_type' => 'private',
        'therapist_location_id' => null,
        'status' => 'scheduled',
        'notes' => 'Before',
        ...$overrides,
    ]);
}

it('edits every field of an appointment, patient included', function (): void {
    Event::fake([TherapistCalendarUpdated::class]);
    $owner = calendarTherapist();
    $patient = makePatient((int) $owner->id);
    $appointment = calendarEditable($owner);
    $id = rawurlencode(EncryptedId::encode((int) $appointment->id));

    $this->actingAs($owner)->putJson('/api/physio/calendar/appointments/'.$id, calendarBooking(['newPatient' => '']))
        ->assertUnprocessable()->assertJsonValidationErrors(['newPatient']);

    $this->putJson('/api/physio/calendar/appointments/'.$id, calendarBooking([
        'newDate' => '2026-11-06',
        'newTimeHour' => '2',
        'newTimeMinute' => '30',
        'newTimePeriod' => 'PM',
        'newDuration' => 60,
        'newType' => 'reassessment',
        'newNotes' => 'After',
        'newPatient' => '',
        'selectedPatientId' => EncryptedId::encode((int) $patient->id),
    ]))->assertOk()->assertJsonPath('data.saved', true);

    $fresh = $appointment->fresh();
    expect($fresh->date->toDateString())->toBe('2026-11-06')
        ->and(substr((string) $fresh->time, 0, 5))->toBe('14:30')
        ->and((int) $fresh->duration)->toBe(60)
        ->and($fresh->type->value)->toBe('reassessment')
        ->and($fresh->notes)->toBe('After')
        ->and((int) $fresh->patient_id)->toBe((int) $patient->id)
        ->and($fresh->guest_patient_name)->toBeNull();

    // Back to a walk-in name, and an empty note clears it.
    $this->putJson('/api/physio/calendar/appointments/'.$id, calendarBooking(['newPatient' => 'Other Walk In', 'newNotes' => '']))->assertOk();
    $fresh = $appointment->fresh();
    expect($fresh->patient_id)->toBeNull()
        ->and($fresh->guest_patient_name)->toBe('Other Walk In')
        ->and($fresh->notes)->toBeNull();
});

it('edits a completed or missed appointment too', function (string $status): void {
    $owner = calendarTherapist();
    $appointment = calendarEditable($owner, ['date' => '2026-01-04', 'status' => $status]);
    $id = rawurlencode(EncryptedId::encode((int) $appointment->id));

    $this->actingAs($owner)->putJson('/api/physio/calendar/appointments/'.$id, calendarBooking([
        'newDate' => '2026-01-04',
        'newTimeHour' => '10',
        'newNotes' => 'Corrected',
    ]))->assertOk();

    expect($appointment->fresh()->notes)->toBe('Corrected');
})->with(['completed', 'missed']);

it('changes only the notes of a cancelled appointment', function (): void {
    $owner = calendarTherapist();
    $appointment = calendarEditable($owner, ['status' => 'cancelled']);
    $id = rawurlencode(EncryptedId::encode((int) $appointment->id));

    $this->actingAs($owner)->putJson('/api/physio/calendar/appointments/'.$id, calendarBooking([
        'newDate' => '2026-11-09',
        'newTimeHour' => '3',
        'newDuration' => 90,
        'newType' => 'discharge',
        'newPatient' => 'Someone Else',
        'newNotes' => 'Patient travelled',
    ]))->assertOk();

    $fresh = $appointment->fresh();
    expect($fresh->notes)->toBe('Patient travelled')
        ->and($fresh->status->value)->toBe('cancelled')
        ->and($fresh->date->toDateString())->toBe('2026-11-04')
        ->and(substr((string) $fresh->time, 0, 5))->toBe('10:00')
        ->and((int) $fresh->duration)->toBe(45)
        ->and($fresh->type->value)->toBe('followup')
        ->and($fresh->guest_patient_name)->toBe('Walk In');
});

it('hides another therapist\'s appointment and patient files from the edit', function (): void {
    $owner = calendarTherapist();
    $appointment = calendarEditable($owner);
    $id = rawurlencode(EncryptedId::encode((int) $appointment->id));

    $this->actingAs(calendarTherapist())->putJson('/api/physio/calendar/appointments/'.$id, calendarBooking(['newNotes' => 'Stolen']))
        ->assertNotFound();

    $foreign = makePatient((int) calendarTherapist()->id);
    $this->actingAs($owner)->putJson('/api/physio/calendar/appointments/'.$id, calendarBooking([
        'newPatient' => '',
        'selectedPatientId' => EncryptedId::encode((int) $foreign->id),
    ]))->assertForbidden();

    expect($appointment->fresh()->notes)->toBe('Before')
        ->and($appointment->fresh()->patient_id)->toBeNull();
});

it('asks about the clinic capacity on an edit only when the time or place changes', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [1]);
    /** @var TherapistLocation $location */
    $clinic = ['location_type' => 'clinic', 'therapist_location_id' => $location->id];
    calendarEditable($therapist, ['guest_patient_name' => 'First', ...$clinic]);
    $second = calendarEditable($therapist, ['guest_patient_name' => 'Second', 'time' => '12:00:00', ...$clinic]);
    $id = rawurlencode(EncryptedId::encode((int) $second->id));
    $fields = calendarBooking([
        'newPatient' => 'Second',
        'newLocationType' => 'clinic',
        'newTherapistLocationId' => (string) $location->id,
    ]);

    $this->putJson('/api/physio/calendar/appointments/'.$id, [...$fields, 'newTimeHour' => '10'])
        ->assertUnprocessable()->assertJsonValidationErrors(['confirm_capacity']);
    expect(substr((string) $second->fresh()->time, 0, 5))->toBe('12:00');

    $this->putJson('/api/physio/calendar/appointments/'.$id, [...$fields, 'newTimeHour' => '10', 'confirm_capacity' => true])->assertOk();
    expect(substr((string) $second->fresh()->time, 0, 5))->toBe('10:00');

    // Already over capacity at 10:00: a note alone saves without the question.
    $this->putJson('/api/physio/calendar/appointments/'.$id, [...$fields, 'newTimeHour' => '10', 'newNotes' => 'Bring scans'])->assertOk();
    expect($second->fresh()->notes)->toBe('Bring scans');
});
