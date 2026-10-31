<?php

declare(strict_types=1);

use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentSource;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingLocationSettings;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Support\AvailabilityDiagnostics;
use App\Domains\Therapists\Models\TherapistLocation;
use Carbon\CarbonImmutable;

require_once __DIR__.'/Support/AvailabilityTestHelpers.php';

/*
| Reference clock: Monday 2026-11-02 08:00 Beirut. Most tests look at
| Wednesday 2026-11-04 (weekday 3), well clear of the minimum notice.
*/

const AV_WED = '2026-11-04';

beforeEach(function (): void {
    config()->set('booking.enabled', true);
    $this->travelTo(CarbonImmutable::parse('2026-11-02 08:00', 'Asia/Beirut'));
});

function availability(): IAvailabilityService
{
    return app(IAvailabilityService::class);
}

// ─── 6.1 Working ranges and slot steps ─────────────────────────────────────

it('offers slots from every range of the day, every 30 minutes when the step is unset', function (): void {
    [$user, , [$loc]] = availabilityScenario();
    availabilityHours($user, $loc, 3, '09:00', '12:00');
    availabilityHours($user, $loc, 3, '14:00', '16:00');

    expect(availabilityTimes($user, $loc, AV_WED))->toBe(['09:00', '09:30', '10:00', '10:30', '11:00', '14:00', '14:30', '15:00']);
});

it('steps by 30 minutes and keeps a last slot that exactly fits', function (): void {
    [$user, , [$loc]] = availabilityScenario(['slot_step_min' => 30]);
    availabilityHours($user, $loc, 3, '09:00', '11:00');

    expect(availabilityTimes($user, $loc, AV_WED))->toBe(['09:00', '09:30', '10:00']);
});

it('steps by 15 minutes and drops a start that overflows the range by its buffer', function (): void {
    [$user, , [$loc]] = availabilityScenario(['slot_step_min' => 15, 'buffer_min' => 15]);
    availabilityHours($user, $loc, 3, '09:00', '11:00');

    expect(availabilityTimes($user, $loc, AV_WED))->toBe(['09:00', '09:15', '09:30', '09:45']);

    $diag = availability()->diagnose(availabilityQuery($user, $loc, AV_WED));
    expect($diag->rejected[AvailabilityDiagnostics::REJECT_RANGE])->toBe(4);
});

it('steps every 30 minutes for a 45 minute returning session when the step is unset, not by the session length', function (): void {
    [$user, , [$loc]] = availabilityScenario();
    availabilityHours($user, $loc, 3, '09:00', '11:00');

    expect(availabilityTimes($user, $loc, AV_WED, 'returning'))->toBe(['09:00', '09:30', '10:00']);
});

it('fills in end time, duration, part of day and zone label', function (): void {
    [$user, , [$loc]] = availabilityScenario();
    availabilityHours($user, $loc, 3, '11:00', '18:00');

    $slots = availability()->slotsForDate(availabilityQuery($user, $loc, AV_WED));
    $byStart = collect($slots)->keyBy('startTime');

    expect($byStart['11:00']->endTime)->toBe('12:00')
        ->and($byStart['11:00']->durationMin)->toBe(60)
        ->and($byStart['11:00']->partOfDay)->toBe('morning')
        ->and($byStart['12:00']->partOfDay)->toBe('afternoon')
        ->and($byStart['16:00']->partOfDay)->toBe('afternoon')
        ->and($byStart['17:00']->partOfDay)->toBe('evening')
        ->and($byStart['11:00']->zoneLabel)->toBe('Beirut time')
        ->and($byStart['11:00']->date)->toBe(AV_WED);
});

// ─── 6.2 Notice, horizon, past, today ──────────────────────────────────────

it('applies the minimum notice today, keeping a start exactly at the notice edge', function (): void {
    [$user, , [$loc]] = availabilityScenario(['min_notice_hours' => 3]);
    availabilityHours($user, $loc, 1, '09:00', '14:00');

    expect(availabilityTimes($user, $loc, '2026-11-02'))->toBe(['11:00', '11:30', '12:00', '12:30', '13:00']);
});

it('offers today from now when the notice is zero', function (): void {
    [$user, , [$loc]] = availabilityScenario(['min_notice_hours' => 0]);
    availabilityHours($user, $loc, 1, '07:00', '10:00');

    expect(availabilityTimes($user, $loc, '2026-11-02'))->toBe(['08:00', '08:30', '09:00']);
});

