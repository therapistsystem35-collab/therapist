<?php

declare(strict_types=1);

namespace App\Domains\Patients\Support;

use App\Domains\Patients\DTO\Patient\UpdateSharedPatientIdentityData;
use App\Domains\Users\Models\User;
use DateTimeInterface;

/**
 * The patient portal profile form as an identity update: only the fields that differ from the user row
 * are set, every other field is null (UpdateSharedPatientIdentityAction leaves nulls alone).
 */
final class PortalIdentityChanges
{
    /**
     * @param  array<string, mixed>  $input  the validated camelCase form
     */
    public static function between(User $user, array $input): UpdateSharedPatientIdentityData
    {
        $first = (string) ($input['firstName'] ?? '');
        $last = (string) ($input['lastName'] ?? '');
        $middle = (string) ($input['middleName'] ?? '');
        $dob = (string) ($input['dateOfBirth'] ?? '');
        $gender = (string) ($input['gender'] ?? '');
        $phone = (string) ($input['phone'] ?? '');
        $email = (string) ($input['email'] ?? '');
        $blood = (string) ($input['bloodType'] ?? '');
        $address = (string) ($input['address'] ?? '');
        $preset = trim((string) ($input['nationality'] ?? ''));
        $nationality = $preset === '' ? null : NationalityHelper::normalizeForStorage($preset);

        return new UpdateSharedPatientIdentityData(
            firstName: self::changed($user->first_name, $first) ? $first : null,
            lastName: self::changed($user->last_name, $last) ? $last : null,
            middleName: self::changed($user->middle_name, $middle) ? $middle : null,
            dateOfBirth: self::dateChanged($user->date_of_birth, $dob) ? $dob : null,
            gender: self::changed($user->gender, $gender) ? $gender : null,
            phone: self::changed($user->phone, $phone) ? $phone : null,
            email: self::changed($user->email, $email) ? $email : null,
            nationality: self::changed($user->nationality, $nationality ?? '') ? $nationality : null,
            bloodType: self::changed($user->blood_type, $blood) ? $blood : null,
            address: self::changed($user->address, $address) ? $address : null,
        );
    }

    public static function withoutPhone(UpdateSharedPatientIdentityData $data): UpdateSharedPatientIdentityData
    {
        return new UpdateSharedPatientIdentityData(
            firstName: $data->firstName,
            lastName: $data->lastName,
            middleName: $data->middleName,
            dateOfBirth: $data->dateOfBirth,
            gender: $data->gender,
            phone: null,
            email: $data->email,
            nationality: $data->nationality,
            bloodType: $data->bloodType,
            address: $data->address,
        );
    }

    public static function isEmpty(UpdateSharedPatientIdentityData $data): bool
    {
        return $data->firstName === null
            && $data->lastName === null
            && $data->middleName === null
            && $data->dateOfBirth === null
            && $data->gender === null
            && $data->phone === null
            && $data->email === null
            && $data->nationality === null
            && $data->bloodType === null
            && $data->address === null;
    }

    private static function changed(mixed $original, string $submitted): bool
    {
        return trim((string) ($original ?? '')) !== trim($submitted);
    }

    private static function dateChanged(mixed $original, string $submitted): bool
    {
        $formatted = $original instanceof DateTimeInterface ? $original->format('Y-m-d') : trim((string) ($original ?? ''));

        return $formatted !== trim($submitted);
    }
}
