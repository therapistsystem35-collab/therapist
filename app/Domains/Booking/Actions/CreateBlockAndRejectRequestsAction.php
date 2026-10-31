<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Domains\Booking\DTO\CreateBookingBlockData;
use App\Domains\Booking\DTO\RejectBookingRequestData;
use App\Domains\Booking\DTO\RejectBookingRequestResult;
use App\Domains\Booking\Enums\BookingRejectReason;
use App\Domains\Booking\Interface\Services\IBookingLockService;
use App\Domains\Booking\Services\BookingBlockImpactService;
use App\Domains\Booking\Support\ResolvesBookingTherapist;
use Illuminate\Support\Facades\DB;

/**
 * "Reject all" on the block preview (spec 5.4.2): the block and the rejects in one transaction.
 *
 * The therapist lock comes first, like every decision path, so no request can be created for this
 * therapist until the block is in. The waiting requests are then worked out again under that lock: the
 * preview's list is never trusted, so one that arrived between the preview and the confirm is rejected
 * too, and one answered meanwhile is not there any more.
 *
 * If any reject throws, the block is rolled back with it, so the tab never says a block was added
 * while the requests it was meant to answer still wait. Nothing is sent to the patients.
 */
final class CreateBlockAndRejectRequestsAction
{
    use ResolvesBookingTherapist;

    public function __construct(
        private readonly IBookingLockService $lock,
        private readonly BookingBlockImpactService $impact,
        private readonly CreateBookingBlockAction $createBlock,
        private readonly RejectBookingRequestAction $reject,
    ) {}

    public function execute(CreateBookingBlockData $block): RejectBookingRequestResult
    {
        $therapist = $this->therapist();

        return DB::transaction(function () use ($block, $therapist): RejectBookingRequestResult {
            $this->lock->acquireForTherapist((int) $therapist->id);

            $requestIds = array_map(fn (array $request): int => (int) $request['id'], $this->impact->preview($therapist, $block)['requests']);

            $this->createBlock->execute($block);

            return $requestIds !== []
                ? $this->reject->execute(new RejectBookingRequestData($requestIds, BookingRejectReason::TimeUnavailable->value))
                : new RejectBookingRequestResult([], [], BookingRejectReason::TimeUnavailable->label());
        });
    }
}
