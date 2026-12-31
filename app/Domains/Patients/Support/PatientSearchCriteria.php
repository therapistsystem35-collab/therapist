<?php

declare(strict_types=1);

namespace App\Domains\Patients\Support;

use App\Domains\Users\Models\User;
use App\Domains\Users\Support\PhoneE164Normalizer;

/**
 * The normalized fields of a patient directory search (physio "find patient" and admin create),
 * with the rule that ranks each candidate account.
 */
final readonly class PatientSearchCriteria
{
    /**
     * Minimum digit count for a phone fragment to count toward the search. Anything below this
     * would match almost every stored number and would dilute the score sort.
     */
    public const int MIN_PHONE_DIGITS = 4;

    /** The phone fragment has enough digits to search on. */
    public bool $hasPhone;

    /**
     * Both first and last name are set: the name match rule is first-AND-last, while single-token
     * name input falls through to a separate first-OR-last partial branch.
     */
    public bool $hasName;

    private function __construct(
        private PhoneE164Normalizer $phoneNormalizer,
        public string $phone,
        public string $firstName,
        public string $lastName,
        public string $dob,
        public string $email,
    ) {
        $this->hasPhone = strlen($phone) >= self::MIN_PHONE_DIGITS;
        $this->hasName = $firstName !== '' && $lastName !== '';
    }

    /**
     * @param  array<string, mixed>  $criteria  phone, firstName, lastName, dob, email
     */
    public static function fromInput(array $criteria, PhoneE164Normalizer $phoneNormalizer): self
    {
        return new self(
            $phoneNormalizer,
            $phoneNormalizer->comparable((string) ($criteria['phone'] ?? '')),
            trim(mb_strtolower((string) ($criteria['firstName'] ?? ''))),
            trim(mb_strtolower((string) ($criteria['lastName'] ?? ''))),
            trim((string) ($criteria['dob'] ?? '')),
            trim(mb_strtolower((string) ($criteria['email'] ?? ''))),
        );
    }

    /**
     * Only a phone was given, so the search runs on the phone index alone.
     */
    public function isPhoneOnly(): bool
    {
        return $this->hasPhone
            && ! $this->hasName
            && $this->firstName === ''
            && $this->lastName === ''
            && $this->dob === ''
            && $this->email === '';
    }

    /**
     * Higher is a closer match: phone exact 3 / partial 2, both names 2 / one name 1,
     * date of birth 2, email exact 2 / partial 1.
     */
    public function score(User $user): int
    {
        $score = 0;

        if ($this->hasPhone) {
            $stored = $this->storedPhoneComparable($user);

            if ($stored !== '' && $stored === $this->phone) {
                $score += 3;
            } elseif ($stored !== ''
                && (str_contains($stored, $this->phone) || str_contains($this->phone, $stored))
            ) {
                $score += 2;
            }
        }

        if ($this->hasName) {
            $firstOk = str_contains(mb_strtolower((string) ($user->first_name ?? '')), $this->firstName);
            $lastOk = str_contains(mb_strtolower((string) ($user->last_name ?? '')), $this->lastName);

            if ($firstOk && $lastOk) {
                $score += 2;
            } elseif ($firstOk || $lastOk) {
                $score += 1;
            }
        }

        if ($this->dob !== '' && $user->date_of_birth !== null) {
            if ($user->date_of_birth->format('Y-m-d') === $this->dob) {
                $score += 2;
            }
        }

        if ($this->email !== '' && $user->email !== null && $user->email !== '') {
            $email = mb_strtolower((string) $user->email);

            if ($email === $this->email) {
                $score += 2;
            } elseif (str_contains($email, $this->email)) {
                $score += 1;
            }
        }

        return $score;
    }

    private function storedPhoneComparable(User $user): string
    {
        $normalized = $user->phone_normalized;

        if ($normalized !== null && $normalized !== '') {
            return (string) $normalized;
        }

        return $this->phoneNormalizer->comparable((string) ($user->phone ?? ''));
    }
}
