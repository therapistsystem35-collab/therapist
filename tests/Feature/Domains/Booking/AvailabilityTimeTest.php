<?php

declare(strict_types=1);

use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Support\AvailabilityDiagnostics;
use Carbon\CarbonImmutable;

require_once __DIR__.'/Support/AvailabilityTestHelpers.php';

beforeEach(fn () => config()->set('booking.enabled', true));

// ─── 6.10 DST, using Europe/Berlin (changes at 02:00 / 03:00 local) ────────

it('skips start times that do not exist on a spring forward day (edge 13)', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-03-20 12:00', 'Europe/Berlin'));
    [$user, , [$loc]] = availabilityScenario(['new_duration_min' => 30, 'min_notice_hours' => 0], [1], 'Europe/Berlin');
    availabilityHours($user, $loc, 0, '01:00', '04:00');

    $query = availabilityQuery($user, $loc, '2027-03-28');
    $diag = app(IAvailabilityService::class)->diagnose($query);

    // 02:00 and 02:30 do not exist. 01:30 would end exactly as the clocks jump.
    expect(array_map(fn ($s) => $s->startTime, $diag->slots))->toBe(['01:00', '03:00', '03:30'])
        ->and($diag->rejected[AvailabilityDiagnostics::REJECT_DST_GAP])->toBe(2)
        ->and($diag->rejected[AvailabilityDiagnostics::REJECT_DST_TRANSITION])->toBe(1)
        ->and(app(IAvailabilityService::class)->isSlotAvailable($query, '02:30'))->toBeFalse()
        ->and(app(IAvailabilityService::class)->isSlotAvailable($query, '01:30'))->toBeFalse();
});

it('offers a repeated start time once on a fall back day and skips the one that crosses the change (edge 13)', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-10-20 12:00', 'Europe/Berlin'));
    [$user, , [$loc]] = availabilityScenario(['new_duration_min' => 30, 'min_notice_hours' => 0], [1], 'Europe/Berlin');
    availabilityHours($user, $loc, 0, '01:00', '04:00');

    $diag = app(IAvailabilityService::class)->diagnose(availabilityQuery($user, $loc, '2027-10-31'));
    $times = array_map(fn ($s) => $s->startTime, $diag->slots);

    // 02:00 exists twice and is offered once (first occurrence, summer time).
    // 02:30 summer time would end as the clocks go back.
    expect($times)->toBe(['01:00', '01:30', '02:00', '03:00', '03:30'])
        ->and(array_count_values($times)['02:00'])->toBe(1)
        ->and($diag->slots[2]->endTime)->toBe('02:30')
        ->and($diag->rejected[AvailabilityDiagnostics::REJECT_DST_TRANSITION])->toBe(1)
        ->and($diag->slots[0]->zoneLabel)->toBe('Germany Time');
});

it('skips a spring candidate whose buffer alone crosses the clock change', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-03-20 12:00', 'Europe/Berlin'));
    [$user, , [$loc]] = availabilityScenario(['new_duration_min' => 30, 'buffer_min' => 30, 'slot_step_min' => 30, 'min_notice_hours' => 0], [1], 'Europe/Berlin');
    availabilityHours($user, $loc, 0, '00:00', '05:00');

    $diag = app(IAvailabilityService::class)->diagnose(availabilityQuery($user, $loc, '2027-03-28'));

    // 01:00 + 30 min session ends before the change, but its buffer reaches it.
    expect(array_map(fn ($s) => $s->startTime, $diag->slots))->toBe(['00:00', '00:30', '03:00', '03:30', '04:00'])
        ->and($diag->rejected[AvailabilityDiagnostics::REJECT_DST_TRANSITION])->toBe(2)
        ->and($diag->rejected[AvailabilityDiagnostics::REJECT_DST_GAP])->toBe(2);
});

it('skips a fall candidate whose buffer alone crosses the clock change', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-10-20 12:00', 'Europe/Berlin'));
    [$user, , [$loc]] = availabilityScenario(['new_duration_min' => 30, 'buffer_min' => 30, 'slot_step_min' => 30, 'min_notice_hours' => 0], [1], 'Europe/Berlin');
    availabilityHours($user, $loc, 0, '01:00', '05:00');

    $diag = app(IAvailabilityService::class)->diagnose(availabilityQuery($user, $loc, '2027-10-31'));

    // 02:00 summer time: session 02:00 to 02:30 is fine, the buffer runs into the change.
    expect(array_map(fn ($s) => $s->startTime, $diag->slots))->toBe(['01:00', '01:30', '03:00', '03:30', '04:00'])
        ->and($diag->rejected[AvailabilityDiagnostics::REJECT_DST_TRANSITION])->toBe(2);
});

it('reads an appointment in the repeated hour at its first occurrence', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-10-20 12:00', 'Europe/Berlin'));
    [$user, , [$loc]] = availabilityScenario(['new_duration_min' => 30, 'min_notice_hours' => 0], [1], 'Europe/Berlin');
    availabilityHours($user, $loc, 0, '01:00', '04:00');
    availabilityAppointment($user, $loc, '2027-10-31', '02:00', 30);

    expect(availabilityTimes($user, $loc, '2027-10-31'))->toBe(['01:00', '01:30', '03:00', '03:30']);
});

// ─── 6.11 Practice zone change (edge 12) ───────────────────────────────────

it('keeps wall clock results after a practice zone change and relabels the zone', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-02 08:00', 'Asia/Beirut'));
    [$user, $profile, [$loc]] = availabilityScenario();
    availabilityHours($user, $loc, 3, '09:00', '13:00');
    availabilityAppointment($user, $loc, '2026-11-04', '10:00');
    availabilityHold($user, $loc, '2026-11-04', '12:00');

    $before = app(IAvailabilityService::class)->slotsForDate(availabilityQuery($user, $loc, '2026-11-04'));

    $profile->forceFill(['timezone' => 'Europe/London'])->save();

    $after = app(IAvailabilityService::class)->slotsForDate(availabilityQuery($user, $loc, '2026-11-04'));

    expect(array_map(fn ($s) => $s->startTime, $before))->toBe(['09:00', '11:00'])
        ->and(array_map(fn ($s) => $s->startTime, $after))->toBe(['09:00', '11:00'])
        ->and($before[0]->zoneLabel)->toBe('Beirut time')
        ->and($after[0]->zoneLabel)->toBe('United Kingdom Time');
});

it('applies the minimum notice in the practice zone, not the app zone', function (): void {
    // 08:00 in Beirut is 01:00 in New York.
    $this->travelTo(CarbonImmutable::parse('2026-11-02 08:00', 'Asia/Beirut'));
    [$user, , [$loc]] = availabilityScenario(['min_notice_hours' => 3], [1], 'America/New_York');
    availabilityHours($user, $loc, 1, '02:00', '07:00');

    expect(availabilityTimes($user, $loc, '2026-11-02'))->toBe(['04:00', '04:30', '05:00', '05:30', '06:00']);
});
