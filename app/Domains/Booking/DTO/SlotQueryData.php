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
         * The re-check of a request that already waited for the therapist (spec 11.1.3). The patient met
         * the rules about when a request may be made at the time they asked, so the re-check skips them:
         * the minimum notice (the time the therapist took to answer must not close the slot), the end of
         * the booking horizon (shrinking it later does not void what was already asked for), the start
         * time spacing (the exact start asked for is tested, on or off today's step grid) and the
         * "booking enabled" switch (a request made while booking was on stays actionable after it is
         * turned off, edge 11, spec 18). Everything about the therapist's time today still applies:
         * working hours, the buffer around sessions, blocks, other locations, capacity, the daily cap,
         * the location being offered and the subscription lockout.
         */
        public bool $isRecheck = false,
        /**
         * The session length to test, in minutes. Null takes the current setting for the patient type.
         * A re-check passes the length snapshotted on the request (spec 6.2.3), so a later setting change
         * never sizes the slot differently from the appointment the accept books.
         */
        public ?int $durationMin = null,
        /** An appointment being moved by its patient does not stand in its own way, nor count against the daily limit. */
        public ?int $excludeAppointmentId = null,
    ) {}

    public function withDate(string $date): self
    {
        return new self($this->therapistId, $this->therapistLocationId, $date, $this->patientType, $this->excludeBookingRequestId, $this->isRecheck, $this->durationMin, $this->excludeAppointmentId);
    }
}
