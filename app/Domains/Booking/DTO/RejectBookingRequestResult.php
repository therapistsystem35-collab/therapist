<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

final readonly class RejectBookingRequestResult
{
    public function __construct(
        /** @var list<int> */
        public array $rejectedIds,
        /** Requests that were not pending any more, or not the therapist's. */
        public array $skippedIds,
        public string $reason,
    ) {}
}