it('refuses past dates and dates past the horizon, and keeps the horizon edge', function (): void {
    [$user, , [$loc]] = availabilityScenario(['horizon_days' => 30]);
    availabilityHours($user, $loc, [0, 1, 2, 3, 4, 5, 6], '09:00', '11:00');

    expect(availabilityTimes($user, $loc, '2026-11-01'))->toBe([])
        ->and(availability()->diagnose(availabilityQuery($user, $loc, '2026-11-01'))->closedReason)->toBe(AvailabilityDiagnostics::CLOSED_DATE_RANGE)
        ->and(availabilityTimes($user, $loc, '2026-12-02'))->toBe(['09:00', '09:30', '10:00'])
        ->and(availabilityTimes($user, $loc, '2026-12-03'))->toBe([]);
});

it('returns nothing on a weekday with no hours', function (): void {
    [$user, , [$loc]] = availabilityScenario();
    availabilityHours($user, $loc, 1, '09:00', '11:00');

    expect(availability()->diagnose(availabilityQuery($user, $loc, AV_WED))->closedReason)->toBe(AvailabilityDiagnostics::CLOSED_NO_HOURS);
});

// ─── 6.3 Blocks ────────────────────────────────────────────────────────────

function availabilityBlock(int $therapistId, ?int $locationId, string $from, string $to, ?string $startTime = null, ?string $endTime = null): void
{
    BookingBlock::factory()->create([
        'therapist_id' => $therapistId,
        'therapist_location_id' => $locationId,
        'start_date' => $from,
        'end_date' => $to,
        'start_time' => $startTime,
        'end_time' => $endTime,
    ]);
}

it('closes a fully blocked day', function (): void {
    [$user, , [$loc]] = availabilityScenario();
    availabilityHours($user, $loc, 3, '09:00', '12:00');
    availabilityBlock($user->id, null, AV_WED, AV_WED);

    $diag = availability()->diagnose(availabilityQuery($user, $loc, AV_WED));
    expect($diag->slots)->toBe([])->and($diag->rejected[AvailabilityDiagnostics::REJECT_BLOCK])->toBe(5);
});

it('closes every day of a date range block and only those', function (): void {
    [$user, , [$loc]] = availabilityScenario();
    availabilityHours($user, $loc, [2, 3, 4, 5], '09:00', '11:00');
    availabilityBlock($user->id, null, '2026-11-03', '2026-11-05');

    expect(availabilityTimes($user, $loc, '2026-11-03'))->toBe([])
        ->and(availabilityTimes($user, $loc, AV_WED))->toBe([])
        ->and(availabilityTimes($user, $loc, '2026-11-05'))->toBe([])
        ->and(availabilityTimes($user, $loc, '2026-11-06'))->toBe(['09:00', '09:30', '10:00']);
});

it('removes only the times a partial day block overlaps', function (): void {
    [$user, , [$loc]] = availabilityScenario();
    availabilityHours($user, $loc, 3, '09:00', '12:00');
    availabilityBlock($user->id, null, AV_WED, AV_WED, '10:00:00', '11:00:00');

    expect(availabilityTimes($user, $loc, AV_WED))->toBe(['09:00', '11:00']);
});

it('applies a one location block to that location only', function (): void {
    [$user, , [$a, $b]] = availabilityScenario([], [1, 1]);
    availabilityHours($user, $a, 3, '09:00', '11:00');
    availabilityHours($user, $b, 3, '13:00', '15:00');
    availabilityBlock($user->id, $a->id, AV_WED, AV_WED);

    expect(availabilityTimes($user, $a, AV_WED))->toBe([])
        ->and(availabilityTimes($user, $b, AV_WED))->toBe(['13:00', '13:30', '14:00']);
});

// ─── 6.4 Capacity ──────────────────────────────────────────────────────────

it('fills a capacity 1 slot with one appointment or one hold', function (): void {
    [$user, , [$loc]] = availabilityScenario();
    availabilityHours($user, $loc, 3, '09:00', '13:00');
    availabilityAppointment($user, $loc, AV_WED, '10:00');
    availabilityHold($user, $loc, AV_WED, '12:00');

    expect(availabilityTimes($user, $loc, AV_WED))->toBe(['09:00', '11:00']);
});

it('keeps a capacity 3 slot open until three people overlap', function (): void {
    [$user, , [$loc]] = availabilityScenario([], [3]);
    availabilityHours($user, $loc, 3, '09:00', '12:00');
    availabilityAppointment($user, $loc, AV_WED, '10:00');
    availabilityHold($user, $loc, AV_WED, '10:00');

    expect(availabilityTimes($user, $loc, AV_WED))->toContain('10:00');

    availabilityAppointment($user, $loc, AV_WED, '10:00');

    expect(availabilityTimes($user, $loc, AV_WED))->toBe(['09:00', '11:00']);
});

