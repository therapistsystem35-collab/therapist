<?php

declare(strict_types=1);

use App\Domains\Appointments\DTO\TherapistReminderStepData;
use App\Domains\Appointments\Enums\TherapistReminderLabel;
use App\Domains\Appointments\Support\TherapistReminderTracker;
use Carbon\CarbonImmutable;

/**
 * @param  list<TherapistReminderStepData>  $steps
 * @return list<array{0: string, 1: string, 2: bool, 3: string|null, 4: bool}>
 */
function trackerShape(array $steps): array
{
    return array_map(static fn (TherapistReminderStepData $step): array => [$step->key, $step->label, $step->reached, $step->time, $step->problem], $steps);
}

function trackerSteps(TherapistReminderLabel $label, string $zone = 'Asia/Beirut'): array
{
    $sent = CarbonImmutable::create(2026, 11, 12, 7, 5, 0, 'UTC');

    return trackerShape(TherapistReminderTracker::steps($label, $sent, $sent->addMinutes(2), $sent->addHour(), new DateTimeZone($zone)));
}

it('fills the steps a scheduled reminder reached, with no time', function (): void {
    expect(trackerSteps(TherapistReminderLabel::Scheduled))->toBe([
        ['scheduled', 'Scheduled', true, null, false],
        ['sent', 'Sent', false, null, false],
        ['delivered', 'Delivered', false, null, false],
        ['read', 'Read', false, null, false],
    ]);
});

it('fills sent, delivered and read with their practice-zone times', function (): void {
    expect(trackerSteps(TherapistReminderLabel::Sent))->toBe([
        ['scheduled', 'Scheduled', true, null, false],
        ['sent', 'Sent', true, 'Nov 12, 9:05 AM', false],
        ['delivered', 'Delivered', false, null, false],
        ['read', 'Read', false, null, false],
    ])->and(trackerSteps(TherapistReminderLabel::Delivered))->toBe([
        ['scheduled', 'Scheduled', true, null, false],
        ['sent', 'Sent', true, 'Nov 12, 9:05 AM', false],
        ['delivered', 'Delivered', true, 'Nov 12, 9:07 AM', false],
        ['read', 'Read', false, null, false],
    ])->and(trackerSteps(TherapistReminderLabel::Read))->toBe([
        ['scheduled', 'Scheduled', true, null, false],
        ['sent', 'Sent', true, 'Nov 12, 9:05 AM', false],
        ['delivered', 'Delivered', true, 'Nov 12, 9:07 AM', false],
        ['read', 'Read', true, 'Nov 12, 10:05 AM', false],
    ]);
});

it('marks the delivery step as the problem when not delivered', function (): void {
    expect(trackerSteps(TherapistReminderLabel::NotDelivered))->toBe([
        ['scheduled', 'Scheduled', true, null, false],
        ['sent', 'Sent', true, 'Nov 12, 9:05 AM', false],
        ['delivered', 'Not delivered', false, null, true],
        ['read', 'Read', false, null, false],
    ]);
});

it('marks the delivery step as waiting, not a problem, when there is no confirmation yet', function (): void {
    $steps = TherapistReminderTracker::steps(TherapistReminderLabel::NoConfirmation, CarbonImmutable::create(2026, 11, 12, 7, 5, 0, 'UTC'), null, null, new DateTimeZone('Asia/Beirut'));

    expect(trackerShape($steps))->toBe([
        ['scheduled', 'Scheduled', true, null, false],
        ['sent', 'Sent', true, 'Nov 12, 9:05 AM', false],
        ['delivered', 'No confirmation yet', false, null, false],
        ['read', 'Read', false, null, false],
    ])
        ->and(array_map(static fn (TherapistReminderStepData $step): bool => $step->waiting, $steps))->toBe([false, false, true, false])
        ->and(TherapistReminderTracker::progress($steps))->toBe(2)
        ->and(TherapistReminderTracker::latestEvent($steps))->toBe('Sent · Nov 12, 9:05 AM');
});

it('keeps a reached step without a time when the time is missing', function (): void {
    $steps = trackerShape(TherapistReminderTracker::steps(TherapistReminderLabel::Read, null, null, CarbonImmutable::now(), new DateTimeZone('UTC')));

    expect($steps[1])->toBe(['sent', 'Sent', true, null, false])
        ->and($steps[2])->toBe(['delivered', 'Delivered', true, null, false])
        ->and($steps[3][2])->toBeTrue();
});

it('formats the times in the zone it is given', function (): void {
    expect(trackerSteps(TherapistReminderLabel::Sent, 'America/New_York')[1][3])->toBe('Nov 12, 2:05 AM');
});

it('counts the reached steps as progress', function (): void {
    $sent = CarbonImmutable::create(2026, 11, 12, 7, 5, 0, 'UTC');
    $progress = static fn (TherapistReminderLabel $label): int => TherapistReminderTracker::progress(
        TherapistReminderTracker::steps($label, $sent, $sent, $sent, new DateTimeZone('UTC')),
    );

    expect($progress(TherapistReminderLabel::Scheduled))->toBe(1)
        ->and($progress(TherapistReminderLabel::Sent))->toBe(2)
        ->and($progress(TherapistReminderLabel::Delivered))->toBe(3)
        ->and($progress(TherapistReminderLabel::Read))->toBe(4)
        ->and($progress(TherapistReminderLabel::NotDelivered))->toBe(2);
});

it('reports the latest reached step that has a time', function (): void {
    $sent = CarbonImmutable::create(2026, 11, 12, 7, 5, 0, 'UTC');
    $zone = new DateTimeZone('Asia/Beirut');
    $latest = static fn (TherapistReminderLabel $label): ?string => TherapistReminderTracker::latestEvent(
        TherapistReminderTracker::steps($label, $sent, $sent->addMinutes(2), $sent->addHour(), $zone),
    );

    expect($latest(TherapistReminderLabel::Scheduled))->toBeNull()
        ->and($latest(TherapistReminderLabel::Sent))->toBe('Sent · Nov 12, 9:05 AM')
        ->and($latest(TherapistReminderLabel::Delivered))->toBe('Delivered · Nov 12, 9:07 AM')
        ->and($latest(TherapistReminderLabel::Read))->toBe('Read · Nov 12, 10:05 AM')
        ->and($latest(TherapistReminderLabel::NotDelivered))->toBe('Sent · Nov 12, 9:05 AM');
});

it('has no latest event when reached steps carry no time', function (): void {
    $steps = TherapistReminderTracker::steps(TherapistReminderLabel::Read, null, null, null, new DateTimeZone('UTC'));

    expect(TherapistReminderTracker::latestEvent($steps))->toBeNull();
});
