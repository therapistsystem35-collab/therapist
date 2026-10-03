<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Security\Actions\VerifyTurnstileTokenAction;
use App\Domains\Booking\DTO\SendBookingOtpData;
use App\Domains\Booking\DTO\SendBookingOtpResult;
use App\Domains\Booking\Exceptions\InvalidBookingPhoneException;
use App\Domains\Booking\Services\BookingOtpService;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Booking\Support\BookingRateLimits;
use Illuminate\Validation\ValidationException;

/**
 * "Send code" on the public booking page (spec 7.2 step 4). Order: honeypot,
 * Turnstile, phone, then BookingOtpService::issue() for the rest. Nothing on
 * this path looks up whether the phone belongs to an existing user.
 */
final class SendBookingOtpAction
{
    public function __construct(
        private readonly VerifyTurnstileTokenAction $turnstile,
        private readonly BookingPhoneService $phones,
        private readonly BookingOtpService $otps,
    ) {}

    public function execute(SendBookingOtpData $data): SendBookingOtpResult
    {
        // A bot filled the hidden field: look successful, do nothing.
        if ($data->honeypot !== null && trim($data->honeypot) !== '') {
            return SendBookingOtpResult::sent();
        }

        try {
            $this->turnstile->execute($data->turnstileToken, $data->ip);
        } catch (ValidationException) {
            return new SendBookingOtpResult(SendBookingOtpResult::TURNSTILE_FAILED);
        }

        try {
            $phone = $this->phones->parse($data->phone);
        } catch (InvalidBookingPhoneException $e) {
            return new SendBookingOtpResult(SendBookingOtpResult::INVALID_PHONE, phoneError: $e->reason);
        }

        return $this->otps->issue($data->therapistId, $phone, BookingRateLimits::ipHash($data->ip));
    }
}
