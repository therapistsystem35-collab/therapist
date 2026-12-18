<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestSource;

/**
 * Everything the review screen sends on submit. The phone is deliberately absent:
 * the action reads the session phone itself and never trusts one from the client.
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
        /** Portal: the viewer's visible patient. Public link: the file chosen from the matched files (session), re-checked under the lock. */
        public ?int $patientId,
        /** New patients only. */
        public ?string $fullName,
        public bool $consent,
        /** Random per review screen, so a double click or refresh replays. */
        public string $idempotencyKey,
        public string $turnstileToken,
        /** The hidden "website" field. Anything in it means a bot. */
        public ?string $honeypot,
        public ?string $ip,
        public ?array $utm = null,
        /** Direct callers only, returning: the typed booking code, matched by phone under the lock. The public flow sends the fingerprint instead. */
        public ?string $bookingCode = null,
        /** The portal passes PatientPortal. Everything else is the public link. */
        public BookingRequestSource $source = BookingRequestSource::PublicLink,
        /** The patient's language, en or ar. The therapist's WhatsApp prefill text uses it. */
        public string $locale = 'en',
        /** Where the visit came from: whatsapp, instagram, qr or direct (v1.8). Null from the portal. */
        public ?string $src = null,
        /** HMAC of the visitor who sent a public link request. Null from the portal. */
        public ?string $visitorHash = null,
        /** New patients: who the appointment is for. A hint for the therapist. */
        public ?string $bookingFor = null,
        /** The name of the person booking, when it is for someone else. */
        public ?string $bookerName = null,
        /** Public link, returning only: fingerprint of the matched account code (never the code), from the session. */
        public ?string $bookingCodeFingerprint = null,
    ) {}
}
