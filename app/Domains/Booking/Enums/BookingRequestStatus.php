<?php

declare(strict_types=1);

namespace App\Domains\Booking\Enums;

/**
 * Lifecycle of a booking request (spec 9.1, 9.2).
 *
 * `pending` is the only non-final status and the only one that holds a slot.
 * Every other status is terminal: a decided request is never re-decided, and
 * cancelling an already-accepted appointment is an appointment action, not a
 * request transition (spec 9.2).
 */
enum BookingRequestStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case CancelledByPatient = 'cancelled_by_patient';
    case Void = 'void';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Accepted => 'Accepted',
            self::Rejected => 'Rejected',
            self::Expired => 'Expired',
            self::CancelledByPatient => 'Cancelled by patient',
            self::Void => 'Closed',
        };
    }

    /**
     * Final statuses never change again (spec 9.2).
     */
    public function isFinal(): bool
    {
        return $this !== self::Pending;
    }

    /**
     * Does a request in this status occupy one place of its slot's capacity?
     *
     * Only a verified pending request does (spec 9.1, decision 1). `accepted`
     * does not, because by then a real appointment row holds the slot instead and
     * counting both would double-book against capacity.
     */
    public function holdsSlot(): bool
    {
        return $this === self::Pending;
    }

    /**
     * Spec 9.2, exactly: pending may go to any of the five closed statuses, and
     * nothing else transitions at all. A status never transitions to itself.
     */
    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [
                self::Accepted,
                self::Rejected,
                self::Expired,
                self::CancelledByPatient,
                self::Void,
            ],
            self::Accepted,
            self::Rejected,
            self::Expired,
            self::CancelledByPatient,
            self::Void => [],
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Statuses that occupy capacity, as strings, for query scopes.
     *
     * @return list<string>
     */
    public static function holdingValues(): array
    {
        return array_values(array_map(
            static fn (self $status): string => $status->value,
            array_filter(self::cases(), static fn (self $status): bool => $status->holdsSlot()),
        ));
    }
}
