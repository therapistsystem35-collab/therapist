<?php

declare(strict_types=1);

namespace App\Domains\Booking\Interface\Services;

use App\Domains\Booking\DTO\BookingConfirmationInput;
use App\Domains\Booking\DTO\BookingConfirmationResult;

/**
 * The shared confirm step: direct confirm now, therapist accept in T7 (spec 11.1).
 */
interface IBookingConfirmationService
{
    /**
     * The caller already holds the therapist lock inside its transaction. This
     * method does not take the lock, it proves it is held and fails loudly if not.
     */
    public function confirm(BookingConfirmationInput $input): BookingConfirmationResult;
}
