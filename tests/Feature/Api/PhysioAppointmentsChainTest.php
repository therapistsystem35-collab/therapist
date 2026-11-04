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

/**
 * @param  array<string, mixed>  $overrides
 */
function chainEndpointAppt(int $therapistId, int $patientId, array $overrides = []): AppointmentSchedule
{
    return AppointmentSchedule::factory()->create(array_merge([
        'therapist_id' => $therapistId,
        'patient_id' => $patientId,
        'guest_patient_name' => null,
        'injury_id' => null,
        'date' => '2026-10-01',
        'time' => '10:00:00',
        'timezone' => 'Asia/Beirut',
        'duration' => 45,
        'type' => 'followup',
        'location_type' => 'private',
        'therapist_location_id' => null,
        'status' => 'completed',
    ], $overrides));
}

it('returns the status breakdown, narrowed to the date filter while the list stays whole', function (): void {
    $this->travelTo(Carbon\CarbonImmutable::parse('2026-11-04 12:00:00', 'Asia/Beirut'));
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id, 'timezone' => 'Asia/Beirut']);
    $patient = makePatient((int) $owner->id);
    $id = (int) $patient->id;

    chainEndpointAppt((int) $owner->id, $id, ['date' => '2026-10-30']);
    chainEndpointAppt((int) $owner->id, $id, ['date' => '2026-10-30', 'time' => '16:00:00', 'status' => 'cancelled']);
    chainEndpointAppt((int) $owner->id, $id, ['date' => '2026-10-20', 'status' => 'missed']);
    chainEndpointAppt((int) $owner->id, $id, ['date' => '2026-10-12', 'time' => '22:01:00', 'status' => 'scheduled']);
    chainEndpointAppt((int) $owner->id, $id, ['date' => '2026-11-20', 'status' => 'scheduled']);

    $url = appointmentsChainUrl($id);

    $this->actingAs($owner)->getJson($url)
        ->assertOk()
        ->assertJsonPath('stats', ['total' => 5, 'completed' => 1, 'cancelled' => 1, 'missed' => 1, 'upcoming' => 1])
        ->assertJsonCount(5, 'appointments');

    $this->getJson($url.'?date=2026-10-30')
        ->assertOk()
        ->assertJsonPath('stats', ['total' => 2, 'completed' => 1, 'cancelled' => 1, 'missed' => 0, 'upcoming' => 0])
        ->assertJsonCount(5, 'appointments')
        ->assertJsonPath('counts.2026-10-30', 2);

    $this->getJson($url.'?date=2026-11-04')
        ->assertOk()
        ->assertJsonPath('stats.total', 0);
});

it('rejects a malformed date filter', function (): void {
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $patient = makePatient((int) $owner->id);

    $this->actingAs($owner)->getJson(appointmentsChainUrl((int) $patient->id).'?date=30-10-2026')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['date']);
});

it('flags upcoming rows by the same rule as the count, and no longer sends is_past', function (): void {
    $this->travelTo(Carbon\CarbonImmutable::parse('2026-11-04 12:00:00', 'Asia/Beirut'));
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id, 'timezone' => 'Asia/Beirut']);
    $patient = makePatient((int) $owner->id);
    $id = (int) $patient->id;

    chainEndpointAppt((int) $owner->id, $id, ['date' => '2026-11-25', 'status' => 'cancelled']);
    chainEndpointAppt((int) $owner->id, $id, ['date' => '2026-11-20', 'status' => 'scheduled']);
    chainEndpointAppt((int) $owner->id, $id, ['date' => '2026-11-04', 'time' => '15:00:00', 'status' => 'scheduled']);
    chainEndpointAppt((int) $owner->id, $id, ['date' => '2026-10-12', 'status' => 'scheduled']);

    $rows = $this->actingAs($owner)->getJson(appointmentsChainUrl($id))->assertOk()->json('appointments');

    expect(collect($rows)->map(fn (array $row): array => [$row['date'], $row['is_upcoming'], $row['is_today']])->all())->toBe([
        ['2026-11-25', false, false], // cancelled future: no Upcoming badge
        ['2026-11-20', true, false],
        ['2026-11-04', true, true],   // later today: counts as upcoming, the page shows only Today
        ['2026-10-12', false, false], // past, still scheduled: neither
    ])->and($rows[0])->not->toHaveKey('is_past');
});

it('keeps the date filter on the payload a booking returns', function (): void {
    $this->travelTo(Carbon\CarbonImmutable::parse('2026-11-04 12:00:00', 'Asia/Beirut'));
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id, 'timezone' => 'Asia/Beirut']);
    $patient = makePatient((int) $owner->id);
    chainEndpointAppt((int) $owner->id, (int) $patient->id, ['date' => '2026-10-30']);

    $this->actingAs($owner)->postJson(appointmentsChainUrl((int) $patient->id).'?date=2026-10-30', [
        'bookingDate' => '2026-12-01',
        'bookingTimeHour' => '9',
        'bookingTimeMinute' => '30',
        'bookingTimePeriod' => 'AM',
        'bookingDuration' => 45,
        'bookingType' => 'followup',
        'bookingLocationType' => 'private',
        'bookingTherapistLocationId' => '',
        'bookingNotes' => '',
    ])->assertOk()
        ->assertJsonCount(2, 'appointments')
        ->assertJsonPath('stats.total', 1);
});
