<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Jobs\SendBookingTimeProposalJob;
use App\Domains\Booking\Models\BookingRequest;
use Carbon\CarbonImmutable;

/**
 * Sends the proposals whose delayed job was lost (a worker down, a queue flushed): a time_proposed request whose
 * `proposal_dispatch_at` is overdue by more than `booking.proposal_send_catchup_minutes` gets the same send job
 * again, for its current version. The send itself is idempotent per version, so a sweep that overlaps the real job,
 * or runs twice, still sends once.
 */
final class CatchUpOverdueTimeProposalsAction
{
    private const int BATCH = 200;

    /** @return int how many sends were queued */
    public function execute(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $cutoff = $now->subMinutes(max(0, (int) config('booking.proposal_send_catchup_minutes', 2)));
        $queued = 0;

        $overdue = BookingRequest::query()
            ->where('status', BookingRequestStatus::TimeProposed)
            ->whereNotNull('proposal_dispatch_at')
            ->where('proposal_dispatch_at', '<', $cutoff)
            ->orderBy('proposal_dispatch_at')
            ->limit(self::BATCH)
            ->get(['id', 'proposal_version']);

        foreach ($overdue as $request) {
            SendBookingTimeProposalJob::dispatch((int) $request->id, (int) $request->proposal_version);
            $queued++;
        }

        return $queued;
    }
}
