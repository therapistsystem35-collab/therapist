<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Portal;

use App\Domains\Patients\Support\NationalityHelper;
use App\Domains\Users\Enums\Gender;
use App\Domains\Users\Models\User;
use Spatie\LaravelData\Data;

/** The profile form; blank is '' except `nationality` (null). */
final class ProfileFormData extends Data
{
    public function __construct(
        public string $firstName,
        public string $lastName,
        public string $middleName,
        /** Y-m-d */
        public string $dateOfBirth,
        public string $gender,
        public string $phone,
        public string $email,
        /** ISO country code, null when unset or unknown. */
        public ?string $nationality,
        public string $bloodType,
        public string $address,
    ) {}

    public static function forUser(?User $user, ?string $phone = null): self
    {
        $nationality = NationalityHelper::normalizeForStorage($user?->nationality);

        return new self(
            firstName: (string) ($user->first_name ?? ''),
            lastName: (string) ($user->last_name ?? ''),
            middleName: (string) ($user->middle_name ?? ''),
            dateOfBirth: $user?->date_of_birth?->format('Y-m-d') ?? '',
            gender: Gender::tryFromLoose($user?->gender)->value ?? '',
            phone: $phone ?? (string) ($user->phone ?? ''),
            email: (string) ($user->email ?? ''),
            nationality: $nationality !== null && $nationality !== '' && NationalityHelper::isValid($nationality) ? $nationality : null,
            bloodType: (string) ($user->blood_type ?? ''),
            address: (string) ($user->address ?? ''),
        );
    }
}
