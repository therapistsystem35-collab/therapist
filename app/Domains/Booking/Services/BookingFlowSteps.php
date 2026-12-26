<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\DTO\BookingFlowContext;
use App\Domains\Booking\Enums\BookingPatientType;

/**
 * The order of the public flow (spec 7.1): landing, location, time, details, code, review. Which step a
 * visit resumes at is the first one that still lacks something.
 */
final class BookingFlowSteps
{
    public function __construct(private readonly BookingOtpService $otps) {}

    /**
     * The first step that still lacks something, or 'review' when everything is there.
     */
    public function resume(BookingFlowContext $flow): string
    {
        $state = $flow->state;

        if ($state->patientType() === null) {
            return 'landing';
        }

        if ($flow->location === null) {
            return 'location';
        }

        if ($state->date() === null || $state->time() === null) {
            return 'time';
        }

        $returning = $state->patientType() === BookingPatientType::Returning;

        if ($state->phone() === null
            || ($returning && $state->codeMatch() === null)
            || (! $returning && $state->fullName() === null)) {
            return 'details';
        }

        if ($returning && $state->patientId() === null) {
            return 'patient';
        }

        if ($this->needsCode($flow)) {
            return 'code';
        }

        return 'review';
    }

    /**
     * Codes are asked for from a new patient with booking.otp_enabled on. A returning patient matched the
     * phone and file number instead.
     */
    private function needsCode(BookingFlowContext $flow): bool
    {
        if (! (bool) config('booking.otp_enabled') || $flow->state->patientType() === BookingPatientType::Returning) {
            return false;
        }

        $verified = $this->otps->verifiedPhone($flow->therapistId);

        return $verified === null || $verified->phoneHash !== $flow->state->phone()?->phoneHash;
    }
}
