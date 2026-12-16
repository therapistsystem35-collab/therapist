<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

use App\Domains\Booking\Enums\BookingPatientType;

/**
 * The details step of the public flow (spec 7.2 step 4): the phone, and the booking code (returning, HUS-90)
 * or the full name (new).
 */
final readonly class BookingDetailsData
{
    public function __construct(
        /** Resolved from the link by the caller, never taken from the client. */
        public int $therapistId,
        public BookingPatientType $patientType,
        /** As typed, with the chosen country code in front. */
        public string $phone,
        /** Returning patients: the booking code as typed. Never the file number. */
        public ?string $bookingCode,
        public ?string $fullName,
        public string $turnstileToken,
        /** The hidden "website" field. Anything in it means a bot. */
        public ?string $honeypot,
        public ?string $ip,
        /** New patients: me, child, parent or other. Anything else counts as me. */
        public ?string $bookingFor = null,
        /** The name of the person booking, when the appointment is for someone else. */
        public ?string $bookerName = null,
    ) {}
}
