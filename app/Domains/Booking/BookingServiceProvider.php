<?php

declare(strict_types=1);

namespace App\Domains\Booking;

use App\Domains\Appointments\Events\AppointmentStatusChanged;
use App\Domains\Booking\Exceptions\InvalidBookingPhoneException;
use App\Domains\Booking\Interface\IBlocklistRepository;
use App\Domains\Booking\Interface\IBookingBlockRepository;
use App\Domains\Booking\Interface\IBookingOccupancyRepository;
use App\Domains\Booking\Interface\IBookingOtpRepository;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Interface\IBookingRequestSweepRepository;
use App\Domains\Booking\Interface\IBookingSettingsRepository;
use App\Domains\Booking\Interface\IBookingSlugRepository;
use App\Domains\Booking\Interface\ILocationSettingsRepository;
use App\Domains\Booking\Interface\IStrikeRepository;
use App\Domains\Booking\Interface\IWorkingHoursRepository;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Interface\Services\IBookingConfirmationService;
use App\Domains\Booking\Interface\Services\IBookingLockService;
use App\Domains\Booking\Interface\Services\IReturningPatientMatcher;
use App\Domains\Booking\Interface\Services\IVerifiedPhoneResolver;
use App\Domains\Booking\Listeners\BookingNotificationSubscriber;
use App\Domains\Booking\Listeners\SyncBookingStrikeListener;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Policies\BookingRequestPolicy;
use App\Domains\Booking\Repositories\BlocklistRepository;
use App\Domains\Booking\Repositories\BookingBlockRepository;
use App\Domains\Booking\Repositories\BookingOccupancyRepository;
use App\Domains\Booking\Repositories\BookingOtpRepository;
use App\Domains\Booking\Repositories\BookingRequestRepository;
use App\Domains\Booking\Repositories\BookingRequestSweepRepository;
use App\Domains\Booking\Repositories\BookingSettingsRepository;
use App\Domains\Booking\Repositories\BookingSlugRepository;
use App\Domains\Booking\Repositories\LocationSettingsRepository;
use App\Domains\Booking\Repositories\StrikeRepository;
use App\Domains\Booking\Repositories\WorkingHoursRepository;
use App\Domains\Booking\Services\AvailabilityService;
use App\Domains\Booking\Services\BookingConfirmationService;
use App\Domains\Booking\Services\BookingLockService;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Booking\Services\ReturningPatientMatcher;
use App\Domains\Booking\Services\SessionVerifiedPhoneResolver;
use App\Domains\Booking\Support\BookingHeaderComposer;
use App\Domains\Booking\Support\BookingRateLimits;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * Booking domain wiring.
 *
 * Interface bindings are registered here as each task adds them: the setup
 * repositories (T2), the availability engine (T3), OTP and abuse checks (T4),
 * request creation and direct confirm (T6). Concrete services without an
 * interface (`BookingOtpService`, `BookingPhoneService`, `BookingTokenService`)
 * resolve through the container.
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

        // T4: phone verification and abuse checks (spec 7.2 step 4, 15).
        $this->app->bind(IBookingOtpRepository::class, BookingOtpRepository::class);
        $this->app->bind(IStrikeRepository::class, StrikeRepository::class);
        $this->app->bind(IBlocklistRepository::class, BlocklistRepository::class);

        // T6: request creation and direct confirm (spec 6.1, 11.1, 11.2, 15.3).
        $this->app->bind(IBookingRequestRepository::class, BookingRequestRepository::class);
        // T10: scheduled jobs (expiry, void sweep, purge).
        $this->app->bind(IBookingRequestSweepRepository::class, BookingRequestSweepRepository::class);
        $this->app->bind(IBookingLockService::class, BookingLockService::class);
        $this->app->bind(IReturningPatientMatcher::class, ReturningPatientMatcher::class);
        $this->app->bind(IBookingConfirmationService::class, BookingConfirmationService::class);
        $this->app->bind(IVerifiedPhoneResolver::class, SessionVerifiedPhoneResolver::class);
    }

    public function boot(): void
    {
        Gate::policy(BookingRequest::class, BookingRequestPolicy::class);

        // T8: booking events to patient messages, therapist emails and in-app notices.
        Event::subscribe(BookingNotificationSubscriber::class);

        // T11: no-show strikes follow appointment status changes (spec 14.2).
        Event::listen(AppointmentStatusChanged::class, SyncBookingStrikeListener::class);

        // The clinic card in the header of the public booking pages.
        View::composer('booking.layout', BookingHeaderComposer::class);

        // The therapist's display name on every booking page: the same one the WhatsApp reminders use.
        View::composer('booking.*', function (\Illuminate\Contracts\View\View $view): void {
            $therapist = $view->getData()['therapist'] ?? null;

            if ($therapist instanceof \App\Domains\Users\Models\User && ! array_key_exists('therapistName', $view->getData())) {
                $view->with('therapistName', \App\Domains\Booking\Support\BookingTherapistName::for($therapist));
            }
        });

        $this->defineRateLimiters();
    }

    /**
     * Named limiters for any booking route (spec 15.2), same numbers and key
     * ingredients as BookingRateLimits. The Actions enforce the limits
     * themselves, because Livewire calls never pass through route throttles.
     */
    private function defineRateLimiters(): void
    {
        RateLimiter::for('booking-otp-send', function (Request $request): array {
            $ipHash = BookingRateLimits::ipHash($request->ip());
            $limits = [Limit::perHour(BookingRateLimits::OTP_PER_IP_PER_HOUR)->by(BookingRateLimits::otpIpKey($ipHash))];

            try {
                $phoneHash = app(BookingPhoneService::class)->parse((string) $request->input('phone', ''))->hash;
                $limits[] = Limit::perHour(BookingRateLimits::OTP_PER_PHONE_PER_HOUR)->by(BookingRateLimits::otpPhoneKey($phoneHash));
                $limits[] = Limit::perMinutes(max(1, intdiv(BookingRateLimits::cooldownSeconds(), 60)), 1)->by(BookingRateLimits::otpCooldownKey($phoneHash));
            } catch (InvalidBookingPhoneException) {
                // An unparseable phone is refused by the Action; only the IP limit applies here.
            }

            return $limits;
        });

        RateLimiter::for('booking-slots', fn (Request $request): Limit => Limit::perMinute(BookingRateLimits::SLOTS_PER_IP_PER_MINUTE)
            ->by(BookingRateLimits::slotsKey(BookingRateLimits::ipHash($request->ip()))));

        RateLimiter::for('booking-submit', fn (Request $request): Limit => Limit::perHour(BookingRateLimits::SUBMIT_PER_IP_PER_HOUR)
            ->by(BookingRateLimits::submitKey(BookingRateLimits::ipHash($request->ip()))));
    }
}
