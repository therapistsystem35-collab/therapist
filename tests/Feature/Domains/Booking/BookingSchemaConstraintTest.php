<?php

declare(strict_types=1);

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingLocationSettings;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingStrike;
use App\Domains\Booking\Models\BookingWorkingHours;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
|--------------------------------------------------------------------------
| Postgres CHECK constraints (T1 scope 6.7, spec 16.3 / 16.4 / 16.2b / 16.5)
|--------------------------------------------------------------------------
|
| These are asserted at the database level with a raw insert, deliberately
| bypassing Eloquent: the point is that the constraint holds even when a future
| Action forgets to validate, or when someone runs a hand-written UPDATE. Testing
| them through the model would only prove the model validates.
|
*/

/**
 * Insert straight into a booking table, bypassing casts and model guards.
 *
 * @param  array<string, mixed>  $overrides
 */
function insertBookingRow(string $table, array $overrides): void
{
    DB::table($table)->insert($overrides);
}

function constraintTherapistId(): int
{
    return (int) User::factory()->therapist()->create()->id;
}

function constraintLocationId(): int
{
    return (int) TherapistLocation::factory()->create()->id;
}

// ─── booking_location_settings.capacity between 1 and 10 ────────────────────

it('rejects a location capacity of 0', function (): void {
    insertBookingRow('booking_location_settings', [
        'therapist_id' => constraintTherapistId(),
        'therapist_location_id' => constraintLocationId(),
        'offered' => true,
        'capacity' => 0,
    ]);
})->throws(QueryException::class);

it('rejects a location capacity of 11', function (): void {
    insertBookingRow('booking_location_settings', [
        'therapist_id' => constraintTherapistId(),
        'therapist_location_id' => constraintLocationId(),
        'offered' => true,
        'capacity' => 11,
    ]);
})->throws(QueryException::class);

it('accepts the capacity bounds 1 and 10', function (): void {
    foreach ([BookingLocationSettings::MIN_CAPACITY, BookingLocationSettings::MAX_CAPACITY] as $capacity) {
        $row = BookingLocationSettings::factory()->capacity($capacity)->create();

        expect($row->fresh()->capacity)->toBe($capacity);
    }
});

// ─── booking_working_hours: weekday 0..6, start < end ───────────────────────

it('rejects an end_time before start_time on working hours', function (): void {
    insertBookingRow('booking_working_hours', [
        'therapist_id' => constraintTherapistId(),
        'therapist_location_id' => constraintLocationId(),
        'weekday' => 1,
        'start_time' => '17:00:00',
        'end_time' => '09:00:00',
    ]);
})->throws(QueryException::class);

it('rejects an end_time equal to start_time on working hours', function (): void {
    insertBookingRow('booking_working_hours', [
        'therapist_id' => constraintTherapistId(),
        'therapist_location_id' => constraintLocationId(),
        'weekday' => 1,
        'start_time' => '09:00:00',
        'end_time' => '09:00:00',
    ]);
})->throws(QueryException::class);

it('rejects a weekday of 7', function (): void {
    insertBookingRow('booking_working_hours', [
        'therapist_id' => constraintTherapistId(),
        'therapist_location_id' => constraintLocationId(),
        'weekday' => 7,
        'start_time' => '09:00:00',
        'end_time' => '17:00:00',
    ]);
})->throws(QueryException::class);

it('rejects a negative weekday', function (): void {
    insertBookingRow('booking_working_hours', [
        'therapist_id' => constraintTherapistId(),
        'therapist_location_id' => constraintLocationId(),
        'weekday' => -1,
        'start_time' => '09:00:00',
        'end_time' => '17:00:00',
    ]);
})->throws(QueryException::class);

it('accepts weekdays 0 through 6', function (): void {
    for ($weekday = BookingWorkingHours::WEEKDAY_MIN; $weekday <= BookingWorkingHours::WEEKDAY_MAX; $weekday++) {
        $row = BookingWorkingHours::factory()->onWeekday($weekday)->create();

        expect($row->fresh()->weekday)->toBe($weekday);
    }
});

// ─── booking_blocks: date order, and times both-or-neither ──────────────────

it('rejects a block whose end_date precedes its start_date', function (): void {
    insertBookingRow('booking_blocks', [
        'therapist_id' => constraintTherapistId(),
        'therapist_location_id' => null,
        'start_date' => '2026-10-20',
        'end_date' => '2026-10-19',
    ]);
})->throws(QueryException::class);

