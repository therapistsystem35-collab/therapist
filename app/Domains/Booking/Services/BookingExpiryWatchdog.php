<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Domains\Booking\Repositories\BookingRequestSweepRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Notices a stopped expiry job: a pending request still past its expiry well after the five minute
 * sweep should have closed it. A stopped scheduler or queue cannot report itself, so this is checked
 * from web traffic (the therapist's request list and the public page), at most once every five
 * minutes, and reported at most once an hour.
 */
final class BookingExpiryWatchdog
{
    /** The job runs every five minutes, so this is two missed runs and some slack. */
    public const int OVERDUE_MINUTES = 15;

    public function __construct(private readonly BookingRequestSweepRepository $sweep) {}

    public function check(): void
    {
        try {
            if (! (bool) config('booking.enabled') || ! Cache::add('booking:expiry-watchdog:checked', true, 300)) {
                return;
            }

            $overdue = $this->sweep->expiredPendingIds(CarbonImmutable::now()->subMinutes(self::OVERDUE_MINUTES), 50);

            if ($overdue === [] || ! Cache::add('booking:expiry-watchdog:reported', true, 3600)) {
                return;
            }

            SystemErrorReporter::report('booking.expiry_job_stopped', 'error', [
                'overdue_requests' => count($overdue),
                'oldest_request_id' => $overdue[0],
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
