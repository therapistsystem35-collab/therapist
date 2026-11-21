<?php

declare(strict_types=1);

use App\Domains\Appointments\Support\AppointmentReminderSendInstantResolver;
use App\Domains\Therapists\Enums\ReminderMode;
use Carbon\Carbon;

beforeEach(function (): void {
    config(['app.timezone' => 'Asia/Beirut']);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('returns start minus 24 hours when the appointment is far in the future', function (string $zone): void {
    $now = Carbon::create(2026, 7, 22, 10, 0, 0, $zone);
    $startAt = Carbon::create(2026, 7, 24, 14, 30, 0, $zone);

    $instant = AppointmentReminderSendInstantResolver::resolve(
        $startAt,
        ReminderMode::Relative,
        $now,
    );

    expect($instant?->format('Y-m-d H:i:s'))->toBe('2026-07-23 14:30:00');
})->with('engine zones');

it('returns now plus 10 minutes when start minus 24 hours is already past', function (string $zone): void {
    $now = Carbon::create(2026, 7, 22, 10, 0, 0, $zone);
    $startAt = Carbon::create(2026, 7, 23, 4, 0, 0, $zone);

    $instant = AppointmentReminderSendInstantResolver::resolve(
        $startAt,
        ReminderMode::Relative,
        $now,
    );

    expect($instant?->format('Y-m-d H:i:s'))->toBe('2026-07-22 10:10:00');
})->with('engine zones');

it('returns now when fewer than 10 minutes remain before start', function (string $zone): void {
    $now = Carbon::create(2026, 7, 22, 10, 0, 0, $zone);
    $startAt = Carbon::create(2026, 7, 22, 10, 5, 0, $zone);

    $instant = AppointmentReminderSendInstantResolver::resolve(
        $startAt,
        ReminderMode::Relative,
        $now,
    );

    expect($instant?->format('Y-m-d H:i:s'))->toBe('2026-07-22 10:00:00');
})->with('engine zones');

it('returns null when the appointment start has already passed', function (string $zone): void {
    $now = Carbon::create(2026, 7, 22, 10, 0, 0, $zone);
    $startAt = Carbon::create(2026, 7, 22, 9, 0, 0, $zone);

    $instant = AppointmentReminderSendInstantResolver::resolve(
        $startAt,
        ReminderMode::Relative,
        $now,
    );

    expect($instant)->toBeNull();
})->with('engine zones');

it('applies the same ladder for fixed-time mode as for relative mode', function (string $zone): void {
    $now = Carbon::create(2026, 7, 22, 10, 0, 0, $zone);
    $startAt = Carbon::create(2026, 7, 22, 10, 7, 0, $zone);

    $relative = AppointmentReminderSendInstantResolver::resolve($startAt, ReminderMode::Relative, $now);
    $fixed = AppointmentReminderSendInstantResolver::resolve($startAt, ReminderMode::FixedTime, $now);

    expect($relative?->format('Y-m-d H:i:s'))->toBe('2026-07-22 10:00:00')
        ->and($fixed?->format('Y-m-d H:i:s'))->toBe('2026-07-22 10:00:00');
})->with('engine zones');

it('plans the send for start minus 24 hours while that is still ahead', function (): void {
    $now = Carbon::create(2026, 7, 22, 10, 0, 0, 'Asia/Beirut');

    $planned = AppointmentReminderSendInstantResolver::plannedSendAt(Carbon::create(2026, 7, 24, 14, 30, 0, 'Asia/Beirut'), $now);

    expect($planned?->format('Y-m-d H:i:s'))->toBe('2026-07-23 14:30:00');
});

it('has no planned send once start minus 24 hours is not after now', function (): void {
    $now = Carbon::create(2026, 7, 22, 10, 0, 0, 'Asia/Beirut');

    expect(AppointmentReminderSendInstantResolver::plannedSendAt(Carbon::create(2026, 7, 23, 10, 0, 0, 'Asia/Beirut'), $now))->toBeNull()
        ->and(AppointmentReminderSendInstantResolver::plannedSendAt(Carbon::create(2026, 7, 23, 4, 0, 0, 'Asia/Beirut'), $now))->toBeNull();
});