it('counts capacity at every moment, not at the start time (edge 1c)', function (): void {
    [$user, , [$loc]] = availabilityScenario(['slot_step_min' => 15], [2]);
    availabilityHours($user, $loc, 3, '09:00', '13:00');
    availabilityAppointment($user, $loc, AV_WED, '09:00', 60);
    availabilityAppointment($user, $loc, AV_WED, '10:00', 60);

    // 09:30 to 10:30 overlaps both, but never at the same moment.
    expect(availabilityTimes($user, $loc, AV_WED))->toContain('09:30');

    // A 30 minute session 09:45 to 10:15 at capacity 2 makes 09:45 to 10:00 hold two.
    availabilityHold($user, $loc, AV_WED, '09:45', 30);

    $times = availabilityTimes($user, $loc, AV_WED);
    expect($times)->not->toContain('09:00')
        ->not->toContain('09:30')
        ->not->toContain('09:45')
        ->toContain('10:15')
        ->toContain('11:00');
});

// ─── 6.5 Cross location ────────────────────────────────────────────────────

it('blocks a time at B when the therapist is booked at A, whatever B\'s capacity (edge 1f)', function (): void {
    [$user, , [$a, $b]] = availabilityScenario([], [1, 5]);
    availabilityHours($user, $b, 3, '09:00', '12:00');
    availabilityAppointment($user, $a, AV_WED, '10:00');

    expect(availabilityTimes($user, $b, AV_WED))->toBe(['09:00', '11:00']);
});

it('treats private appointments, deleted location appointments and holds elsewhere as busy', function (): void {
    [$user, , [$a, $b]] = availabilityScenario([], [1, 5]);
    availabilityHours($user, $b, 3, '09:00', '14:00');
    availabilityAppointment($user, null, AV_WED, '09:00', 60, ['location_type' => AppointmentLocationType::Private->value]);
    availabilityAppointment($user, null, AV_WED, '10:00');
    availabilityHold($user, $a, AV_WED, '11:00');
    availabilityHold($user, null, AV_WED, '12:00');

    expect(availabilityTimes($user, $b, AV_WED))->toBe(['13:00']);
});

it('applies the buffer around appointments at another location', function (): void {
    [$user, , [$a, $b]] = availabilityScenario(['buffer_min' => 15], [1, 1]);
    availabilityHours($user, $b, 3, '09:00', '14:00');
    availabilityAppointment($user, $a, AV_WED, '10:00');

    // Busy 10:00 to 11:15. Each candidate needs 75 minutes and must end by 14:00.
    expect(availabilityTimes($user, $b, AV_WED))->toBe(['11:30', '12:00', '12:30']);
});

// ─── 6.6 and 6.7 Holds and non occupying appointments ──────────────────────

it('counts only pending holds that have not expired', function (string $status, bool $expired, bool $holds): void {
    [$user, , [$loc]] = availabilityScenario();
    availabilityHours($user, $loc, 3, '09:00', '11:00');
    availabilityHold($user, $loc, AV_WED, '10:00', 60, [
        'status' => $status,
        'expires_at' => $expired ? now()->subMinute() : now()->addHours(6),
    ]);

    expect(in_array('10:00', availabilityTimes($user, $loc, AV_WED), true))->toBe(! $holds);
})->with([
    'pending' => [BookingRequestStatus::Pending->value, false, true],
    'pending but expired' => [BookingRequestStatus::Pending->value, true, false],
    'accepted' => [BookingRequestStatus::Accepted->value, false, false],
    'rejected' => [BookingRequestStatus::Rejected->value, false, false],
    'expired' => [BookingRequestStatus::Expired->value, false, false],
    'cancelled by patient' => [BookingRequestStatus::CancelledByPatient->value, false, false],
    'void' => [BookingRequestStatus::Void->value, false, false],
]);

it('never lets an unverified pending request take a place, here or at another location (decision 1)', function (): void {
    [$user, , [$a, $b]] = availabilityScenario([], [1, 1]);
    availabilityHours($user, $a, 3, '09:00', '11:00');
    availabilityHold($user, $a, AV_WED, '10:00', 60, ['phone_verified' => false]);
    availabilityHold($user, $a, AV_WED, '10:00', 60, ['phone_verified' => false]);
    availabilityHold($user, $b, AV_WED, '09:00', 60, ['phone_verified' => false]);

    expect(availabilityTimes($user, $a, AV_WED))->toBe(['09:00', '09:30', '10:00']);
});

