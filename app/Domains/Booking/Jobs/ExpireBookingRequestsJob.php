<?php

declare(strict_types=1);

namespace App\Domains\Booking\Jobs;

use App\Domains\Booking\Actions\ExpireBookingRequestsAction;
use App\Domains\Booking\Actions\NudgeExpiringBookingRequestsAction;
use App\Domains\Booking\Services\BookingExpiryWatchdog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Every 5 minutes (spec 18): expires and voids pending requests, then tells the therapist about the ones
 * that expire soon (Part C, C2). Exits at once while the feature flag is off.
 */
final class ExpireBookingRequestsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 240;

    public function __construct()
    {
        // Its $timeout is above the 'redis' connection's 90 s retry_after (config/queue.php 'long').
        $this->onConnection('long');
    }

    public function handle(ExpireBookingRequestsAction $action, NudgeExpiringBookingRequestsAction $nudge, BookingExpiryWatchdog $watchdog): void
    {
        if (! (bool) config('booking.enabled')) {
            return;
        }

        // The scheduled heartbeat (booking:expiry-heartbeat) reports a sweep that stopped running.
        $watchdog->markRun();

        $action->execute();

        // After the sweep, so a request that just ran out is expired, not nudged.
        $nudge->execute();
    }
}
