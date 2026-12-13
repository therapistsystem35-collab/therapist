<?php

declare(strict_types=1);

namespace App\Domains\Booking;

use App\Domains\Appointments\Events\AppointmentDeleting;
use App\Domains\Appointments\Events\AppointmentPatientChanged;
use App\Domains\Appointments\Events\AppointmentStatusChanged;
use App\Domains\Automation\Events\WhatsAppMessageFailed;
use App\Domains\Booking\Interface\IBookingLinkVisitorRepository;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Interface\IStrikeRepository;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Interface\Services\IBookingLinkStatsService;
use App\Domains\Booking\Interface\Services\IBookingVisitorIdentity;
use App\Domains\Booking\Listeners\BookingNotificationSubscriber;
use App\Domains\Booking\Listeners\NotifyBookingPatientOfChangeListener;
use App\Domains\Booking\Listeners\RecordFailedBookingConfirmationListener;
use App\Domains\Booking\Listeners\RemoveBookingStrikeOnDeleteListener;
use App\Domains\Booking\Listeners\SyncBookingHolderListener;
use App\Domains\Booking\Listeners\SyncBookingStrikeListener;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Policies\BookingRequestPolicy;
use App\Domains\Booking\Repositories\BookingLinkVisitorRepository;
use App\Domains\Booking\Repositories\BookingRequestRepository;
use App\Domains\Booking\Repositories\StrikeRepository;
use App\Domains\Booking\Services\AvailabilityService;
use App\Domains\Booking\Services\BookingLinkStatsService;
use App\Domains\Booking\Services\BookingVisitorIdentity;
use App\Domains\Booking\Support\BookingConfigGuard;
use App\Domains\Booking\Support\BookingRateLimits;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Booking domain wiring: one binding per interface, the request policy and the event listeners.
 * Concrete services without an interface (BookingOtpService, BookingPhoneService, BookingTokenService
 * and the rest) resolve through the container.
 *
 * Rate limits are enforced by the Actions themselves through BookingRateLimits, because the portal
 * calls them from its own API actions, where route throttles never run. The public booking routes also carry the
 * generous `booking-public` throttle as a backstop in front of those.
 */
final class BookingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Availability engine (spec 6).
        $this->app->bind(IAvailabilityService::class, AvailabilityService::class);

        // Abuse checks and the optional phone codes (spec 7.4, 14, 15).
        $this->app->bind(IStrikeRepository::class, StrikeRepository::class);

        // Requests, direct confirm, accept and the scheduled sweeps (spec 9, 11, 18).
        $this->app->bind(IBookingRequestRepository::class, BookingRequestRepository::class);

        // Booking link statistics: unique visitors per month and the bookings made from the link.
        $this->app->bind(IBookingLinkVisitorRepository::class, BookingLinkVisitorRepository::class);
        $this->app->bind(IBookingVisitorIdentity::class, BookingVisitorIdentity::class);
        $this->app->bind(IBookingLinkStatsService::class, BookingLinkStatsService::class);
    }

    public function boot(): void
    {
        // Production with booking on and a secret missing, or codes on for every country: stop here.
        BookingConfigGuard::check($this->app);

        Gate::policy(BookingRequest::class, BookingRequestPolicy::class);

        // Booking events to the therapist's email and in-app notices (spec 12).
        Event::subscribe(BookingNotificationSubscriber::class);

        // A therapist's move, cancel or delete of an online booking, told to the patient.
        Event::subscribe(NotifyBookingPatientOfChangeListener::class);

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
    }
}
