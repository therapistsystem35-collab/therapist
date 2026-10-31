<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Domains\Booking\DTO\CreateBookingRequestResult;
use App\Domains\Booking\DTO\VerifyBookingOtpResult;
use App\Domains\Booking\Exceptions\InvalidBookingPhoneException;
use App\Domains\Booking\Interface\IStrikeRepository;
use App\Domains\Booking\Services\BookingOpenGate;
use App\Domains\Booking\Services\BookingOtpService;
use App\Domains\Booking\Services\BookingPhoneLimits;
use App\Domains\Booking\Services\BookingPhoneService;

/**
 * "Verify" on the public booking page. On success the phone is remembered in
 * the session for this therapist (BookingOtpService::verifiedPhone()).
 *
 * The code proved the number, so this is the first moment its own answers can be
 * told without telling a stranger (spec 15.4 item 1.4): the strike limit, then the
 * pending and upcoming limits. The submit checks them again under the lock.
 */
final class VerifyBookingOtpAction
{
    public function __construct(
        private readonly BookingPhoneService $phones,
        private readonly BookingOtpService $otps,
        private readonly BookingOpenGate $gate,
        private readonly IStrikeRepository $strikes,
        private readonly BookingPhoneLimits $limits,
    ) {}

    public function execute(int $therapistId, string $phone, string $code): VerifyBookingOtpResult
    {
        try {
            $parsed = $this->phones->parse($phone);
        } catch (InvalidBookingPhoneException) {
            return new VerifyBookingOtpResult(VerifyBookingOtpResult::EXPIRED_OR_MISSING);
        }

        $result = $this->otps->verify($therapistId, $parsed, $code);
        $settings = $result->isVerified() ? $this->gate->openSettingsFor($therapistId) : null;

        // Closed meanwhile: the next step says so.
        if ($settings === null) {
            return $result;
        }

        $refusal = $this->strikes->countFor($therapistId, $parsed->hash) >= (int) $settings->strike_limit
            ? CreateBookingRequestResult::BLOCKED
            : $this->limits->reached($therapistId, $parsed->hash, (int) $settings->max_upcoming_per_phone, direct: false);

        return $refusal !== null ? new VerifyBookingOtpResult(VerifyBookingOtpResult::VERIFIED, refusal: $refusal) : $result;
    }
}
