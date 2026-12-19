<?php

declare(strict_types=1);

namespace App\Domains\Booking\Enums;

use App\Domains\Booking\Exceptions\InvalidBookingTransition;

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
    case TimeProposed = 'time_proposed';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Declined = 'declined';
    case Expired = 'expired';
    case CancelledByPatient = 'cancelled_by_patient';
    case Void = 'void';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::TimeProposed => 'Time proposed',
            self::Accepted => 'Accepted',
            self::Rejected => 'Rejected',
            self::Declined => 'Declined',
            self::Expired => 'Expired',
            self::CancelledByPatient => 'Cancelled by patient',
            self::Void => 'Closed',
        };
    }

    /**
     * Final statuses never change again (spec 9.2). A request with a proposed time is still open.
     */
    public function isFinal(): bool
    {
        return $this !== self::Pending && $this !== self::TimeProposed;
    }

    /**
     * Spec 9.2, plus proposed times: pending may be closed or get a proposal, and a
     * proposal is replaced (time_proposed to time_proposed), answered, withdrawn, expires or is closed.
     * Nothing else transitions. No other status transitions to itself.
     */
    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    /**
     * The write side of canTransitionTo: refuses with a domain exception.
     *
     * @throws InvalidBookingTransition
     */
    public function assertTransitionTo(self $next): void
    {
        if (! $this->canTransitionTo($next)) {
            throw InvalidBookingTransition::between($this, $next);
        }
    }

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [
                self::TimeProposed,
                self::Accepted,
                self::Rejected,
                self::Expired,
                self::CancelledByPatient,
                self::Void,
            ],
            self::TimeProposed => [
                self::TimeProposed,
                self::Pending,
                self::Accepted,
                self::Rejected,
                self::Declined,
                self::Expired,
                self::CancelledByPatient,
                self::Void,
            ],
            self::Accepted,
            self::Declined,
            self::Rejected,
            self::Expired,
            self::CancelledByPatient,
            self::Void => [],
        };
    }

    /**
     * The statuses still waiting for an answer.
     *
     * @return list<string>
     */
    public static function openValues(): array
    {
        return [self::Pending->value, self::TimeProposed->value];
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
