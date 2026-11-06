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

    public const string SWITCHED_OFF = 'switched_off';

    public const string SUBSCRIPTION_ENDED = 'subscription_ended';

    public const string NO_LOCATION = 'no_location';

    public const string NO_HOURS = 'no_hours';

    public function __construct(
        private readonly BookingSettingsRepository $settings,
        private readonly BookingSetupService $setup,
    ) {}

    public function statusFor(User $therapist): string
    {
        if (! (bool) config('booking.enabled')) {
            return self::FLAG_OFF;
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
}
