<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Online booking routes answer 404 while BOOKING_ENABLED is off.
 */
final class EnsureBookingEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) config('booking.enabled'), 404);

        return $next($request);
    }
}
