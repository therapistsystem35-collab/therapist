<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

use App\Domains\Booking\Enums\BookingPatientType;

final readonly class SlotQueryData
{
    public function __construct(
        public int $therapistId,
        public int $therapistLocationId,
        /** Practice local date, Y-m-d. */
        public string $date,
        public BookingPatientType $patientType,
        /** A request re-checking its own slot ignores its own hold (spec 11.1.3). */
        public ?int $excludeBookingRequestId = null,
    ) {}

    public function withDate(string $date): self
    {
        return new self($this->therapistId, $this->therapistLocationId, $date, $this->patientType, $this->excludeBookingRequestId);
    }
}
