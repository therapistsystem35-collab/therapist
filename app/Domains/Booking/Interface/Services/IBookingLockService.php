<?php

declare(strict_types=1);

namespace App\Domains\Booking\Interface\Services;

/**
 * The per therapist lock that serialises every capacity decision (spec 2.3, 11.1.1).
 */
interface IBookingLockService
{
    /**
     * Takes the transaction level advisory lock for the therapist. Blocks until
     * the previous holder commits or rolls back. Must be called inside a
     * transaction the caller owns, as the first statement of the decision.
     */
    public function acquireForTherapist(int $therapistId): void;

    /**
     * Throws unless this database session holds the therapist's lock. Used by
     * code that assumes its caller already took it.
     */
    public function assertHeldForTherapist(int $therapistId): void;
}
