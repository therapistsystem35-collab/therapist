<?php

declare(strict_types=1);

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Support\AppointmentScheduleStatusResolver;
use Carbon\Carbon;

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::create(2026, 6, 15, 12, 0, 0));
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('keeps cancelled status regardless of end time', function (): void {
    expect(AppointmentScheduleStatusResolver::afterScheduleChange(
        AppointmentStatus::Cancelled,
        Carbon::parse('2026-06-01 10:00:00'),
        Carbon::parse('2026-06-01 10:00:00')->subHour(),
    ))->toBe(AppointmentStatus::Cancelled);

    expect(AppointmentScheduleStatusResolver::afterScheduleChange(
        AppointmentStatus::Cancelled,
        Carbon::parse('2026-07-01 10:00:00'),
        Carbon::parse('2026-07-01 10:00:00')->subHour(),
    ))->toBe(AppointmentStatus::Cancelled);
});

it('keeps missed status once the appointment has started', function (): void {
    expect(AppointmentScheduleStatusResolver::afterScheduleChange(
        AppointmentStatus::Missed,
        Carbon::parse('2026-06-01 10:00:00'),
        Carbon::parse('2026-06-01 10:00:00')->subHour(),
    ))->toBe(AppointmentStatus::Missed);

    // In progress: started at 11:30, ends at 12:30.
    expect(AppointmentScheduleStatusResolver::afterScheduleChange(
        AppointmentStatus::Missed,
        Carbon::parse('2026-06-15 12:30:00'),
        Carbon::parse('2026-06-15 11:30:00'),
    ))->toBe(AppointmentStatus::Missed);
});

it('sets a missed appointment moved to a future start back to scheduled', function (): void {
    expect(AppointmentScheduleStatusResolver::afterScheduleChange(
        AppointmentStatus::Missed,
        Carbon::parse('2026-07-01 10:00:00'),
        Carbon::parse('2026-07-01 10:00:00')->subHour(),
    ))->toBe(AppointmentStatus::Scheduled);
});

it('sets past scheduled appointments to completed', function (): void {
    expect(AppointmentScheduleStatusResolver::afterScheduleChange(
        AppointmentStatus::Scheduled,
        Carbon::parse('2026-06-15 11:00:00'),
        Carbon::parse('2026-06-15 11:00:00')->subHour(),
    ))->toBe(AppointmentStatus::Completed);
});

it('keeps future scheduled appointments as scheduled', function (): void {
    expect(AppointmentScheduleStatusResolver::afterScheduleChange(
        AppointmentStatus::Scheduled,
        Carbon::parse('2026-06-15 14:00:00'),
        Carbon::parse('2026-06-15 14:00:00')->subHour(),
    ))->toBe(AppointmentStatus::Scheduled);
});

it('moves past completed stays completed and future completed becomes scheduled', function (): void {
    expect(AppointmentScheduleStatusResolver::afterScheduleChange(
        AppointmentStatus::Completed,
        Carbon::parse('2026-06-01 10:00:00'),
        Carbon::parse('2026-06-01 10:00:00')->subHour(),
    ))->toBe(AppointmentStatus::Completed);

    expect(AppointmentScheduleStatusResolver::afterScheduleChange(
        AppointmentStatus::Completed,
        Carbon::parse('2026-07-01 10:00:00'),
        Carbon::parse('2026-07-01 10:00:00')->subHour(),
    ))->toBe(AppointmentStatus::Scheduled);
});

it('identifies therapist-conditioned statuses', function (): void {
    expect(AppointmentScheduleStatusResolver::isTherapistConditioned(AppointmentStatus::Cancelled))->toBeTrue();
    expect(AppointmentScheduleStatusResolver::isTherapistConditioned(AppointmentStatus::Missed))->toBeTrue();
    expect(AppointmentScheduleStatusResolver::isTherapistConditioned(AppointmentStatus::Scheduled))->toBeFalse();
    expect(AppointmentScheduleStatusResolver::isTherapistConditioned(AppointmentStatus::Completed))->toBeFalse();
});
