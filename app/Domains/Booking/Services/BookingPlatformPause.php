<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Settings\Services\AdminSettingService;

/**
 * The platform pause of online booking (admin Settings, Online booking off). Paused, nothing new starts:
 * no booking link step, no code, no submit, no portal booking, no time change, and therapists cannot open
 * their Booking settings. What already exists keeps working: manage links (view, cancel, answer a
 * proposed time), the therapist's waiting requests, booked appointments, the sweeps and the patient messages.
 *
 * Only meaningful while BOOKING_ENABLED is on; with the feature off nothing is paused, it is gone.
 * Read on every call, never cached in the instance: queue workers live long.
 */
final class BookingPlatformPause
{
    public function __construct(private readonly AdminSettingService $settings) {}

    public function isPaused(): bool
    {
        return (bool) config('booking.enabled') && ! $this->settings->isOnlineBookingEnabled();
    }
}
