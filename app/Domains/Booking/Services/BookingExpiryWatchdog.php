<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Domains\Booking\Repositories\BookingRequestSweepRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Notices a stopped expiry job: a pending request still past its expiry well after the five minute sweep
 * should have closed it, or no sweep at all for a while. Checked by the scheduled heartbeat command
 * (booking:expiry-heartbeat, every five minutes, run by the scheduler itself and not the queue, so it works
 * with no web traffic), and also from web traffic (the therapist's request list and the public page) as a
 * backup for when the scheduler itself is down. Reported at most once an hour.
 */
final class BookingExpiryWatchdog
{
    private const string LAST_RUN_KEY = 'booking:expiry-job:last-run';

    public function __construct(private readonly BookingRequestSweepRepository $sweep) {}

    /** The expiry job calls this on every run. */
    public function markRun(): void
    {
        Cache::forever(self::LAST_RUN_KEY, CarbonImmutable::now()->getTimestamp());
    }

    /** From web traffic: at most once every five minutes. */
    public function check(): void
    {
        if (! Cache::add('booking:expiry-watchdog:checked', true, 300)) {
            return;
        }

        $this->run(heartbeat: false);
    }

    /**
     * From the scheduled heartbeat: every time, and it also reports a sweep that has not run for a while
     * even when no request is waiting.
     */
    public function heartbeat(): void
    {
        $this->run(heartbeat: true);
    }

    private function run(bool $heartbeat): void
    {
        try {
            if (! (bool) config('booking.enabled')) {
                return;
            }

            $now = CarbonImmutable::now();
            $overdueMinutes = (int) config('booking.expiry_watchdog.overdue_minutes');

            $minutesSinceRun = 0;

            if ($heartbeat) {
                // No run recorded yet (first deploy, cache cleared): count from the first heartbeat.
                Cache::add(self::LAST_RUN_KEY, $now->getTimestamp());
                $minutesSinceRun = intdiv(max(0, $now->getTimestamp() - (int) Cache::get(self::LAST_RUN_KEY)), 60);
            }

            $overdue = $this->sweep->expiredPendingIds($now->subMinutes($overdueMinutes), 50);

            if (($overdue === [] && $minutesSinceRun < $overdueMinutes)
                || ! Cache::add('booking:expiry-watchdog:reported', true, (int) config('booking.expiry_watchdog.report_every_minutes') * 60)) {
                return;
            }

            SystemErrorReporter::report('booking.expiry_job_stopped', 'error', [
                'overdue_requests' => count($overdue),
                'oldest_request_id' => $overdue[0] ?? null,
                'minutes_since_last_run' => $minutesSinceRun,
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
