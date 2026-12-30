<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Subscriptions\Services\FeatureAccessService;

/**
 * Whether the therapist's plan includes online booking (the plan's
 * online_booking_enabled lever). One seam for BookingOpenState, the Booking
 * settings tab and its API, so they cannot drift.
 */
class BookingPlanEntitlement
{
    public function __construct(private readonly FeatureAccessService $features) {}

    public function allows(int $therapistId): bool
    {
        return $this->features->onlineBookingEnabled($therapistId);
    }
}
