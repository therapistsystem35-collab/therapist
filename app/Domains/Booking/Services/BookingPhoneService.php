<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\Exceptions\InvalidBookingPhoneException;
use App\Domains\Booking\Support\BookingPhone;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Users\Support\PhoneNumberRules;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberType;
use libphonenumber\PhoneNumberUtil;
use RuntimeException;

/**
 * Phone handling at the booking boundary only (spec 15.4, decision 8).
 * libphonenumber validates; PhoneE164Normalizer::comparable() stays the one
 * canonical lookup form, so booking matches users.phone_normalized exactly.
 */
final class BookingPhoneService
{
    /** WhatsApp cannot reach a landline. */
    private const array ACCEPTED_TYPES = [PhoneNumberType::MOBILE, PhoneNumberType::FIXED_LINE_OR_MOBILE];

    public function __construct(private readonly PhoneE164Normalizer $normalizer) {}

    /**
     * Mobiles by the project's own Lebanese rules, on the comparable form
     * (8 digit local, or 0 + 7 digit for 03). Used only when libphonenumber
     * rejects a Lebanese number its metadata does not know yet.
     */
    private const string LEBANON_MOBILE_COMPARABLE = '/^(?:(?:7[01689]|81)\d{6}|03\d{6})$/';

    /** Lebanese landline area codes 01 and 04 to 09 (comparable form). */
    private const string LEBANON_LANDLINE_COMPARABLE = '/^0[14-9]\d{6}$/';

    /**
     * @throws InvalidBookingPhoneException
     */
    public function parse(string $raw, string $defaultRegion = 'LB'): BookingPhone
    {
        try {
            return $this->parseWithLibphonenumber($raw, $defaultRegion);
        } catch (InvalidBookingPhoneException $e) {
            if ($e->reason === InvalidBookingPhoneException::COUNTRY_NOT_ALLOWED) {
                throw $e;
            }

            $override = $this->lebaneseMobileOverride($raw, $defaultRegion);

            if ($override !== null) {
                return $override;
            }

            // A Lebanese landline shape gets the "use a mobile" reason even when
            // libphonenumber calls the number itself invalid.
            if ($this->isLebaneseInput($raw, $defaultRegion)
                && preg_match(self::LEBANON_LANDLINE_COMPARABLE, $this->normalizer->comparable($raw)) === 1) {
                throw new InvalidBookingPhoneException(InvalidBookingPhoneException::NOT_MOBILE);
            }

            throw $e;
        }
    }

    /**
     * @throws InvalidBookingPhoneException
     */
    private function parseWithLibphonenumber(string $raw, string $defaultRegion): BookingPhone
    {
        $util = PhoneNumberUtil::getInstance();

        try {
            $number = $util->parse(trim($raw), $defaultRegion);
        } catch (NumberParseException) {
            throw new InvalidBookingPhoneException(InvalidBookingPhoneException::INVALID);
        }

        if (! $util->isValidNumber($number)) {
            throw new InvalidBookingPhoneException(InvalidBookingPhoneException::INVALID);
        }

        $region = (string) $util->getRegionCodeForNumber($number);

        if (! $this->isAllowedRegion($region)) {
            throw new InvalidBookingPhoneException(InvalidBookingPhoneException::COUNTRY_NOT_ALLOWED);
        }

        if (! in_array($util->getNumberType($number), self::ACCEPTED_TYPES, true)) {
            throw new InvalidBookingPhoneException(InvalidBookingPhoneException::NOT_MOBILE);
        }

        return $this->build($util->format($number, PhoneNumberFormat::E164), $region);
    }

