<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

final readonly class RejectBookingRequestData
{
    /**
     * @param  list<int>  $requestIds  One for a single reject, several for bulk reject.
     * @param  string  $reasonCode  One of BookingRejectReason values.
     * @param  string|null  $otherText  Only for the "other" reason, max 200 characters.
     */
    public function __construct(
        public array $requestIds,
        public string $reasonCode,
        public ?string $otherText = null,
    ) {}
}
