<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Repositories\BookingSettingsRepository;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;

/**
 * Whether a therapist's link accepts anything right now: feature flag on, not paused by the
 * platform (BookingPlatformPause), booking enabled, account active, subscription not locked out
 * (spec 6.1.1, 15.3.4). The post expiry grace window still counts as open.
 */
final class BookingOpenGate
{
    public function __construct(
        private readonly BookingSettingsRepository $settings,
        private readonly BookingPlatformPause $pause,
    ) {}

    /**
     * The settings when open, null when closed. Read only: never creates a row.
     */
    /** A locked out subscription: the therapist's account is read only, so the portal changes nothing. */
    public function readOnly(int $therapistId): bool
    {
        $therapist = User::query()->find($therapistId);

        return $therapist === null || TherapistSubscriptionGuard::isLockedOut($therapist);
    }

    public function openSettingsFor(int $therapistId): ?BookingSettings
    {
        if (! (bool) config('booking.enabled') || $this->pause->isPaused()) {
            return null;
        }

        $settings = $this->settings->findForTherapist($therapistId);

        if ($settings === null || ! $settings->enabled) {
            return null;
        }

        $therapist = User::query()->find($therapistId);

        // A deactivated account takes no bookings, like a locked out subscription.
        if ($therapist === null || ! $therapist->is_active || TherapistSubscriptionGuard::isLockedOut($therapist)) {
            return null;
        }

        return $settings;
    }
}