    /**
     * Lebanon only: libphonenumber's metadata lags real allocations (it
     * rejects most of the 78 range, for example). A number that matches the
     * project's Lebanese mobile rules is accepted with the same E.164,
     * comparable and hash it would otherwise get. Landlines never match.
     */
    private function lebaneseMobileOverride(string $raw, string $defaultRegion): ?BookingPhone
    {
        if (! $this->isLebaneseInput($raw, $defaultRegion)) {
            return null;
        }

        $comparable = $this->normalizer->comparable($raw);

        if (preg_match(self::LEBANON_MOBILE_COMPARABLE, $comparable) !== 1) {
            return null;
        }

        $e164 = '+'.PhoneNumberRules::LEBANON_DIAL.ltrim($comparable, '0');

        return $this->normalizer->comparable($e164) === $comparable ? $this->build($e164, 'LB') : null;
    }

    /**
     * @throws InvalidBookingPhoneException
     */
    private function build(string $e164, string $region): BookingPhone
    {
        $comparable = $this->normalizer->comparable($e164);

        if ($comparable === '') {
            throw new InvalidBookingPhoneException(InvalidBookingPhoneException::INVALID);
        }

        return new BookingPhone($e164, $comparable, $this->hash($comparable), $region);
    }

    /**
     * Lebanon is allowed and the input is local (default region LB) or
     * carries the 961 dial code.
     */
    private function isLebaneseInput(string $raw, string $defaultRegion): bool
    {
        return $this->isAllowedRegion('LB')
            && (strtoupper($defaultRegion) === 'LB'
                || str_starts_with($this->normalizer->digits($raw), PhoneNumberRules::LEBANON_DIAL));
    }

    private function isAllowedRegion(string $region): bool
    {
        $allowed = config('booking.allowed_country_codes', []);

        if ($allowed === '*') {
            return $region !== '' && $region !== 'ZZ';
        }

        return in_array($region, array_map('strtoupper', (array) $allowed), true);
    }

    /**
     * HMAC SHA256 of the comparable phone with BOOKING_PHONE_HASH_KEY. No
     * fallback key: a missing key must stop booking, not hash with a default.
     */
    public function hash(string $comparable): string
    {
        $key = (string) config('booking.phone_hash_key');

        if (trim($key) === '') {
            throw new RuntimeException('BOOKING_PHONE_HASH_KEY is not set. Set it in .env before using online booking.');
        }

        return hash_hmac('sha256', $comparable, $key);
    }

    /**
     * Whether a signed in user made this request with their own phone (patient portal, spec 8.6). Compared
     * by the booking hash of their profile phone, so a request made on the public link with the same
     * number shows up for them too.
     */
    public function ownsRequest(User $user, \App\Domains\Booking\Models\BookingRequest $request): bool
    {
        try {
            return hash_equals((string) $request->phone_hash, $this->parse((string) $user->phone)->hash);
        } catch (InvalidBookingPhoneException) {
            return false;
        }
    }

    /**
     * The existing user who owns this phone, if any (spec 3, "Phone owner").
     * Read only. Queried directly: PatientSearchService is another domain's
     * service and the cross-domain guard does not allow importing it.
     *
     * users_phone_unique covers the raw `phone` column, so legacy rows written
     * in different forms ("71 123 456", "+96171123456") can share one
     * phone_normalized. The oldest account wins, so the answer is stable.
     */
    public function findPhoneOwner(BookingPhone $phone): ?User
    {
        return User::query()->where('phone_normalized', $phone->comparable)->orderBy('id')->first();
    }

    /**
     * The patient is a live file of this therapist. Another therapist's patient reads as missing.
     */
    public function isTherapistPatient(int $therapistId, int $patientId): bool
    {
        return Patient::query()->where('therapist_id', $therapistId)->whereKey($patientId)->exists();
    }

    /**
     * The patient's own phone as the booking tables key it, for their no-shows on the profile (spec 14.4).
     * Null when the patient is not this therapist's, or has no phone online booking can read.
     */
    public function patientPhoneHash(int $therapistId, int $patientId): ?string
    {
        $phone = trim((string) Patient::query()
            ->with('user:id,phone')
            ->where('therapist_id', $therapistId)
            ->find($patientId)?->user?->phone);

        if ($phone === '') {
            return null;
        }

        try {
            return $this->parse($phone)->hash;
        } catch (InvalidBookingPhoneException) {
            return null;
        }
    }
}
