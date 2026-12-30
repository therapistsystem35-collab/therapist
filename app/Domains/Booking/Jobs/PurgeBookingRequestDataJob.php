<?php

declare(strict_types=1);

namespace App\Domains\Booking\Jobs;

use App\Domains\Booking\Actions\PurgeBookingRequestDataAction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Daily at 03:15 (spec 18). Exits at once while the feature flag is off.
 */
final class PurgeBookingRequestDataJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct()
    {
        // Its $timeout is above the 'redis' connection's 90 s retry_after (config/queue.php 'long').
        $this->onConnection('long');
    }

    public function handle(PurgeBookingRequestDataAction $action): void
    {
        if (! (bool) config('booking.enabled')) {
            return;
        }

        $action->execute();
    }
}
