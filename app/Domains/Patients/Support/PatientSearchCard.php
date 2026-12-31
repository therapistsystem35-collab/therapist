<?php

declare(strict_types=1);

namespace App\Domains\Patients\Support;

use App\Domains\Users\Models\User;

/**
 * The name, initials and email shown on a patient directory search card. Placeholder
 * "@patients.internal" addresses are hidden.
 */
final class PatientSearchCard
{
    /**
     * @return array{full_name: string, first_name: string, last_name: string, initials: string, email: ?string}
     */
    public static function identity(User $user): array
    {
        $firstName = (string) ($user->first_name ?? '');
        $middleName = (string) ($user->middle_name ?? '');
        $lastName = (string) ($user->last_name ?? '');

        $fullName = trim(implode(' ', array_filter([
            $firstName !== '' ? $firstName : null,
            $middleName !== '' ? $middleName : null,
            $lastName !== '' ? $lastName : null,
        ])));

        $firstInitial = $firstName !== '' ? mb_substr($firstName, 0, 1) : 'P';
        $lastInitial = $lastName !== '' ? mb_substr($lastName, 0, 1) : 'T';

        $rawEmail = $user->email !== null ? (string) $user->email : '';
        $email = ($rawEmail !== '' && ! str_ends_with($rawEmail, '@patients.internal'))
            ? $rawEmail
            : null;

        return [
            'full_name' => $fullName,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'initials' => mb_strtoupper($firstInitial.$lastInitial),
            'email' => $email,
        ];
    }
}
