<?php

declare(strict_types=1);

use App\Domains\Appointments\Enums\ReminderMessageStatus;
use App\Domains\Appointments\Enums\TherapistReminderLabel;
use App\Domains\Appointments\Support\TherapistReminderStatusMapper;
use Carbon\CarbonImmutable;

function mapperNow(): CarbonImmutable
{
    return CarbonImmutable::create(2026, 7, 22, 10, 0, 0, 'Asia/Beirut');
}

it('maps every stored status that does not depend on time', function (ReminderMessageStatus $status, ?TherapistReminderLabel $expected): void {
    $now = mapperNow();

    // Long past the wait: only `sent` would change with time.
    expect(TherapistReminderStatusMapper::label($status, $now->subDays(3), $now->subDays(3), $now->subDays(3), $now, 4))->toBe($expected);
})->with([
    'queued' => [ReminderMessageStatus::Queued, TherapistReminderLabel::Scheduled],
    'delayed' => [ReminderMessageStatus::Delayed, TherapistReminderLabel::Scheduled],
    'delivered' => [ReminderMessageStatus::Delivered, TherapistReminderLabel::Delivered],
    'read' => [ReminderMessageStatus::Read, TherapistReminderLabel::Read],
    'failed' => [ReminderMessageStatus::Failed, TherapistReminderLabel::NotDelivered],
    'rejected (no reminder went out)' => [ReminderMessageStatus::Rejected, null],
    'not sent (no reminder went out)' => [ReminderMessageStatus::NotSent, null],
]);

it('shows sent until the wait is over, then no confirmation yet (never not delivered)', function (): void {
    $now = mapperNow();
    $label = static fn (CarbonImmutable $acceptedAt): TherapistReminderLabel => TherapistReminderStatusMapper::label(
        ReminderMessageStatus::Sent,
        $acceptedAt,
        null,
        $acceptedAt->subMinute(),
        $now,
        4,
    );

    expect($label($now->subHours(4)->addSecond()))->toBe(TherapistReminderLabel::Sent)
        ->and($label($now->subHours(4)))->toBe(TherapistReminderLabel::NoConfirmation)
        ->and($label($now->subHours(5)))->toBe(TherapistReminderLabel::NoConfirmation)
        ->and($label($now->subMinute()))->toBe(TherapistReminderLabel::Sent);
});

it('measures the wait from accepted, then sent, then occurred', function (): void {
    $now = mapperNow();
    $old = $now->subHours(6);
    $recent = $now->subHour();

    expect(TherapistReminderStatusMapper::label(ReminderMessageStatus::Sent, $recent, $old, $old, $now, 4))->toBe(TherapistReminderLabel::Sent)
        ->and(TherapistReminderStatusMapper::label(ReminderMessageStatus::Sent, null, $recent, $old, $now, 4))->toBe(TherapistReminderLabel::Sent)
        ->and(TherapistReminderStatusMapper::label(ReminderMessageStatus::Sent, null, null, $old, $now, 4))->toBe(TherapistReminderLabel::NoConfirmation)
        ->and(TherapistReminderStatusMapper::label(ReminderMessageStatus::Sent, null, null, $recent, $now, 4))->toBe(TherapistReminderLabel::Sent);
});

it('reads the same instant in any zone', function (): void {
    $now = mapperNow()->setTimezone('America/New_York');
    $acceptedAt = mapperNow()->subHours(4)->utc();

    expect(TherapistReminderStatusMapper::label(ReminderMessageStatus::Sent, $acceptedAt, null, $acceptedAt, $now, 4))
        ->toBe(TherapistReminderLabel::NoConfirmation)
        ->and(TherapistReminderStatusMapper::noConfirmationCutoff($now, 4)->getTimestamp())->toBe($acceptedAt->getTimestamp());
});

it('keeps a late delivered or read report over the wait, and failed wins at once', function (): void {
    $now = mapperNow();
    $old = $now->subHours(10);

    expect(TherapistReminderStatusMapper::label(ReminderMessageStatus::Delivered, $old, $old, $old, $now, 4))->toBe(TherapistReminderLabel::Delivered)
        ->and(TherapistReminderStatusMapper::label(ReminderMessageStatus::Read, $old, $old, $old, $now, 4))->toBe(TherapistReminderLabel::Read)
        ->and(TherapistReminderStatusMapper::label(ReminderMessageStatus::Failed, $now->subMinute(), $now->subMinute(), $now->subMinute(), $now, 4))->toBe(TherapistReminderLabel::NotDelivered);
});

it('has exactly the six therapist labels, with a per-tab hint on the two problem labels only', function (): void {
    expect(array_map(static fn (TherapistReminderLabel $label): string => $label->label(), TherapistReminderLabel::cases()))
        ->toBe(['Scheduled', 'Sent', 'Delivered', 'Read', 'Not delivered', 'No confirmation yet'])
        ->and(TherapistReminderLabel::NotDelivered->hint(past: false))->toBe("Check the patient's number or call them.")
        ->and(TherapistReminderLabel::NotDelivered->hint(past: true))->toBe('The patient did not receive this reminder.')
        ->and(TherapistReminderLabel::NoConfirmation->hint(past: false))->toBe("Sent, but the patient's phone hasn't confirmed it yet. They may be offline. Consider calling them before the appointment.")
        ->and(TherapistReminderLabel::NoConfirmation->hint(past: true))->toBe("Sent, but the patient's phone never confirmed it. They may have been offline.")
        ->and(TherapistReminderLabel::NotDelivered->tone())->toBe('red')
        ->and(TherapistReminderLabel::NoConfirmation->tone())->toBe('amber')
        ->and(TherapistReminderLabel::NoConfirmation->filterLabel())->toBe('No confirmation')
        ->and(TherapistReminderLabel::NotDelivered->filterLabel())->toBe('Not delivered')
        ->and(array_filter(TherapistReminderLabel::cases(), static fn (TherapistReminderLabel $label): bool => $label->hint(false) !== null || $label->hint(true) !== null))
        ->toBe([4 => TherapistReminderLabel::NotDelivered, 5 => TherapistReminderLabel::NoConfirmation]);
});
