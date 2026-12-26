<?php

declare(strict_types=1);

namespace App\Domains\Booking\Interface\Services;

use App\Domains\Booking\DTO\BookingSendDecision;
use App\Domains\Booking\Models\BookingRequest;
use Carbon\CarbonImmutable;

/**
 * The cost and spam rules for the booking WhatsApp templates (never the verification code):
 * a stopped number, per number per hour, per therapist per day, and a send rate.
 */
interface IBookingSendGuard
{
    /**
     * Whether the message may go now. A send is counted against the send rate here; call recordSent() once it is out.
     * A hold that would end after $deadline becomes a suppression (SUPPRESSED_HOLD_EXPIRED).
     */
    public function decide(BookingRequest $request, string $phone, CarbonImmutable $deadline): BookingSendDecision;

    /** A booking template reached Meta: counts it for the number and the therapist. */
    public function recordSent(BookingRequest $request, string $phone): void;

    /** Meta refused the number for good: no more booking sends to it for this request. */
    public function blockPhone(BookingRequest $request, ?string $code): void;

    /** Writes a held, merged or suppressed message to the WhatsApp log with its reason. Once per request, template and reason. */
    public function logNotSent(BookingRequest $request, string $templateKey, string $reason, string $phone): void;
}
