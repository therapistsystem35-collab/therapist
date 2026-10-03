<?php

declare(strict_types=1);

namespace App\Domains\Booking;

use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Policies\BookingRequestPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Booking domain wiring.
 *
 * Interface bindings for the services in spec 17 (`AvailabilityService`,
 * `BookingLimitService`, `BookingOtpService`, `BookingNotificationService`,
 * `BookingPhoneService`, `BookingTokenService`, `BookingLockService`) and the
 * repositories alongside them are registered here as each task adds them. T1
 * ships the domain skeleton only, so `register()` has nothing to bind yet.
 *
 * The policy is registered here rather than in AppServiceProvider so the domain
 * owns its own authorisation wiring and T1 touches one fewer shared file. Same
 * Gate::policy() mechanism the other domains use.
 */
final class BookingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Intentionally empty until T3+ introduce the services in spec 17.
    }

    public function boot(): void
    {
        Gate::policy(BookingRequest::class, BookingRequestPolicy::class);
    }
}
