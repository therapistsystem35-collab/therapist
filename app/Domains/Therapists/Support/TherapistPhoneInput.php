<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Support;

use App\Domains\Therapists\Exceptions\InvalidTherapistDataException;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Users\Support\PhoneNumberRules;

/**
 * A therapist account phone as typed by an admin, turned into the stored E.164 value.
 */
final class TherapistPhoneInput
{
    public function __construct(
        private readonly PhoneE164Normalizer $phoneNormalizer,
    ) {}

    /**
     * @throws InvalidTherapistDataException when the number is not a valid E.164 phone
     */
    public function normalizeOrFail(string $phone): string
    {
        $formatted = $this->phoneNormalizer->format($phone);

        if ($formatted === null || ! PhoneNumberRules::isValid($formatted)) {
            throw new InvalidTherapistDataException(
                is_string($formatted) && PhoneNumberRules::isLebanonE164($formatted)
                    ? PhoneNumberRules::lebanonMessage()
                    : 'Phone number must be in E.164 format.',
            );
        }

        return $formatted;
    }
}
