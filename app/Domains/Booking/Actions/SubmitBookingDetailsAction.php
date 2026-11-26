<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Security\Actions\VerifyTurnstileTokenAction;
use App\Domains\Booking\DTO\BookingDetailsData;
use App\Domains\Booking\DTO\BookingDetailsResult as R;
use App\Domains\Booking\DTO\SendBookingOtpResult;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Exceptions\InvalidBookingPhoneException;
use App\Domains\Booking\Services\BookingOpenGate;
use App\Domains\Booking\Services\BookingOtpService;
use App\Domains\Booking\Services\BookingPhoneLimits;
use App\Domains\Booking\Services\BookingPhoneStanding;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Booking\Services\ReturningPatientMatcher;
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
 *   and counts toward the hour lock: 5 per phone hash per therapist, 10 per IP. The strike limit is
 *   checked only after a match, so it never tells a stranger that a phone exists.
 *   New: the full name. With codes on (spec 7.4) a WhatsApp code is sent through BookingOtpService. Since v1.8
 *   a matched returning patient gets a code too; the booking is confirmed directly only after it.
 *
 * The per phone limits (BookingPhoneLimits) and the strike limit are told here only once the phone is
 * proven, after a file match. A new patient's number is proven by nothing with codes off (the submit
 * answers them, disguised) and only by the code with codes on (VerifyBookingOtpAction answers them).
 *
 * Nothing is created here. The submit matches the file again under the lock.
 */
final class SubmitBookingDetailsAction
{
    public function __construct(
        private readonly VerifyTurnstileTokenAction $turnstile,
        private readonly BookingOpenGate $gate,
        private readonly BookingPhoneService $phones,
        private readonly ReturningPatientMatcher $matcher,
        private readonly BookingPhoneStanding $standing,
        private readonly BookingOtpService $otps,
        private readonly BookingPhoneLimits $limits,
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
            $matched = $this->matchFile($data, $phone, $ipHash, (int) $settings->strike_limit);

            if ($matched->status !== R::MATCHED) {
                return $matched;
            }

            $limit = $this->limited($data->therapistId, $phone, (int) $settings->max_upcoming_per_phone, direct: true);

            if ($limit !== null) {
                return $limit;
            }

            // v1.8: with codes on, a matched returning patient proves the phone with a code too, and only
            // then is the booking confirmed directly. With codes off nothing proves it and the submit
            // sends the request to the therapist as pending.
            if (! (bool) config('booking.otp_enabled')) {
                return $matched;
            }

            $sent = $this->otps->issue($data->therapistId, $phone, $ipHash);

            return match ($sent->status) {
                SendBookingOtpResult::SENT => new R(R::CODE_SENT, phone: $phone, patientId: $matched->patientId, fileNumber: $matched->fileNumber),
                SendBookingOtpResult::RATE_LIMITED => new R(R::RATE_LIMITED, phone: $phone, retryAfterSeconds: $sent->retryAfterSeconds),
                default => new R(R::CLOSED),
            };
        }

        $name = BookingPatientName::clean($data->fullName);

        if ($name === null) {
            return new R(R::INVALID_NAME, phone: $phone);
        }

        // No limit or strike answer here: nothing has proven this phone yet. With codes off the submit
        // answers them under the lock, where they give nothing away (spec 15.4 item 1). With codes on every
        // phone gets a code, and the code step answers them once it is proved.
        if (! (bool) config('booking.otp_enabled')) {
            return new R(R::ACCEPTED, phone: $phone, fullName: $name);
        }

        $sent = $this->otps->issue($data->therapistId, $phone, $ipHash);

        return match ($sent->status) {
            SendBookingOtpResult::SENT => new R(R::CODE_SENT, phone: $phone, fullName: $name),
            SendBookingOtpResult::RATE_LIMITED => new R(R::RATE_LIMITED, phone: $phone, fullName: $name, retryAfterSeconds: $sent->retryAfterSeconds),
            default => new R(R::CLOSED),
        };
    }

    private function limited(int $therapistId, BookingPhone $phone, int $maxUpcoming, bool $direct): ?R
    {
        $limit = $this->limits->reached($therapistId, $phone->hash, $maxUpcoming, $direct);

        return $limit !== null ? new R($limit, phone: $phone) : null;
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

        // The strike limit and the therapist's blocklist answer alike, only after a match.
        if ($this->standing->refused($data->therapistId, $phone->hash, $strikeLimit)) {
            return new R(R::BLOCKED);
        }

        return new R(R::MATCHED, phone: $phone, patientId: $patientId, fileNumber: $fileNumber);
    }
}
