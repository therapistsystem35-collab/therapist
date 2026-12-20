<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Booking\Services\BookingExpiryWatchdog;
use Illuminate\Console\Command;

/**
 * Every five minutes from the scheduler: reports a stopped booking expiry sweep with no web traffic needed.
 */
final class BookingExpiryHeartbeatCommand extends Command
{
    protected $signature = 'booking:expiry-heartbeat';

    protected $description = 'Report a stopped booking expiry job (overdue requests or no recent sweep)';

    public function handle(BookingExpiryWatchdog $watchdog): int
    {
        $watchdog->heartbeat();

        return self::SUCCESS;
    }
}