it('rejects a block with only start_time set', function (): void {
    insertBookingRow('booking_blocks', [
        'therapist_id' => constraintTherapistId(),
        'therapist_location_id' => null,
        'start_date' => '2026-10-20',
        'end_date' => '2026-10-20',
        'start_time' => '12:00:00',
        'end_time' => null,
    ]);
})->throws(QueryException::class);

it('rejects a block with only end_time set', function (): void {
    insertBookingRow('booking_blocks', [
        'therapist_id' => constraintTherapistId(),
        'therapist_location_id' => null,
        'start_date' => '2026-10-20',
        'end_date' => '2026-10-20',
        'start_time' => null,
        'end_time' => '14:00:00',
    ]);
})->throws(QueryException::class);

it('rejects a partial day block whose times are inverted', function (): void {
    insertBookingRow('booking_blocks', [
        'therapist_id' => constraintTherapistId(),
        'therapist_location_id' => null,
        'start_date' => '2026-10-20',
        'end_date' => '2026-10-20',
        'start_time' => '14:00:00',
        'end_time' => '12:00:00',
    ]);
})->throws(QueryException::class);

it('accepts a full day block with both times null and a same-day range', function (): void {
    $block = BookingBlock::factory()->create();

    expect($block->fresh()->isFullDay())->toBeTrue();
});

it('accepts a partial day block with both times set', function (): void {
    $block = BookingBlock::factory()->partialDay('12:00:00', '14:00:00')->create();

    expect($block->fresh()->isFullDay())->toBeFalse();
});

// ─── booking_requests: status / source / patient_type / duration ────────────

it('rejects an unknown booking request status', function (): void {
    $request = BookingRequest::factory()->create();

    DB::table('booking_requests')
        ->where('id', $request->id)
        ->update(['status' => 'unconfirmed']);
})->throws(QueryException::class);

it('accepts every documented status', function (): void {
    foreach (BookingRequestStatus::values() as $status) {
        $request = BookingRequest::factory()->create();

        DB::table('booking_requests')->where('id', $request->id)->update(['status' => $status]);

        expect(DB::table('booking_requests')->where('id', $request->id)->value('status'))->toBe($status);
    }
});

it('stores a proposed time beside the originally requested one', function (): void {
    $request = BookingRequest::factory()->create(['date' => '2030-01-07', 'start_time' => '10:00']);

    $request->update(['status' => 'time_proposed', 'proposed_date' => '2030-01-08', 'proposed_start_time' => '11:30', 'proposed_at' => now()]);
    $request->refresh();

    expect($request->proposed_date->toDateString())->toBe('2030-01-08')
        ->and(substr((string) $request->proposed_start_time, 0, 5))->toBe('11:30')
        ->and($request->date->toDateString())->toBe('2030-01-07')
        ->and($request->isFinal())->toBeFalse();
});

it('rejects an unknown request source', function (): void {
    $request = BookingRequest::factory()->create();

    DB::table('booking_requests')->where('id', $request->id)->update(['source' => 'walk_in']);
})->throws(QueryException::class);

it('rejects an unknown patient type', function (): void {
    $request = BookingRequest::factory()->create();

    DB::table('booking_requests')->where('id', $request->id)->update(['patient_type' => 'guest']);
})->throws(QueryException::class);

it('rejects a non positive duration', function (): void {
    $request = BookingRequest::factory()->create();

    DB::table('booking_requests')->where('id', $request->id)->update(['duration_min' => 0]);
})->throws(QueryException::class);

// ─── Uniqueness that the feature depends on ────────────────────────────────

it('refuses two requests sharing one idempotency key', function (): void {
    $first = BookingRequest::factory()->create();

    BookingRequest::factory()->create(['idempotency_key' => $first->idempotency_key]);
})->throws(QueryException::class);

it('refuses two requests claiming the same appointment', function (): void {
    $appointment = AppointmentSchedule::factory()->onlineBooking()->create();

    BookingRequest::factory()->accepted($appointment->id)->create();
    BookingRequest::factory()->accepted($appointment->id)->create();
})->throws(QueryException::class);

it('refuses two strikes for the same appointment', function (): void {
    $appointment = AppointmentSchedule::factory()->onlineBooking()->create();

    BookingStrike::factory()->create(['appointment_schedule_id' => $appointment->id]);
    BookingStrike::factory()->create(['appointment_schedule_id' => $appointment->id]);
})->throws(QueryException::class);
