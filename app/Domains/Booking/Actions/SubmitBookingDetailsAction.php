<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Security\Actions\VerifyTurnstileTokenAction;
use App\Domains\Booking\DTO\BookingDetailsData;
use App\Domains\Booking\DTO\BookingDetailsResult as R;
use App\Domains\Booking\DTO\SendBookingOtpResult;
use App\Domains\Booking\Enums\BookingForWhom;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Exceptions\InvalidBookingPhoneException;
use App\Domains\Booking\Services\BookingOpenState;
use App\Domains\Booking\Services\BookingOtpService;
use App\Domains\Booking\Services\BookingPhoneLimits;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Booking\Services\BookingPhoneStanding;
use App\Domains\Booking\Services\ReturningPatientMatcher;
use App\Domains\Booking\Support\BookingCodeInput;
use App\Domains\Booking\Support\BookingPatientName;
use App\Domains\Booking\Support\BookingPhone;
use App\Domains\Booking\Support\BookingRateLimits;
use Illuminate\Validation\ValidationException;

/**
 * "Continue" on the details step of the public flow (spec 7.2 step 4). Order: honeypot, Turnstile,
 * the open gate, the phone (libphonenumber and the country allowlist). Then:
 *
 *   Returning: the file match by phone and booking code (spec 7.2 step 4 items 2 to 5, HUS-90; the file
 *   number is not accepted). Every miss is one answer, NO_MATCH,
 *   and counts toward the hour lock: 5 per phone hash per therapist, 10 per IP. The strike limit is
 *   checked only after a match, so it never tells a stranger that a phone exists.
 *   A match needs no code: the booking is confirmed directly at submit.
 *   New: the full name. With codes on (spec 7.4) a WhatsApp code is sent through BookingOtpService.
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
        private readonly BookingOpenState $openState,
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

        $settings = $this->openState->openSettings($data->therapistId);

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
            $matched = $this->matchCode($data, $phone, $ipHash);

            if ($matched->status !== R::MATCHED) {
                return $matched;
            }

            // With several files behind the phone the patient picks one first, and the limit is told for that file.
            $limit = $matched->patientId !== null
                ? $this->limited($data->therapistId, $phone, (int) $settings->max_upcoming_per_phone, direct: true, patientId: $matched->patientId)
                : null;

            if ($limit !== null) {
                return $limit;
            }

            // Phone and booking code are the proof: no WhatsApp code, the review comes next.
            return $matched;
        }

        $name = BookingPatientName::clean($data->fullName);

        if ($name === null) {
            return new R(R::INVALID_NAME, phone: $phone);
        }

        $for = BookingForWhom::tryFrom((string) $data->bookingFor) ?? BookingForWhom::Me;

        if ($for !== BookingForWhom::Me && BookingPatientName::clean($data->bookerName) === null) {
            return new R(R::INVALID_BOOKER, phone: $phone);
        }

        // No limit or strike answer here: nothing has proven this phone yet. With codes off the submit
        // answers them under the lock, where they give nothing away (spec 15.4 item 1). With codes on every
        // phone gets a code, and the code step answers them once it is proved.
        // A phone this visit already proved (Back from the review, a name fixed) gets no second code: the
        // review comes next and the submit still answers blocks and limits under the lock (HUS-170).
        if (! (bool) config('booking.otp_enabled') || $this->otps->verifiedPhone($data->therapistId)?->phoneHash === $phone->hash) {
            return new R(R::ACCEPTED, phone: $phone, fullName: $name);
        }

        $sent = $this->otps->issue($data->therapistId, $phone, $ipHash);

        return match ($sent->status) {
            SendBookingOtpResult::SENT => new R(R::CODE_SENT, phone: $phone, fullName: $name),
            SendBookingOtpResult::RATE_LIMITED => new R(R::RATE_LIMITED, phone: $phone, fullName: $name, retryAfterSeconds: $sent->retryAfterSeconds),
            default => new R(R::CLOSED),
        };
    }

    private function limited(int $therapistId, BookingPhone $phone, int $maxUpcoming, bool $direct, ?int $patientId = null): ?R
    {
        $limit = $this->limits->reached($therapistId, $phone->hash, $maxUpcoming, $direct, $patientId);

        return $limit !== null ? new R($limit, phone: $phone) : null;
    }

    private function matchCode(BookingDetailsData $data, BookingPhone $phone, string $ipHash): R
    {
        $code = BookingCodeInput::normalize((string) $data->bookingCode);

        // An empty or overlong field is a typing error, not a guess: it does not count.
        if ($code === '') {
            return new R(R::INVALID_BOOKING_CODE, phone: $phone);
        }

        if (BookingRateLimits::fileMatchLocked($phone->hash, $ipHash)) {
            return new R(R::LOCKED, phone: $phone);
        }

        $match = $this->matcher->matchAccount($data->therapistId, $phone->comparable, $code);

        if ($match === null) {
            BookingRateLimits::hitFileMatchFailure($phone->hash, $ipHash);

            return new R(BookingRateLimits::fileMatchLocked($phone->hash, $ipHash) ? R::LOCKED : R::NO_MATCH, phone: $phone);
        }

        // The strike limit and the therapist's blocklist answer alike, only after a match.
        if ($this->standing->refused($data->therapistId, $phone->hash)) {
            return new R(R::BLOCKED);
        }

        // One reachable file: the booking is for it. More: the patient picks on the next screen.
        return new R(
            R::MATCHED,
            phone: $phone,
            patientId: count($match['files']) === 1 ? $match['files'][0]['id'] : null,
            accountId: $match['accountId'],
            fingerprint: $match['fingerprint'],
            files: $match['files'],
        );
    }
}
