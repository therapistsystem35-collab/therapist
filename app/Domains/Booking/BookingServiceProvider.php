<?php

declare(strict_types=1);

namespace App\Domains\Booking;

use App\Domains\Booking\Interface\IBookingBlockRepository;
use App\Domains\Booking\Interface\IBookingOccupancyRepository;
use App\Domains\Booking\Interface\IBookingSettingsRepository;
use App\Domains\Booking\Interface\IBookingSlugRepository;
use App\Domains\Booking\Interface\ILocationSettingsRepository;
use App\Domains\Booking\Interface\IWorkingHoursRepository;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Policies\BookingRequestPolicy;
use App\Domains\Booking\Repositories\BookingBlockRepository;
use App\Domains\Booking\Repositories\BookingOccupancyRepository;
use App\Domains\Booking\Repositories\BookingSettingsRepository;
use App\Domains\Booking\Repositories\BookingSlugRepository;
use App\Domains\Booking\Repositories\LocationSettingsRepository;
use App\Domains\Booking\Repositories\WorkingHoursRepository;
use App\Domains\Booking\Services\AvailabilityService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Booking domain wiring.
 *
 * Interface bindings for the services in spec 17 (`AvailabilityService`,
 * `BookingLimitService`, `BookingOtpService`, `BookingNotificationService`,
 * `BookingPhoneService`, `BookingTokenService`, `BookingLockService`) and the
 * remaining repositories are registered here as each task adds them. T2 binds
 * the setup repositories.
 *
 * The policy is registered here rather than in AppServiceProvider so the domain
 * owns its own authorisation wiring and T1 touches one fewer shared file. Same
 * Gate::policy() mechanism the other domains use.
 */
final class BookingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // T2: setup repositories. The services in spec 17 (availability, OTP,
        // notifications and so on) are bound as later tasks add them.
        $this->app->bind(IBookingSettingsRepository::class, BookingSettingsRepository::class);
        $this->app->bind(ILocationSettingsRepository::class, LocationSettingsRepository::class);
        $this->app->bind(IWorkingHoursRepository::class, WorkingHoursRepository::class);
        $this->app->bind(IBookingBlockRepository::class, BookingBlockRepository::class);
        $this->app->bind(IBookingSlugRepository::class, BookingSlugRepository::class);

        // T3: availability engine (spec 6).
        $this->app->bind(IBookingOccupancyRepository::class, BookingOccupancyRepository::class);
        $this->app->bind(IAvailabilityService::class, AvailabilityService::class);
    }

    public function boot(): void
    {
        Gate::policy(BookingRequest::class, BookingRequestPolicy::class);
    }
}
