<?php

declare(strict_types=1);

use App\Domains\Appointments\Support\AppointmentReminderWindow;
use App\Domains\Therapists\Enums\ReminderMode;
use Carbon\Carbon;

beforeEach(function (): void {
    config(['app.timezone' => 'Asia/Beirut']);
});

it('treats relative mode windows as calendar days', function (string $zone): void {
    $tz = $zone;
    $a = Carbon::parse('2026-07-25 14:30:00', $tz);
    $b = Carbon::parse('2026-07-25 18:00:00', $tz);
    $c = Carbon::parse('2026-07-26 14:30:00', $tz);

    expect(AppointmentReminderWindow::sameWindow(ReminderMode::Relative, $a, $b, '08:00:00', $tz))->toBeTrue()
        ->and(AppointmentReminderWindow::sameWindow(ReminderMode::Relative, $a, $c, '08:00:00', $tz))->toBeFalse();
})->with('engine zones');

it('treats fixed-time windows as batch cycles anchored at reminder_time', function (string $zone): void {
    $tz = $zone;
    $batchTime = '08:00:00';
    $sameBatchA = Carbon::parse('2026-07-22 14:00:00', $tz);
    $sameBatchB = Carbon::parse('2026-07-22 15:00:00', $tz);
    $nextBatch = Carbon::parse('2026-07-23 14:00:00', $tz);

    expect(AppointmentReminderWindow::sameWindow(ReminderMode::FixedTime, $sameBatchA, $sameBatchB, $batchTime, $tz))->toBeTrue()
        ->and(AppointmentReminderWindow::sameWindow(ReminderMode::FixedTime, $sameBatchA, $nextBatch, $batchTime, $tz))->toBeFalse();
})->with('engine zones');
