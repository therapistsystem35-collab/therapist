<?php

declare(strict_types=1);

namespace App\Domains\Booking;

use App\Domains\Appointments\Events\AppointmentDeleting;
use App\Domains\Appointments\Events\AppointmentPatientChanged;
use App\Domains\Appointments\Events\AppointmentStatusChanged;
use App\Domains\Automation\Events\WhatsAppMessageFailed;
use App\Domains\Booking\Interface\IBookingBlockRepository;
use App\Domains\Booking\Interface\IBookingLinkVisitRepository;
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
use App\Domains\Booking\Interface\Services\ISessionPhoneResolver;
use App\Domains\Booking\Listeners\BookingNotificationSubscriber;
use App\Domains\Booking\Listeners\RecordFailedBookingConfirmationListener;
use App\Domains\Booking\Listeners\RemoveBookingStrikeOnDeleteListener;
use App\Domains\Booking\Listeners\SyncBookingHolderListener;
use App\Domains\Booking\Listeners\SyncBookingStrikeListener;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Policies\BookingRequestPolicy;
use App\Domains\Booking\Repositories\BookingBlockRepository;
use App\Domains\Booking\Repositories\BookingLinkVisitRepository;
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
use App\Domains\Booking\Services\ReturningPatientMatcher;
use App\Domains\Booking\Services\SessionPhoneResolver;
use App\Domains\Booking\Support\BookingConfigGuard;
use App\Domains\Booking\Support\BookingHeaderComposer;
use App\Domains\Booking\Support\BookingRateLimits;
use App\Domains\Booking\Support\BookingTherapistName;
use App\Domains\Users\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * Booking domain wiring: one binding per interface, the request policy, the event listeners and the
 * view composers of the public pages. Concrete services without an interface (BookingOtpService,
 * BookingPhoneService, BookingTokenService and the rest) resolve through the container.
 *
 * Rate limits are enforced by the Actions themselves through BookingRateLimits, because the portal
 * calls them from Livewire, where route throttles never run. The public booking routes also carry the
 * generous `booking-public` throttle as a backstop in front of those.
 */
final class BookingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Setup (spec 5).
        $this->app->bind(IBookingSettingsRepository::class, BookingSettingsRepository::class);
        $this->app->bind(ILocationSettingsRepository::class, LocationSettingsRepository::class);
        $this->app->bind(IWorkingHoursRepository::class, WorkingHoursRepository::class);
        $this->app->bind(IBookingBlockRepository::class, BookingBlockRepository::class);
        $this->app->bind(IBookingSlugRepository::class, BookingSlugRepository::class);
        $this->app->bind(IBookingLinkVisitRepository::class, BookingLinkVisitRepository::class);

        // Availability engine (spec 6).
        $this->app->bind(IBookingOccupancyRepository::class, BookingOccupancyRepository::class);
        $this->app->bind(IAvailabilityService::class, AvailabilityService::class);

        // Abuse checks and the optional phone codes (spec 7.4, 14, 15).
        $this->app->bind(IBookingOtpRepository::class, BookingOtpRepository::class);
        $this->app->bind(IStrikeRepository::class, StrikeRepository::class);

        // Requests, direct confirm, accept and the scheduled sweeps (spec 9, 11, 18).
        $this->app->bind(IBookingRequestRepository::class, BookingRequestRepository::class);
        $this->app->bind(IBookingRequestSweepRepository::class, BookingRequestSweepRepository::class);
        $this->app->bind(IBookingLockService::class, BookingLockService::class);
        $this->app->bind(IReturningPatientMatcher::class, ReturningPatientMatcher::class);
        $this->app->bind(IBookingConfirmationService::class, BookingConfirmationService::class);
        $this->app->bind(ISessionPhoneResolver::class, SessionPhoneResolver::class);
    }

    public function boot(): void
    {
        // Production with booking on and a secret missing, or codes on for every country: stop here.
        BookingConfigGuard::check($this->app);

        Gate::policy(BookingRequest::class, BookingRequestPolicy::class);

        // Booking events to the therapist's email and in-app notices (spec 12).
        Event::subscribe(BookingNotificationSubscriber::class);

        // No-show strikes follow appointment status changes (spec 14.2).
        Event::listen(AppointmentStatusChanged::class, SyncBookingStrikeListener::class);

        // A hard delete removes the strike in the database: it is audited first, inside the delete.
        Event::listen(AppointmentDeleting::class, RemoveBookingStrikeOnDeleteListener::class);

        // The limits, strikes and manage link follow the appointment's current patient.
        Event::listen(AppointmentPatientChanged::class, SyncBookingHolderListener::class);

        // booking_confirmed reported failed by the Meta status webhook: audited and told to the therapist.
        Event::listen(WhatsAppMessageFailed::class, RecordFailedBookingConfirmationListener::class);

        // Backstop for the public booking routes, per hashed IP per minute (config booking.route_throttle_per_minute,
        // spec 15.1 item 3). Runs after BookingPublicPage, so a link with the feature off counts nothing.
        RateLimiter::for('booking-public', fn (Request $request): Limit => Limit::perMinute(max(1, (int) config('booking.route_throttle_per_minute')))
            ->by('booking-route:'.BookingRateLimits::ipHash($request->ip())));

        // The clinic card in the header of the public booking pages.
        View::composer('booking.layout', BookingHeaderComposer::class);

        // The therapist's display name on every booking page: the same one the WhatsApp reminders use.
        View::composer('booking.*', function (ViewContract $view): void {
            $therapist = $view->getData()['therapist'] ?? null;

            if ($therapist instanceof User && ! array_key_exists('therapistName', $view->getData())) {
                $view->with('therapistName', BookingTherapistName::for($therapist));
            }
        });
    }
}
