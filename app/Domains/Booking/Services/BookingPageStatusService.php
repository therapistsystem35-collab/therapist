<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\Repositories\BookingSettingsRepository;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;

/**
 * Why a therapist's public booking page is open or closed, from what is saved. Therapist only: the
 * patient always sees the same generic closed page, never the reason. Follows the same checks as
 * BookingOpenGate (flag, switch, subscription) and then looks at the saved locations and hours.
 */
final class BookingPageStatusService
{
    public const string LIVE = 'live';

    public const string FLAG_OFF = 'flag_off';

    /** Online booking paused for every therapist from the admin settings (BookingPlatformPause). */
    public const string PLATFORM_PAUSED = 'platform_paused';

    public const string SWITCHED_OFF = 'switched_off';

    public const string SUBSCRIPTION_ENDED = 'subscription_ended';

    public const string NO_LOCATION = 'no_location';

    public const string NO_HOURS = 'no_hours';

    public function __construct(
        private readonly BookingSettingsRepository $settings,
        private readonly BookingSetupService $setup,
        private readonly BookingPlatformPause $pause,
    ) {}

    public function statusFor(User $therapist): string
    {
        if (! (bool) config('booking.enabled')) {
            return self::FLAG_OFF;
        }

        if ($this->pause->isPaused()) {
            return self::PLATFORM_PAUSED;
        }

        $settings = $this->settings->findForTherapist($therapist->id);

        if ($settings === null || ! $settings->enabled) {
            return self::SWITCHED_OFF;
        }

        if (TherapistSubscriptionGuard::isLockedOut($therapist)) {
            return self::SUBSCRIPTION_ENDED;
        }

        $ready = $this->setup->readiness($therapist);

        return match (true) {
            $ready['offered'] === 0 => self::NO_LOCATION,
            $ready['missing'] !== [] => self::NO_HOURS,
            default => self::LIVE,
        };
    }

    /**
     * What a patient is told when the therapist side cannot take bookings: 'off' (switched off or the
     * subscription ended, never told apart), 'paused' (the platform paused online booking: back soon),
     * 'unavailable' (no location, no hours, site flag off), or null when the link works. A link with hours on at least one offered location stays open.
     */
    public function closedKind(User $therapist): ?string
    {
        $state = $this->statusFor($therapist);

        if ($state === self::NO_HOURS) {
            $ready = $this->setup->readiness($therapist);

            if (count($ready['missing']) < $ready['offered']) {
                return null;
            }
        }

        return match ($state) {
            self::LIVE => null,
            self::SWITCHED_OFF, self::SUBSCRIPTION_ENDED => 'off',
            self::PLATFORM_PAUSED => 'paused',
            default => 'unavailable',
        };
    }
}
