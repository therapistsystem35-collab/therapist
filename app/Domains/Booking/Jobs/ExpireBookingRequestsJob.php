<?php

declare(strict_types=1);

namespace App\Domains\Booking\Jobs;

use App\Domains\Booking\Actions\ExpireBookingRequestsAction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Every 5 minutes (spec 18). Exits at once while the feature flag is off.
 */
final class ExpireBookingRequestsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 240;

    public function handle(ExpireBookingRequestsAction $action): void
    {
        if (! (bool) config('booking.enabled')) {
            return;
        }

        $action->execute();
    }
}
