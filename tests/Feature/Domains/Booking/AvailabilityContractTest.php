<?php

declare(strict_types=1);

use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Models\BookingBlock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Support/AvailabilityTestHelpers.php';

beforeEach(function (): void {
    config()->set('booking.enabled', true);
    $this->travelTo(CarbonImmutable::parse('2026-11-02 08:00', 'Asia/Beirut'));
});

/**
 * A busy Wednesday: two ranges, a partial block, an appointment elsewhere, a
 * hold and an appointment here at capacity 2, 15 minute steps and a buffer.
 *
 * @return array{0: \App\Domains\Users\Models\User, 1: \App\Domains\Therapists\Models\TherapistLocation}
 */
function availabilityBusyDay(): array
{
    [$user, , [$here, $there]] = availabilityScenario(['slot_step_min' => 15, 'buffer_min' => 10], [2, 1]);
    availabilityHours($user, $here, 3, '08:00', '12:30');
    availabilityHours($user, $here, 3, '13:30', '19:00');
    BookingBlock::factory()->create([
        'therapist_id' => $user->id, 'therapist_location_id' => null,
        'start_date' => '2026-11-04', 'end_date' => '2026-11-04', 'start_time' => '15:00:00', 'end_time' => '15:45:00',
    ]);
    availabilityAppointment($user, $there, '2026-11-04', '10:00', 45);
    availabilityAppointment($user, null, '2026-11-04', '17:30', 30, ['location_type' => AppointmentLocationType::Private->value]);
    availabilityAppointment($user, $here, '2026-11-04', '08:30', 60);
    availabilityHold($user, $here, '2026-11-04', '09:00', 45);
    availabilityHold($user, $here, '2026-11-04', '14:00', 60);

    return [$user, $here];
}

// ─── 6.13 isSlotAvailable agrees with slotsForDate ─────────────────────────

it('agrees with slotsForDate for every candidate of a busy day', function (string $type): void {
    [$user, $here] = availabilityBusyDay();
    $service = app(IAvailabilityService::class);
    $query = availabilityQuery($user, $here, '2026-11-04', $type);
    $offered = array_map(fn ($s) => $s->startTime, $service->slotsForDate($query));

    expect($offered)->not->toBe([]);

    for ($m = 0; $m < 24 * 60; $m += 5) {
        $time = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
        expect($service->isSlotAvailable($query, $time))->toBe(in_array($time, $offered, true), "disagreement at {$time}");
    }
})->with(['new', 'returning']);

it('accepts a start time with seconds in isSlotAvailable', function (): void {
    [$user, $here] = availabilityBusyDay();
    $query = availabilityQuery($user, $here, '2026-11-04');
    $first = app(IAvailabilityService::class)->slotsForDate($query)[0]->startTime;

    expect(app(IAvailabilityService::class)->isSlotAvailable($query, $first.':00'))->toBeTrue();
});

// ─── nextSlots, availableDates, nextAvailableDate ──────────────────────────

it('returns the next slots after a taken time, up to the limit', function (): void {
    [$user, , [$loc]] = availabilityScenario();
    availabilityHours($user, $loc, 3, '09:00', '17:00');
    availabilityAppointment($user, $loc, '2026-11-04', '11:00');
    $service = app(IAvailabilityService::class);
    $query = availabilityQuery($user, $loc, '2026-11-04');

    expect(array_map(fn ($s) => $s->startTime, $service->nextSlots($query, '10:00')))->toBe(['12:00', '13:00', '14:00'])
        ->and(array_map(fn ($s) => $s->startTime, $service->nextSlots($query, '10:00', 1)))->toBe(['12:00'])
        ->and($service->nextSlots($query, '16:00'))->toBe([]);
});

it('lists dates with at least one slot, clamped to today and the horizon', function (): void {
    [$user, , [$loc]] = availabilityScenario(['horizon_days' => 10]);
    availabilityHours($user, $loc, [3, 5], '09:00', '10:00');
    availabilityAppointment($user, $loc, '2026-11-04', '09:00');
    $service = app(IAvailabilityService::class);

    expect($service->availableDates($user->id, $loc->id, BookingPatientType::New, '2026-10-01', '2026-12-31'))
        ->toBe(['2026-11-06', '2026-11-11'])
        ->and($service->nextAvailableDate($user->id, $loc->id, BookingPatientType::New))->toBe('2026-11-06')
        ->and($service->availableDates($user->id, $loc->id, BookingPatientType::New, '2026-11-07', '2026-11-10'))->toBe([])
        ->and($service->availableDates($user->id, $loc->id, BookingPatientType::New, 'soon', '2026-11-10'))->toBe([]);
});