it('does not count unverified pending requests toward the daily cap (edge 31)', function (): void {
    [$user, , [$loc]] = availabilityScenario(['daily_cap' => 1]);
    availabilityHours($user, $loc, 3, '09:00', '17:00');
    availabilityHold($user, $loc, AV_WED, '16:00', 60, ['phone_verified' => false]);

    expect(availability()->diagnose(availabilityQuery($user, $loc, AV_WED))->closedReason)->toBeNull()
        ->and(availabilityTimes($user, $loc, AV_WED))->not->toBe([]);
});

it('ignores its own hold when re-checking a request', function (): void {
    [$user, , [$loc]] = availabilityScenario();
    availabilityHours($user, $loc, 3, '09:00', '11:00');
    $hold = availabilityHold($user, $loc, AV_WED, '10:00');

    expect(availabilityTimes($user, $loc, AV_WED))->toBe(['09:00'])
        ->and(availabilityTimes($user, $loc, AV_WED, 'new', $hold->id))->toBe(['09:00', '09:30', '10:00'])
        ->and(availability()->isSlotAvailable(availabilityQuery($user, $loc, AV_WED, 'new', $hold->id), '10:00'))->toBeTrue();
});

it('never lets cancelled or missed appointments occupy anything', function (string $status): void {
    [$user, , [$a, $b]] = availabilityScenario([], [1, 1]);
    availabilityHours($user, $a, 3, '09:00', '11:00');
    availabilityAppointment($user, $a, AV_WED, '09:00', 60, ['status' => $status]);
    availabilityAppointment($user, $b, AV_WED, '10:00', 60, ['status' => $status]);

    expect(availabilityTimes($user, $a, AV_WED))->toBe(['09:00', '09:30', '10:00']);
})->with([AppointmentStatus::Cancelled->value, AppointmentStatus::Missed->value]);

it('lets completed appointments occupy like scheduled ones', function (): void {
    [$user, , [$loc]] = availabilityScenario();
    availabilityHours($user, $loc, 3, '09:00', '11:00');
    availabilityAppointment($user, $loc, AV_WED, '09:00', 60, ['status' => AppointmentStatus::Completed->value]);

    expect(availabilityTimes($user, $loc, AV_WED))->toBe(['10:00']);
});

// ─── 6.8 Daily cap ─────────────────────────────────────────────────────────

it('closes the day at the daily cap and reopens it as soon as a hold is released (edge 31)', function (): void {
    [$user, , [$a, $b]] = availabilityScenario(['daily_cap' => 2], [1, 1]);
    availabilityHours($user, $a, 3, '09:00', '17:00');
    availabilityAppointment($user, $b, AV_WED, '15:00', 60, ['source' => AppointmentSource::OnlineBooking->value]);
    $hold = availabilityHold($user, $b, AV_WED, '16:00');

    expect(availability()->diagnose(availabilityQuery($user, $a, AV_WED))->closedReason)->toBe(AvailabilityDiagnostics::CLOSED_DAILY_CAP);

    $hold->forceFill(['status' => BookingRequestStatus::Rejected->value])->save();

    expect(availabilityTimes($user, $a, AV_WED))->not->toBe([]);
});

it('does not count manual, cancelled or other day appointments toward the daily cap', function (): void {
    [$user, , [$loc]] = availabilityScenario(['daily_cap' => 1]);
    availabilityHours($user, $loc, 3, '09:00', '12:00');
    availabilityAppointment($user, $loc, AV_WED, '11:00');
    availabilityAppointment($user, $loc, AV_WED, '09:00', 60, ['source' => AppointmentSource::OnlineBooking->value, 'status' => AppointmentStatus::Cancelled->value]);
    availabilityAppointment($user, $loc, '2026-11-05', '09:00', 60, ['source' => AppointmentSource::OnlineBooking->value]);

    expect(availabilityTimes($user, $loc, AV_WED))->toBe(['09:00', '09:30', '10:00']);
});

// ─── 6.9 Patient type ──────────────────────────────────────────────────────

it('shows a slot that only fits the returning length to returning patients only (edge 18)', function (): void {
    [$user, , [$loc]] = availabilityScenario();
    availabilityHours($user, $loc, 3, '09:00', '09:45');

    expect(availabilityTimes($user, $loc, AV_WED, 'returning'))->toBe(['09:00'])
        ->and(availabilityTimes($user, $loc, AV_WED, 'new'))->toBe([]);
});

