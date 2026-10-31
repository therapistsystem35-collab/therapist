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
        /** @var list<int> The skipped ones that had run out: they expired, nothing was rejected. */
        public array $expiredIds = [],
    ) {}
}