it('returns null for the next available date when nothing is open', function (): void {
    [$user, , [$loc]] = availabilityScenario();

    expect(app(IAvailabilityService::class)->nextAvailableDate($user->id, $loc->id, BookingPatientType::New))->toBeNull();
});

// ─── 6.15 Fixed number of queries, read only ───────────────────────────────

it('loads a 90 day horizon in the same fixed number of queries as one week, and writes nothing', function (): void {
    [$user, , [$here, $there]] = availabilityScenario(['horizon_days' => 90], [2, 1]);
    availabilityHours($user, $here, [0, 1, 2, 3, 4, 5, 6], '09:00', '13:00');
    for ($day = 1; $day <= 60; $day += 3) {
        $date = CarbonImmutable::parse('2026-11-02')->addDays($day)->toDateString();
        availabilityAppointment($user, $here, $date, '09:00');
        availabilityAppointment($user, $there, $date, '11:00');
        availabilityHold($user, $here, $date, '12:00');
    }
    BookingBlock::factory()->create([
        'therapist_id' => $user->id, 'therapist_location_id' => null,
        'start_date' => '2026-12-20', 'end_date' => '2026-12-27', 'start_time' => null, 'end_time' => null,
    ]);
    $service = app(IAvailabilityService::class);

    $count = function (string $to) use ($service, $user, $here): array {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $dates = $service->availableDates($user->id, $here->id, BookingPatientType::New, '2026-11-02', $to);
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        return [$dates, $log];
    };

    [$weekDates, $weekLog] = $count('2026-11-08');
    [$horizonDates, $horizonLog] = $count('2027-01-31');

    $writes = array_filter(
        array_merge($weekLog, $horizonLog),
        fn (array $q): bool => preg_match('/^\s*(insert|update|delete)\b/i', $q['query']) === 1,
    );

    expect(count($horizonLog))->toBe(count($weekLog))
        ->and(count($horizonLog))->toBeLessThanOrEqual(15)
        ->and($writes)->toBe([])
        ->and(count($weekDates))->toBe(7)
        ->and($horizonDates)->not->toContain('2026-12-24')
        ->and(count($horizonDates))->toBe(91 - 8);
});

// ─── Dev command ───────────────────────────────────────────────────────────

it('prints the slots by part of day with rejection counts', function (): void {
    [$user, $here] = availabilityBusyDay();

    $exit = Artisan::call('booking:slots', [
        'therapistId' => $user->id,
        'locationId' => $here->id,
        'date' => '2026-11-04',
        'type' => 'new',
    ]);
    $output = Artisan::output();

    expect($exit)->toBe(0)
        ->and($output)->toContain('Morning')
        ->toContain('Afternoon')
        ->toContain('Evening')
        ->toContain('Rejected candidates by rule:')
        ->toContain('busy_elsewhere')
        ->toContain('block')
        ->toContain('Beirut time');
});

it('explains a closed day and rejects an unknown patient type', function (): void {
    [$user, , [$loc]] = availabilityScenario();

    Artisan::call('booking:slots', ['therapistId' => $user->id, 'locationId' => $loc->id, 'date' => '2026-11-04']);
    expect(Artisan::output())->toContain('no_working_hours');

    expect(Artisan::call('booking:slots', ['therapistId' => $user->id, 'locationId' => $loc->id, 'date' => '2026-11-04', 'type' => 'vip']))
        ->not->toBe(0);
});

it('refuses to run in production', function (): void {
    [$user, , [$loc]] = availabilityScenario();
    app()->detectEnvironment(fn () => 'production');

    $exit = Artisan::call('booking:slots', ['therapistId' => $user->id, 'locationId' => $loc->id, 'date' => '2026-11-04']);

    expect($exit)->toBe(1)->and(Artisan::output())->toContain('does not run in production');
    app()->detectEnvironment(fn () => 'testing');
});
