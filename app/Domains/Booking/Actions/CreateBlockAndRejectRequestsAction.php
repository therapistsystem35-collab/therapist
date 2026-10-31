<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Domains\Booking\DTO\CreateBlockAndRejectRequestsData;
use App\Domains\Booking\DTO\RejectBookingRequestData;
use App\Domains\Booking\DTO\RejectBookingRequestResult;
use App\Domains\Booking\Enums\BookingRejectReason;
use Illuminate\Support\Facades\DB;

/**
 * "Reject all" on the block preview (spec 5.4.2): the block and the rejects in one transaction.
 *
 * If any reject throws, the block is rolled back with it, so the tab never says a block was added
 * while the requests it was meant to answer still wait. A request answered meanwhile is skipped, not a
 * failure (spec 11.3). Nothing is sent to the patients.
 */
final class CreateBlockAndRejectRequestsAction
{
    public function __construct(
        private readonly CreateBookingBlockAction $createBlock,
        private readonly RejectBookingRequestAction $reject,
    ) {}

    public function execute(CreateBlockAndRejectRequestsData $data): RejectBookingRequestResult
    {
        return DB::transaction(function () use ($data): RejectBookingRequestResult {
            $this->createBlock->execute($data->block);

            return $data->requestIds !== []
                ? $this->reject->execute(new RejectBookingRequestData($data->requestIds, BookingRejectReason::TimeUnavailable->value))
                : new RejectBookingRequestResult([], [], BookingRejectReason::TimeUnavailable->label());
        });
    }
}
