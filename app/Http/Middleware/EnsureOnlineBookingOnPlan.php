<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domains\Booking\Services\BookingPlanEntitlement;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The therapist's Booking settings answer 403 when their plan does not include online booking. The
 * settings page drops the tab then, so this only stops a stale page or a direct call.
 */
final class EnsureOnlineBookingOnPlan
{
    public function __construct(private readonly BookingPlanEntitlement $plan) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->plan->allows((int) $request->user()?->id), 403, 'Online booking is not included in your plan.');

        return $next($request);
    }
}
