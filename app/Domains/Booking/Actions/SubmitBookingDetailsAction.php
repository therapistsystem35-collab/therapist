<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Security\Actions\VerifyTurnstileTokenAction;
use App\Domains\Booking\DTO\BookingDetailsData;
use App\Domains\Booking\DTO\BookingDetailsResult as R;
use App\Domains\Booking\DTO\SendBookingOtpResult;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Exceptions\InvalidBookingPhoneException;
use App\Domains\Booking\Interface\IBlocklistRepository;
use App\Domains\Booking\Interface\IStrikeRepository;
use App\Domains\Booking\Interface\Services\IReturningPatientMatcher;
use App\Domains\Booking\Services\BookingOpenGate;
use App\Domains\Booking\Services\BookingOtpService;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Booking\Support\BookingFileNumber;
use App\Domains\Booking\Support\BookingPatientName;
use App\Domains\Booking\Support\BookingPhone;
use App\Domains\Booking\Support\BookingRateLimits;
use Illuminate\Validation\ValidationException;

/**
 * "Continue" on the details step of the public flow (spec 7.2 step 4). Order: honeypot, Turnstile,
 * the open gate, the phone (libphonenumber and the country allowlist). Then:
 *
 *   Returning: the file match (spec 7.2 step 4 items 2 to 5). Every miss is one answer, NO_MATCH,
 *   and counts toward the hour lock: 5 per phone hash per therapist, 10 per IP. The blocklist is
 *   checked only after a match, so it never tells a stranger that a phone exists.
 *   New: the full name. With codes on (spec 7.4) a WhatsApp code is sent through BookingOtpService.
 *
 * Nothing is created here. The submit matches the file again under the lock.
 */
final class SubmitBookingDetailsAction
{
    public function __construct(
        private readonly VerifyTurnstileTokenAction $turnstile,
        private readonly BookingOpenGate $gate,
        private readonly BookingPhoneService $phones,
        private readonly IReturningPatientMatcher $matcher,
        private readonly IBlocklistRepository $blocklist,
        private readonly IStrikeRepository $strikes,
        private readonly BookingOtpService $otps,
    ) {}

    public function execute(BookingDetailsData $data): R
    {
        if ($data->honeypot !== null && trim($data->honeypot) !== '') {
            return new R(R::HONEYPOT);
        }

        try {
            $this->turnstile->execute($data->turnstileToken, $data->ip);
        } catch (ValidationException) {
            return new R(R::TURNSTILE_FAILED);
        }

        $settings = $this->gate->openSettingsFor($data->therapistId);

        if ($settings === null) {
            return new R(R::CLOSED);
        }

        $ipHash = BookingRateLimits::ipHash($data->ip);
        $returning = $data->patientType === BookingPatientType::Returning;

        // A locked IP needs no phone to know the answer.
        if ($returning && BookingRateLimits::fileMatchIpLocked($ipHash)) {
            return new R(R::LOCKED);
        }

        try {
            $phone = $this->phones->parse($data->phone);
        } catch (InvalidBookingPhoneException $e) {
            return new R(R::INVALID_PHONE, phoneError: $e->reason);
        }

        if ($returning) {
            return $this->matchFile($data, $phone, $ipHash, (int) $settings->strike_limit);
        }

        $name = BookingPatientName::clean($data->fullName);

        if ($name === null) {
            return new R(R::INVALID_NAME, phone: $phone);
        }

        if (! (bool) config('booking.otp_enabled')) {
            return new R(R::ACCEPTED, phone: $phone, fullName: $name);
        }

        $sent = $this->otps->issue($data->therapistId, $phone, $ipHash);

        return match ($sent->status) {
            SendBookingOtpResult::SENT => new R(R::CODE_SENT, phone: $phone, fullName: $name),
            SendBookingOtpResult::BLOCKED => new R(R::BLOCKED),
            SendBookingOtpResult::RATE_LIMITED => new R(R::RATE_LIMITED, phone: $phone, fullName: $name, retryAfterSeconds: $sent->retryAfterSeconds),
            default => new R(R::CLOSED),
        };
    }

    private function matchFile(BookingDetailsData $data, BookingPhone $phone, string $ipHash, int $strikeLimit): R
    {
        $fileNumber = trim((string) $data->fileNumber);

        // An empty or overlong field is a typing error, not a guess: it does not count.
        if (BookingFileNumber::forms($fileNumber) === []) {
            return new R(R::INVALID_FILE_NUMBER, phone: $phone);
        }

        if (BookingRateLimits::fileMatchLocked($data->therapistId, $phone->hash, $ipHash)) {
            return new R(R::LOCKED, phone: $phone);
        }

        $patientId = $this->matcher->matchFile($data->therapistId, $phone->comparable, $fileNumber);

        if ($patientId === null) {
            BookingRateLimits::hitFileMatchFailure($data->therapistId, $phone->hash, $ipHash);

            return new R(BookingRateLimits::fileMatchLocked($data->therapistId, $phone->hash, $ipHash) ? R::LOCKED : R::NO_MATCH, phone: $phone);
        }

        if ($this->blocklist->isBlocked($data->therapistId, $phone->hash)
            || $this->strikes->countFor($data->therapistId, $phone->hash) >= $strikeLimit) {
            return new R(R::BLOCKED);
        }

        return new R(R::MATCHED, phone: $phone, patientId: $patientId, fileNumber: $fileNumber);
    }
}
