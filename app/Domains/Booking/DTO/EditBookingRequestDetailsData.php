<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

final readonly class EditBookingRequestDetailsData
{
    public function __construct(
        public int $requestId,
        public string $fullName,
        public string $bookingFor,
        public ?string $guardianName = null,
        public ?string $date = null,
        public ?string $time = null,
    ) {}
}
