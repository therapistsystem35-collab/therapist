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
        /**
         * The re-check of a request that already waited for the therapist (spec 11.1.3). It runs without the
         * minimum notice rule, because the patient met it when they asked and the time the therapist took
         * to answer must not close the slot, and without the "booking enabled" switch, because a request
         * made while booking was on stays actionable after it is turned off (edge 11, spec 18). Every
         * other rule applies, including the subscription lockout.
         */
        public bool $isRecheck = false,
    ) {}

    public function withDate(string $date): self
    {
        return new self($this->therapistId, $this->therapistLocationId, $date, $this->patientType, $this->excludeBookingRequestId, $this->isRecheck);
    }
}
