<?php

declare(strict_types=1);

use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Exceptions\InvalidBookingTransition;

/*
|--------------------------------------------------------------------------
| Spec 9.2 transition table, exhaustively (T1 scope 6.6)
|--------------------------------------------------------------------------
|
| The table is small enough to assert completely rather than by sampling: every
| ordered pair of statuses is checked, so a future case added to the enum without
| a transition rule fails here instead of silently becoming unreachable.
|
*/

/** The only legal transitions, per spec 9.2. */
function legalBookingTransitions(): array
{
    return [
        ['pending', 'accepted'],
        ['pending', 'rejected'],
        ['pending', 'expired'],
        ['pending', 'cancelled_by_patient'],
        ['pending', 'void'],
        ['pending', 'time_proposed'],
        ['time_proposed', 'time_proposed'],
        ['time_proposed', 'pending'],
        ['time_proposed', 'accepted'],
        ['time_proposed', 'rejected'],
        ['time_proposed', 'declined'],
        ['time_proposed', 'expired'],
        ['time_proposed', 'cancelled_by_patient'],
        ['time_proposed', 'void'],
    ];
}

it('allows exactly the listed transitions out of the open statuses', function (): void {
    foreach (legalBookingTransitions() as [$from, $to]) {
        expect(BookingRequestStatus::from($from)->canTransitionTo(BookingRequestStatus::from($to)))
            ->toBeTrue("{$from} -> {$to} should be allowed");
    }
});

it('rejects every pair that is not in the spec 9.2 table', function (): void {
    $legal = array_map(
        static fn (array $pair): string => $pair[0].'->'.$pair[1],
        legalBookingTransitions(),
    );

    foreach (BookingRequestStatus::cases() as $from) {
        foreach (BookingRequestStatus::cases() as $to) {
            $key = $from->value.'->'.$to->value;

            if (in_array($key, $legal, true)) {
                continue;
            }

            expect($from->canTransitionTo($to))->toBeFalse("{$key} must be rejected");
        }
    }
});

it('never allows a status to transition to itself, except a new edit of a proposal', function (): void {
    foreach (array_filter(BookingRequestStatus::cases(), fn ($s) => $s !== BookingRequestStatus::TimeProposed) as $status) {
        expect($status->canTransitionTo($status))->toBeFalse(
            "{$status->value} must not transition to itself",
        );
    }
});

it('keeps pending and time_proposed open, and every other status final with no exits', function (): void {
    foreach (BookingRequestStatus::cases() as $status) {
        $open = in_array($status, [BookingRequestStatus::Pending, BookingRequestStatus::TimeProposed], true);

        expect($status->isFinal())->toBe(! $open, "{$status->value} finality");

        if (! $open) {
            expect($status->allowedTransitions())->toBe([], "{$status->value} must have no exits");
        }
    }
});

it('covers the documented statuses and nothing else', function (): void {
    expect(BookingRequestStatus::values())->toBe([
        'pending',
        'time_proposed',
        'accepted',
        'rejected',
        'declined',
        'expired',
        'cancelled_by_patient',
        'void',
    ]);
});

it('assertTransitionTo passes every allowed transition', function (): void {
    foreach (legalBookingTransitions() as [$from, $to]) {
        BookingRequestStatus::from($from)->assertTransitionTo(BookingRequestStatus::from($to));
    }

    expect(true)->toBeTrue();
});

it('assertTransitionTo throws a domain exception for a refused transition', function (string $from, string $to): void {
    expect(fn () => BookingRequestStatus::from($from)->assertTransitionTo(BookingRequestStatus::from($to)))
        ->toThrow(InvalidBookingTransition::class);
})->with([
    ['accepted', 'pending'],
    ['accepted', 'time_proposed'],
    ['rejected', 'accepted'],
    ['declined', 'pending'],
    ['expired', 'time_proposed'],
    ['cancelled_by_patient', 'pending'],
    ['void', 'pending'],
    ['pending', 'pending'],
    ['pending', 'declined'],
]);
