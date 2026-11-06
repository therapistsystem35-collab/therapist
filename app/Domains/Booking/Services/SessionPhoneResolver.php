<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\Support\BookingFlowState;
use App\Domains\Booking\Support\SessionPhone;

/**
 * Where the submit reads the patient's phone from. The default reads the patient's session. A seam so
 * a process without an HTTP session (the concurrency test workers) can supply one, while normal runs
 * keep the real session. The phone never comes from the submitted form.
 *
 * The phone from the details step. With codes on (spec 7.4) it counts as verified when the same
 * number passed a code in this session.
 */
final class SessionPhoneResolver
{
    public function __construct(private readonly BookingOtpService $otps) {}

    public function resolve(int $therapistId): ?SessionPhone
    {
        $phone = BookingFlowState::for($therapistId)->phone();

        if ($phone === null || ! (bool) config('booking.otp_enabled')) {
            return $phone;
        }

        $verified = $this->otps->verifiedPhone($therapistId);

        return $verified !== null && hash_equals($verified->phoneHash, $phone->phoneHash) ? $verified : $phone;
    }
}
