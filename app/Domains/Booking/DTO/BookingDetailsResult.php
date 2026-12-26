<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

use App\Domains\Booking\Support\BookingPhone;

/**
 * What the details step answers (spec 7.2 step 4). NO_MATCH is one answer for every reason a file
 * did not match, and LOCKED shows the same message with only "Continue as a new patient" left.
 */
final readonly class BookingDetailsResult
{
    /** Returning: phone and booking code match an account with a file of this therapist. */
    public const string MATCHED = 'matched';

    /** New: name and phone accepted, no code needed. */
    public const string ACCEPTED = 'accepted';

    /** New, with codes on: a code went out on WhatsApp. */
    public const string CODE_SENT = 'code_sent';

    public const string NO_MATCH = 'no_match';

    /** The returning patient option is locked for the hour, for this phone or this IP. */
    public const string LOCKED = 'locked';

    public const string BLOCKED = 'blocked';

    public const string CLOSED = 'closed';

    public const string INVALID_PHONE = 'invalid_phone';

    /** The booking code field was empty or too long: a typing error, not counted as a miss. */
    public const string INVALID_BOOKING_CODE = 'invalid_booking_code';

    public const string INVALID_NAME = 'invalid_name';

    public const string INVALID_BOOKER = 'invalid_booker';

    public const string TURNSTILE_FAILED = 'turnstile_failed';

    /** Codes on: too many codes asked for. */
    public const string RATE_LIMITED = 'rate_limited';

    /** The phone already has a request waiting (spec 7.3), told before the patient goes on. */
    public const string PENDING_LIMIT = 'pending_limit';

    /** The phone has the most upcoming online bookings allowed (spec 7.3). */
    public const string UPCOMING_LIMIT = 'upcoming_limit';

    /** A bot filled the hidden field. Nothing was looked up or stored. */
    public const string HONEYPOT = 'honeypot';

    public function __construct(
        public string $status,
        public ?BookingPhone $phone = null,
        public ?int $patientId = null,
        /** The account that matched (phone and code), for the session. */
        public ?int $accountId = null,
        /** Fingerprint of that account's stored code hash, kept in the session for the submit re-check. */
        public ?string $fingerprint = null,
        /** The reachable files of this therapist, first names only: [{id, firstName}]. */
        public array $files = [],
        public ?string $fullName = null,
        /** InvalidBookingPhoneException reason when the phone was refused. */
        public ?string $phoneError = null,
        public int $retryAfterSeconds = 0,
    ) {}
}
