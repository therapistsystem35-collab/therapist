<?php

declare(strict_types=1);

use App\Domains\Booking\Enums\BookingRequestStatus;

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
    ];
}

it('allows exactly the five transitions out of pending', function (): void {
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

it('never allows a status to transition to itself', function (): void {
    foreach (BookingRequestStatus::cases() as $status) {
        expect($status->canTransitionTo($status))->toBeFalse(
            "{$status->value} must not transition to itself",
        );
    }
});

it('treats every status except pending as final, and finals have no exits', function (): void {
    expect(BookingRequestStatus::Pending->isFinal())->toBeFalse();

    foreach (BookingRequestStatus::cases() as $status) {
        if ($status === BookingRequestStatus::Pending) {
            continue;
        }

        expect($status->isFinal())->toBeTrue("{$status->value} should be final")
            ->and($status->allowedTransitions())->toBe([], "{$status->value} must have no exits");
    }
});

it('covers the six statuses of spec 9.1 and nothing else', function (): void {
    expect(BookingRequestStatus::values())->toBe([
        'pending',
        'accepted',
        'rejected',
        'expired',
        'cancelled_by_patient',
        'void',
    ]);
});
