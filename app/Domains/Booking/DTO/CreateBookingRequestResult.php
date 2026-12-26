<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

use App\Domains\Booking\Models\BookingRequest;

/**
 * What the public controller maps to a screen. Every outcome has a next step for the patient.
 *
 * Enumeration (spec 15.4.1): no outcome or timing depends on whether the phone
 * belongs to an existing user. CLOSED covers every reason a page is closed,
 * SLOT_UNAVAILABLE hides why a slot failed, BLOCKED covers the strike limit,
 * and FILE_NOT_FOUND covers every reason a file did not match. A new patient on a phone that
 * already has a file gets PENDING like any other: the file shows on the therapist's request only.
 */
final readonly class CreateBookingRequestResult
{
    /** Direct confirm: appointment created, request accepted. Carries the plain token. */
    public const string CONFIRMED = 'confirmed';

    /** Pending request for the therapist. Holds a place only when its phone passed a code. */
    public const string PENDING = 'pending';

    /** Returning: the file did not match under the lock (edge 43). Counted as a failed match. */
    public const string FILE_NOT_FOUND = 'file_not_found';

    /** Same idempotency key as an earlier submit. Carries that request's token again, derived from its uuid. */
    public const string REPLAYED = 'replayed';

    public const string SLOT_UNAVAILABLE = 'slot_unavailable';

    /** The patient already has an appointment that overlaps this time. Only said after the patient is proven. */
    public const string PATIENT_BUSY = 'patient_busy';

    public const string CLOSED = 'closed';

    public const string BLOCKED = 'blocked';

    public const string NOT_VERIFIED = 'not_verified';

    public const string PENDING_LIMIT = 'pending_limit';

    public const string UPCOMING_LIMIT = 'upcoming_limit';

    public const string LINK_PAUSED = 'link_paused';

    public const string RATE_LIMITED = 'rate_limited';

    public const string TURNSTILE_FAILED = 'turnstile_failed';

    /**
     * A new patient on an unproven phone that already has a request waiting (spec 15.4 item 1, edge 55).
     * The controller renders the screen of a real pending request with a decoy link. Nothing was created.
     */
    public const string ALREADY_PENDING = 'already_pending';

    /**
     * A new patient on an unproven phone that reached the created per phone limit (`submit_per_phone_per_day`).
     * Told as RATE_LIMITED it would say the number booked that often today, so the controller renders the
     * same screen as ALREADY_PENDING. Nothing was created.
     */
    public const string DAILY_LIMIT_DISGUISED = 'daily_limit_disguised';

    /** A bot filled the hidden field. The controller renders the same screen as ALREADY_PENDING. */
    public const string HONEYPOT = 'honeypot';

    public const string INVALID_INPUT = 'invalid_input';

    /**
     * @param  list<SlotData>  $nextSlots
     * @param  array<string, list<string>>  $errors
     */
    public function __construct(
        public string $status,
        public ?BookingRequest $request = null,
        /** The manage link secret, never stored: on CONFIRMED, PENDING and REPLAYED (the same request's link again). Never on a decoy outcome. */
        public ?string $plainToken = null,
        public array $nextSlots = [],
        public int $retryAfterSeconds = 0,
        public array $errors = [],
        public ?int $appointmentId = null,
        /** On SLOT_UNAVAILABLE: why (AvailabilityDiagnostics::REFUSAL_*), so the patient is not told "just taken" for a time that never could be booked. */
        public ?string $reason = null,
    ) {}

    public function created(): bool
    {
        return in_array($this->status, [self::CONFIRMED, self::PENDING], true);
    }
}
