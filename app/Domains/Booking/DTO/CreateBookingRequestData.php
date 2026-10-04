<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestSource;

/**
 * Everything T5 sends on submit. The phone is deliberately absent: the action
 * reads the OTP verified phone itself and never trusts one from the client.
 */
final readonly class CreateBookingRequestData
{
    /**
     * @param  array<string, mixed>|null  $utm
     */
    public function __construct(
        /** Resolved from the slug by the caller, never taken from the client directly. */
        public int $therapistId,
        public int $therapistLocationId,
        /** Practice local date, Y-m-d. */
        public string $date,
        /** Practice local wall clock, H:i. */
        public string $startTime,
        public BookingPatientType $patientType,
        /** Returning only: the masked match the patient picked. */
        public ?int $patientId,
        /** New or "Someone new" only. */
        public ?string $fullName,
        public bool $consent,
        /** Random per review screen, so a double click or refresh replays. */
        public string $idempotencyKey,
        public string $turnstileToken,
        /** The hidden "website" field. Anything in it means a bot. */
        public ?string $honeypot,
        public ?string $ip,
        public ?array $utm = null,
        /** Raw optional intake (spec 7.2 step 6). Cleaned by BookingIntake::sanitize() inside the action. */
        public ?array $intake = null,
        /** The portal passes PatientPortal. Everything else is the public link. */
        public BookingRequestSource $source = BookingRequestSource::PublicLink,
        /** The patient's language, en or ar. Every message about the request uses it. */
        public string $locale = 'en',
    ) {}
}
