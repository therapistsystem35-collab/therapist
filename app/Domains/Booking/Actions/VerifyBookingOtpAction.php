<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Domains\Booking\DTO\VerifyBookingOtpResult;
use App\Domains\Booking\Exceptions\InvalidBookingPhoneException;
use App\Domains\Booking\Services\BookingOtpService;
use App\Domains\Booking\Services\BookingPhoneService;

/**
 * "Verify" on the public booking page. On success the phone is remembered in
 * the session for this therapist (BookingOtpService::verifiedPhone()).
 */
final class VerifyBookingOtpAction
{
    public function __construct(
        private readonly BookingPhoneService $phones,
        private readonly BookingOtpService $otps,
    ) {}

    public function execute(int $therapistId, string $phone, string $code): VerifyBookingOtpResult
    {
        try {
            $parsed = $this->phones->parse($phone);
        } catch (InvalidBookingPhoneException) {
            return new VerifyBookingOtpResult(VerifyBookingOtpResult::EXPIRED_OR_MISSING);
        }

        return $this->otps->verify($therapistId, $parsed, $code);
    }
}