// ─── 6.12 Closed cases ─────────────────────────────────────────────────────

it('returns empty results and never throws when booking is closed', function (Closure $close, string $reason): void {
    [$user, $profile, [$loc]] = availabilityScenario();
    availabilityHours($user, $loc, [0, 1, 2, 3, 4, 5, 6], '09:00', '12:00');
    $returned = $close($user, $profile, $loc);
    $target = $returned instanceof TherapistLocation ? $returned : $loc;
    $service = availability();
    $query = availabilityQuery($user, $target, AV_WED);

    expect($service->slotsForDate($query))->toBe([])
        ->and($service->isSlotAvailable($query, '10:00'))->toBeFalse()
        ->and($service->availableDates($user->id, $target->id, BookingPatientType::New, '2026-11-02', '2026-11-30'))->toBe([])
        ->and($service->firstSlotByType($user->id, $target->id, [BookingPatientType::New]))->toBe(['new' => null])
        ->and($service->nearestSlots($query, '08:00'))->toBe([])
        ->and($service->diagnose($query)->closedReason)->toBe($reason);
})->with([
    'feature flag off' => [fn () => config()->set('booking.enabled', false), AvailabilityDiagnostics::CLOSED_FEATURE_OFF],
    'booking off' => [fn ($u) => BookingSettings::query()->where('therapist_id', $u->id)->update(['enabled' => false]), AvailabilityDiagnostics::CLOSED_BOOKING_OFF],
    'no settings row' => [fn ($u) => BookingSettings::query()->where('therapist_id', $u->id)->delete(), AvailabilityDiagnostics::CLOSED_NO_SETTINGS],
    'subscription locked out' => [fn ($u, $p) => $p->forceFill(['subscription_ends_at' => now()->subDays(10)])->save(), AvailabilityDiagnostics::CLOSED_LOCKED_OUT],
    'location not offered' => [fn ($u, $p, $l) => BookingLocationSettings::query()->where('therapist_location_id', $l->id)->update(['offered' => false]), AvailabilityDiagnostics::CLOSED_LOCATION],
    'location soft deleted' => [fn ($u, $p, $l) => $l->delete(), AvailabilityDiagnostics::CLOSED_LOCATION],
    'another therapist\'s location' => [function () {
        [, , [$foreign]] = availabilityScenario();

        return $foreign;
    }, AvailabilityDiagnostics::CLOSED_LOCATION],
    'unknown location id' => [fn () => (new TherapistLocation)->forceFill(['id' => 999999]), AvailabilityDiagnostics::CLOSED_LOCATION],
]);

it('keeps offering slots during the post expiry grace window', function (): void {
    [$user, $profile, [$loc]] = availabilityScenario();
    availabilityHours($user, $loc, 3, '09:00', '11:00');
    $profile->forceFill(['subscription_ends_at' => now()->subDay()])->save();

    expect(availabilityTimes($user, $loc, AV_WED))->toBe(['09:00', '09:30', '10:00']);
});

it('returns nothing for a malformed date or time instead of throwing', function (): void {
    [$user, , [$loc]] = availabilityScenario();
    availabilityHours($user, $loc, 3, '09:00', '11:00');

    expect(availabilityTimes($user, $loc, '2026-02-30'))->toBe([])
        ->and(availabilityTimes($user, $loc, 'tomorrow'))->toBe([])
        ->and(availability()->isSlotAvailable(availabilityQuery($user, $loc, AV_WED), '9am'))->toBeFalse()
        ->and(availability()->isSlotAvailable(availabilityQuery($user, $loc, AV_WED), '09:10'))->toBeFalse();
});

// ─── 6.14 Existing over capacity data ──────────────────────────────────────

it('treats existing overlaps as full without throwing or writing (edge 37)', function (): void {
    [$user, , [$loc]] = availabilityScenario();
    availabilityHours($user, $loc, 3, '09:00', '12:00');
    availabilityAppointment($user, $loc, AV_WED, '10:00');
    availabilityAppointment($user, $loc, AV_WED, '10:30');
    $before = AppointmentSchedule::query()->orderBy('id')->get()->toArray();

    expect(availabilityTimes($user, $loc, AV_WED))->toBe(['09:00'])
        ->and(AppointmentSchedule::query()->orderBy('id')->get()->toArray())->toBe($before);
});
