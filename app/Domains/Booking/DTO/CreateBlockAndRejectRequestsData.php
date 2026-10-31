<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

final readonly class CreateBlockAndRejectRequestsData
{
    /**
     * @param  list<int>  $requestIds  The waiting requests the block preview listed.
     */
    public function __construct(
        public CreateBookingBlockData $block,
        public array $requestIds,
    ) {}
}
