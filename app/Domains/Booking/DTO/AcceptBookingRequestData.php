<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

use App\Domains\Booking\Enums\BookingAcceptResolution;

final readonly class AcceptBookingRequestData
{
    public function __construct(
        public int $requestId,
        public BookingAcceptResolution $resolution = BookingAcceptResolution::Auto,
        /** Guardian relationship for CreateDependent, for example "mother". */
        public ?string $relationship = null,
        /** Only for CreateNew: the file name when the request has none (a returning request never had one). */
        public ?string $fullName = null,
    ) {}
}
