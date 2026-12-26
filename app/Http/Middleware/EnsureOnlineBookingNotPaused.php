<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domains\Booking\Services\BookingPlatformPause;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The therapist's Booking settings answer 423 while the platform has online booking paused (admin
 * Settings, Online booking). The settings page shows a notice instead of the tab, so this only stops a
 * stale page or a direct call. Waiting requests in the calendar stay open: they are not behind this.
 */
final class EnsureOnlineBookingNotPaused
{
    public function __construct(private readonly BookingPlatformPause $pause) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_if($this->pause->isPaused(), 423, __('physio.settings.booking_paused_lead'));

        return $next($request);
    }
}
